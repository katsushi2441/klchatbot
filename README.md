# Kurage Light ChatBot（klchatbot）

**1ファイルのナレッジチャットAI。** `sources/` フォルダにMarkdownを置くだけで、
その内容に基づいて答えるチャットボットがレンタルサーバーで動きます。

- **FAQボット / AI接客** … お客様の質問に24時間答える(`KLC_AUTH='public'`)
- **社内ChatGPT** … 社内マニュアルを学習した合言葉制の窓口(`KLC_AUTH='password'`)

デモ: https://proto.exbridge.jp/klchatbot/ （Kurageの商品知識を積んだ実物）

## 特徴

- **本体は `klchatbot.php` 1ファイル**(約550行)。DBサーバー・Composer・npm不要
- PHPが動くレンタルサーバーにFTPで上げるだけ
- LLMは**OpenAI互換APIなら何でも**(既定はDeepSeek。1回答1円前後の実費)
- 知識は固定順序でプロンプト先頭に注入=**プロバイダのコンテキストキャッシュが効く**設計
- ストリーミング表示・IPレート制限・質問ログ(IPハッシュ化)・質問例チップ
- MIT License。改変・商用利用・再販自由

## 使い方(3手順)

1. `public/klchatbot_config.php.example` を `public/klchatbot_config.php` にコピーし、APIキーとお店の情報を書く
2. `public/sources/` にFAQ・商品一覧などのMarkdownを置く（同じフォルダの `README.md` も知識として読み込まれるので、消すか名前を変える）
3. `public/` の中身（`klchatbot.php`・設定・`klc_data/`・`sources/`）をサーバーにアップロード → ブラウザで開く

必要なもの: PHP 7.4以上（curl有効）。手元で試すだけなら `cd public && php -S 127.0.0.1:8080` で `http://127.0.0.1:8080/klchatbot.php` を開けます（番号は例）。

詳しくは `docs/01_setup.md`。カスタマイズは `docs/02_customize.md`
(Claude Code などのAIエージェントに頼む前提の手引きです。`skills/` に同梱のスキルもあります)。

## AI（MCP）からの窓口（2026-12-03）

Claude Code・Claude Desktop・Codex などの AI から、チャットボットの知識と、利用者の質問を扱えます。

- **できること**：知識の資料（`sources/`）の一覧・読む・言葉で探す、利用者の質問の記録を見る、資料の**下書き**を `klc_data/drafts/` に置く
- **できないこと**：`sources/` を直接書き換える・消す。下書きは答えに使われず、人が確かめて `sources/` に移したときに使われる
- **使い方の例**：「先週の質問で、答えられていないものを探して、FAQ の下書きを作って」
- **記録**：AI の呼び出しは成否にかかわらず `klc_data/mcp_log.jsonl` に残る。利用者の印（IP のハッシュ）は AI に渡さない

1. サーバー側：`klchatbot_config.php` に `define('KLC_API_TOKEN', '…');`（空なら閉じている。読むだけなら `KLC_API_READONLY` を true）
2. 手元の PC：`public/klchatbot_mcp.php` を置いて登録する（PHP 8 と curl が要る）

```bash
claude mcp add klchatbot \
  -e KLC_URL=https://example.co.jp/chat/klchatbot.php \
  -e KLC_TOKEN=（サーバーに入れた合言葉） \
  -e KLC_AGENT=Claude \
  -- php /path/to/klchatbot_mcp.php
```

道具：`klc_sources`・`klc_source`・`klc_search`・`klc_questions`・`klc_drafts`・`klc_put_draft`

## 検証

```bash
php scripts/check_klchatbot.php public/klchatbot_config.php
```

引数を省くと同梱のデモの設定（`demo/`）を検証します。自分の設定を確かめるときは、上のように設定ファイルを渡してください。最後の「API疎通(実回答)」は設定したAIへ実際に1回質問します。

## ライセンス

MIT License。© EXBRIDGE, Inc.
