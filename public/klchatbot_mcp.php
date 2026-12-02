<?php
/**
 * Kurage Light ChatBot — MCP サーバー（手元の PC に置くブリッジ・1ファイル・依存ライブラリなし・2026-12-03）。
 *
 * サーバーに置いた klchatbot.php の AI の窓口（?api=mcp）を、HTTPS 越しに Claude Code / Claude Desktop / Codex などの AI につなぐ。
 * AI ができるのは、知識の資料（sources/）を一覧・読む・探す、利用者の質問の記録を見る、資料の「下書き」を置く、だけ。
 * sources/ を直接書き換える・消すことはできない。下書きを確かめて sources/ に移すのは人。
 *
 * サーバー側の準備: klchatbot_config.php に合言葉を入れる（未定義・空なら窓口は閉じている）
 *   define('KLC_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
 *   読むだけにしたいときは define('KLC_API_READONLY', true);
 *
 * 手元の PC での登録（Claude Code）:
 *   claude mcp add klchatbot \
 *     -e KLC_URL=https://example.co.jp/chat/klchatbot.php \
 *     -e KLC_TOKEN=（サーバーに入れた合言葉） \
 *     -- php /path/to/klchatbot_mcp.php
 *
 * 手元でも下書きの道具を出さないとき: KLC_MCP_READONLY=1 ／ AI の名前を記録に残すとき: KLC_AGENT=Claude
 * プロトコル: MCP stdio transport（JSON-RPC 2.0・1行1メッセージ）。
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$URL = getenv('KLC_URL') ?: '';
$TOKEN = getenv('KLC_TOKEN') ?: '';
$READONLY = getenv('KLC_MCP_READONLY') === '1';
$AGENT = getenv('KLC_AGENT') ?: 'AI';

if ($URL === '' || $TOKEN === '') {
    fwrite(STDERR, "KLC_URL と KLC_TOKEN を環境変数で渡してください。\n例: claude mcp add klchatbot -e KLC_URL=https://example.co.jp/chat/klchatbot.php -e KLC_TOKEN=xxxx -- php " . __FILE__ . "\n");
    exit(1);
}
if (stripos($URL, 'https://') !== 0 && stripos($URL, 'http://127.0.0.1') !== 0 && stripos($URL, 'http://localhost') !== 0) {
    fwrite(STDERR, "KLC_URL は https:// で指定してください（合言葉が平文で流れるため）。\n");
    exit(1);
}

function klc_api(string $cmd, array $args): array
{
    $ch = curl_init($GLOBALS['URL'] . (strpos($GLOBALS['URL'], '?') === false ? '?' : '&') . 'api=mcp');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['cmd' => $cmd, 'args' => $args, 'agent' => $GLOBALS['AGENT']], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KLC-Token: ' . $GLOBALS['TOKEN']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) { return [false, 'サーバーにつながりません: ' . $err]; }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { return [false, 'API の応答が JSON ではありません（HTTP ' . $code . '）。KLC_URL が klchatbot.php を指しているか確かめてください。']; }
    if (empty($j['ok'])) { return [false, (string)($j['error'] ?? 'エラー（HTTP ' . $code . '）')]; }
    return [true, json_encode($j['result'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
}

$S = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $req];
$str = fn(string $d) => ['type' => 'string', 'description' => $d];
$TOOLS = [
    ['name' => 'klc_sources', 'description' => 'チャットボットが答えに使っている知識の資料（sources/ の Markdown）の一覧。名前・見出し・大きさ・更新日。', 'inputSchema' => $S([])],
    ['name' => 'klc_source', 'description' => '知識の資料を1つ読む。', 'inputSchema' => $S(['name' => $str('資料の名前（klc_sources の name。例 10-faq.md）')], ['name'])],
    ['name' => 'klc_search', 'description' => '知識の資料を言葉で探す。当たった行（資料の名前・行番号・その行）を返す。', 'inputSchema' => $S(['q' => $str('探す言葉')], ['q'])],
    ['name' => 'klc_questions', 'description' => '利用者がチャットボットにした質問の記録（新しい順）。answer_chars が小さい質問は資料に答えが無かった可能性がある。資料に足すべきことを探すときに使う。', 'inputSchema' => $S(['limit' => ['type' => 'integer', 'description' => '件数（既定100・最大500）'], 'since' => $str('この日時より後だけ YYYY-MM-DD（任意）')])],
    ['name' => 'klc_drafts', 'description' => '置いてある資料の下書きの一覧。下書きはまだ答えに使われていない。', 'inputSchema' => $S([])],
];
$WRITE = [
    ['name' => 'klc_put_draft', 'description' => '資料の下書き（Markdown）を klc_data/drafts/ に置く。答えにはまだ使われず、人が確かめて sources/ に移したときに使われる。同じ名前なら下書きを上書きする。置く前に、内容を利用者に確かめること。', 'inputSchema' => $S(['name' => $str('下書きの名前（半角英数字・_・-・. で .md で終わる。例 40-faq-hours.md）'), 'body' => $str('Markdown の本文（先頭に # 見出し）')], ['name', 'body'])],
];
if (!$READONLY) { $TOOLS = array_merge($TOOLS, $WRITE); }
$MAP = ['klc_sources' => 'sources', 'klc_source' => 'source', 'klc_search' => 'search', 'klc_questions' => 'questions', 'klc_drafts' => 'drafts', 'klc_put_draft' => 'put_draft'];

function reply($id, array $result): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }
function reply_err($id, int $code, string $msg): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $msg]], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') { continue; }
    $m = json_decode($line, true);
    if (!is_array($m)) { reply_err(null, -32700, 'Parse error'); continue; }
    $id = $m['id'] ?? null;
    $method = (string)($m['method'] ?? '');
    if ($id === null) { continue; }   // 通知（notifications/initialized など）には返事をしない
    switch ($method) {
        case 'initialize':
            reply($id, ['protocolVersion' => (string)($m['params']['protocolVersion'] ?? '2025-06-18'), 'capabilities' => ['tools' => new stdClass()],
                'serverInfo' => ['name' => 'klchatbot', 'version' => '1.0.0'],
                'instructions' => 'Kurage Light ChatBot（資料に基づいて答えるチャットボット）の知識の資料と、利用者の質問の記録を見る窓口です。答えられていない質問を見つけ、資料に足す下書きを作れます。下書きは人が確かめて sources/ に移すまで答えに使われません。資料を直接書き換える・消すことはできません。操作はサーバーの記録に残ります。']);
            break;
        case 'ping': reply($id, []); break;
        case 'tools/list': reply($id, ['tools' => $TOOLS]); break;
        case 'tools/call':
            $name = (string)($m['params']['name'] ?? '');
            $args = (array)($m['params']['arguments'] ?? []);
            if (!isset($MAP[$name]) || ($READONLY && $name === 'klc_put_draft')) {
                reply($id, ['content' => [['type' => 'text', 'text' => 'この道具は使えません: ' . $name]], 'isError' => true]); break;
            }
            [$ok, $text] = klc_api($MAP[$name], $args);
            reply($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => !$ok]);
            break;
        default: reply_err($id, -32601, 'Method not found: ' . $method);
    }
}
