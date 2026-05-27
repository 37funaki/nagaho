# 秋田県ながぐつアイスホッケー連盟 リーグ戦管理システム 新規開発

## プロジェクト概要

秋田県ながぐつアイスホッケー連盟（https://nagaho-akita.com/）のWebサイトをWordPressから
自社開発システムへ移行する。参考デザイン: https://www.bleague.jp/
base_design/topdesign.html　が、トップページの見た目やレイアウトの希望です。

デザインについて、aidesigner mcpを使用して。
aidesigner handle the design.


## 技術スタック

- フロントエンド + バックエンド: PHP 8.2（テンプレートエンジン: Twig）
- DB: MySQL 8.0
- サーバー: ロリポップレンタルサーバー（共有ホスティング）
- 認証: セッションベース（PHP標準）
- CSSフレームワーク: Tailwind CSS（CDN）
- JSフレームワーク: Alpine.js（CDN、ページ内インタラクション用）
- ルーティング: Bramus Router（Composer経由）
- ORM: Medoo（軽量PDOラッパー）

## 開発環境

- ローカル: MAMP（Mac）
- ドキュメントルート: /Applications/MAMP/htdocs/mina_claude/public/
- ローカルURL: http://localhost:8888/mina_claude/public/
- PHP: MAMP付属のPHP 8.2を使用
- MySQL: MAMP付属のMySQL（host: 127.0.0.1, port: 3306）
- .htaccessのRewriteBaseは /mina_claude/public/ に設定すること
- 本番はロリポップ（ドキュメントルートが異なるため、
  .envのBASE_PATHで切り替えられる設計にすること）

---

## 他プロジェクトへの影響防止

MAMPのhtdocsには他の開発中プロジェクトが存在する。
以下を必ず守ること。

- データベース名は nagaho_db で作成する（既存DBと被らない名前）
- 既存のDBやテーブルには一切触れない
- schema.sql の先頭に CREATE DATABASE IF NOT EXISTS nagaho_db を含める
- 接続先DBは .env の DB_NAME で管理し、ハードコードしない
- アップロードファイルは /mina_claude/public/uploads/ 以下にのみ保存する
- .htaccess の設定は /mina_claude/public/ 以下にのみ適用する


## ディレクトリ構成
nagaho/
├── public/              # ドキュメントルート（.htaccessでindex.phpへルーティング）
│   ├── index.php
│   ├── admin/           # 管理画面エントリポイント
│   │   └── index.php
│   └── assets/
│       ├── css/
│       ├── js/
│       └── images/
├── src/
│   ├── Controllers/
│   │   ├── Admin/
│   │   └── Public/
│   ├── Models/
│   ├── Services/        # 集計ロジックをここに切り出す
│   │   ├── StandingsService.php
│   │   ├── RankingService.php
│   │   └── ValidationService.php
│   ├── Middleware/
│   └── Helpers/
├── templates/
│   ├── admin/
│   └── public/
├── database/
│   ├── schema.sql
│   └── seed.sql
├── config/
│   └── app.php
├── .env.example
├── composer.json
└── README.md

## データモデル（全テーブル実装すること）

以下のテーブルをすべてschema.sqlに定義する。

1. seasons（シーズン管理）
2. teams（チームマスタ）
3. season_teams（シーズン×チーム中間テーブル）
4. players（選手マスタ: gender = male/female/other）
5. season_players（シーズン×選手×チーム中間テーブル）
6. matches（試合情報: status = scheduled/draft/confirmed）
7. goal_events（得点イベント: event_type = normal/ps_goal）
8. ps_events（PSイベント: result = success/failure）
9. users（管理ユーザー: role = admin/editor/viewer）

詳細カラム定義は要件書セクション7を参照。

## 実装フェーズ

### フェーズ1（今回実装すること）

以下をすべて実装する。

**認証**
- ログイン・ログアウト（セッション管理）
- role別アクセス制御（admin/editor/viewer）

**管理画面**
- ダッシュボード（未入力試合・警告表示）
- シーズン管理（CRUD）
- チーム管理（CRUD、ロゴアップロード）
- 選手管理（CRUD、性別・所属チーム管理）
- 試合一覧・管理（CRUD、下書き/公開切り替え）
- 試合結果入力画面（★最重要）
  - 得点イベント（行追加/削除、所属チームで選手候補自動絞り込み）
  - PSイベント（行追加/削除）
  - 保存前バリデーション（日本語エラー表示）

**公開画面**
- トップページ（順位表・最新結果・ランキング概要）
- 順位表ページ（全項目表示）
- 試合結果一覧（節・チームで絞り込み）
- チーム詳細ページ（所属選手＋通算成績カッコ表示）
- 個人成績ページ
- ランキングページ（得点/アシスト/総ポイント/PS/レディース）

**自動集計ロジック（StandingsServiceとRankingServiceに実装）**
- 順位算出（勝ち点→勝ち数→負け数→得点→失点→直接対決勝ち数→直接対決得失点差）
- 個人成績集計（goal_events/ps_eventsから自動算出）
- PSランキング（最低試行回数フィルタ付き、初期値2回）
- レディースランキング（gender=femaleのみ、上位3位）
- 通算成績集計（チームページ専用）

## 集計の重要ルール

- 順位計算は status='confirmed' の試合のみ対象
- PSランキングの並び順: 成功率DESC → 成功数DESC → 試行数DESC
- PSランキング最低試行回数はDB設定値（初期値2）から読み込む
- レディースランキング: ladies_points = goals + assists、上位3位まで
- アシストは1ゴールにつき1人まで
- 試合数・出場試合数の集計は不要

## バリデーションルール（必ず実装）

- team_a ≠ team_b
- 得点者は scoring_team 所属選手のみ
- アシスト者も同チーム所属選手のみ
- goal_eventsの合計スコアとteam_a_score/team_b_scoreが一致すること
- PS成功は自動でps_goalのgoal_eventも生成する
- シーズン外の選手を紐付けない

## デザイン方針

公開画面はB.LEAGUE（https://www.bleague.jp/）を参考に、以下を意識する。

- ダークネイビー×ホワイト×アクセントカラー（アイスホッケーらしい青・銀系）
- ヒーローセクション付きトップページ
- カード型UIでチーム・試合情報を表示
- スマホ完全対応のレスポンシブレイアウト
- 数字・スコアは大きく視認性重視

管理画面はシンプル・実用重視。入力しやすさ最優先。

## 成果物として最終的に必要なもの

1. 動作するPHPアプリ一式
2. database/schema.sql（全テーブル定義）
3. database/seed.sql（初期データ＋管理者アカウント）
4. .env.example（環境変数一覧）
5. README.md（ローカル起動手順・ロリポップデプロイ手順・管理者初期設定方法）

## 実装上の注意

- マジックナンバー・ハードコードを避ける
- 集計ロジックはServiceクラスに集約する
- バリデーションはフロント（Alpine.js）とサーバー両方で実施
- エラーメッセージはすべて日本語
- SQLインジェクション対策（prepared statement必須）
- XSS対策（出力エスケープ必須）
- ロリポップの共有ホスティング制約（.htaccess, PHP設定）を考慮する

まずは以下の順番で実装を進めてください。

1. composer.json と依存関係のセットアップ
2. .env.example とconfig/app.php
3. database/schema.sql（全テーブル）
4. database/seed.sql（初期データ）
5. ルーティング基盤（public/index.php, public/admin/index.php）
6. 認証（ログイン・セッション・権限チェック）
7. 管理画面：シーズン→チーム→選手→試合管理の順に実装
8. 試合結果入力画面（最重要）
9. 集計ロジック（StandingsService, RankingService）
10. 公開画面（トップ→順位表→試合結果→チーム→個人→ランキング）
11. README.md

わからない点があれば質問してください。実装開始前に、ディレクトリ構成と依存パッケージの選定を確認のため提示してください。