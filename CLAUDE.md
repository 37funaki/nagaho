# CLAUDE.md — ながぐつアイスホッケー連盟 プロジェクト前提まとめ

新しいセッションを開始する際、このファイルを読めばゼロから説明不要。

---

## プロジェクト概要

秋田県ながぐつアイスホッケー連盟（https://nagaho-akita.com/）の公式Webサイトを
WordPressから自社開発PHPシステムへ移行するプロジェクト。

- 参考デザイン: B.LEAGUE（https://www.bleague.jp/）
- デザイン仕様: `DESIGN.md` に詳細記載（カラー・タイポ・コンポーネント定義）
- ベースデザイン: `base_design/topdesign.html`（トップページHTMLモック）

---

## 技術スタック

| 項目 | 内容 |
|------|------|
| バックエンド | PHP 8.2 |
| テンプレート | Twig 3 |
| DB | MySQL 8.0（DB名: `nagaho_db`） |
| ORM | Medoo（軽量PDOラッパー） |
| ルーター | Bramus Router |
| 環境変数 | phpdotenv |
| CSS | Tailwind CSS（CDN） |
| JS | Alpine.js（CDN） |
| ローカル環境 | MAMP（Mac） |
| 本番環境 | ロリポップレンタルサーバー（共有ホスティング） |

---

## パス・URL

| 項目 | 値 |
|------|-----|
| プロジェクトルート | `/Applications/MAMP/htdocs/mina_claude/` |
| ドキュメントルート | `/Applications/MAMP/htdocs/mina_claude/public/` |
| ローカルURL（公開） | `http://localhost:8888/mina_claude/public/` |
| ローカルURL（管理） | `http://localhost:8888/mina_claude/public/admin/` |
| MySQL接続 | `127.0.0.1:8889`（MAMP） |

---

## 環境変数（.env）

```
APP_ENV=local
APP_DEBUG=true
BASE_PATH=/mina_claude/public
DB_HOST=127.0.0.1
DB_PORT=8889
DB_NAME=nagaho_db
DB_USER=root
DB_PASS=root
SESSION_NAME=nagaho_session
SESSION_LIFETIME=7200
UPLOAD_MAX_SIZE=5242880
PS_MIN_ATTEMPTS=2
LADIES_RANKING_LIMIT=3
```

本番（ロリポップ）では `BASE_PATH` と DB 接続情報を変更する。

---

## 管理者アカウント（初期値）

- username: `admin`
- password: `nagahoadmin`（本番では必ず変更）
- role: `admin`（他に `editor` / `viewer`）

---

## ディレクトリ構成

```
mina_claude/
├── config/app.php          # 設定読み込み（.envから）
├── database/
│   ├── schema.sql          # 全テーブル定義
│   └── seed.sql            # 初期データ（管理者含む）
├── public/
│   ├── index.php           # ルーティングエントリ（公開+管理）
│   ├── .htaccess
│   ├── assets/             # CSS/JS/画像
│   └── uploads/            # アップロードファイル
├── src/
│   ├── Controllers/
│   │   ├── Admin/          # 管理画面コントローラー群
│   │   └── Public/         # 公開画面コントローラー群
│   ├── Services/
│   │   ├── StandingsService.php   # 順位計算（7段階タイブレーク）
│   │   ├── RankingService.php     # 個人ランキング集計
│   │   └── ValidationService.php # 試合結果バリデーション
│   ├── Models/             # （空 or 薄いラッパー、Medooで直接操作が主）
│   ├── Middleware/         # 認証チェック等
│   └── Helpers/
│       ├── DbFactory.php
│       ├── TwigFactory.php
│       └── YouTubeHelper.php
├── templates/
│   ├── admin/              # 管理画面Twigテンプレート
│   └── public/             # 公開画面Twigテンプレート
├── vendor/                 # Composer依存
├── composer.json
├── .env                    # ローカル（gitignore対象）
├── .env.example
├── DESIGN.md               # デザイン仕様書
├── CLAUDE.md               # このファイル
└── prompt.md               # 元の開発指示書
```

---

## DBテーブル一覧

### リーグ戦管理（コア）
| テーブル | 用途 |
|----------|------|
| `seasons` | シーズン管理 |
| `teams` | チームマスタ |
| `season_teams` | シーズン×チーム紐付け |
| `players` | 選手マスタ（gender: male/female） |
| `season_players` | シーズン×選手×チーム紐付け |
| `matches` | 試合（status: draft/confirmed） |
| `goal_events` | 得点イベント（scorer/assist） |
| `ps_events` | PSイベント（成功/失敗） |
| `foul_events` | ファウルイベント |
| `settings` | システム設定（PS最低試行数等） |
| `users` | 管理ユーザー |

### CMS（コンテンツ管理）
| テーブル | 用途 |
|----------|------|
| `articles` / `article_categories` | ニュース記事 |
| `announcements` / `announcement_categories` | お知らせ |
| `pages` | 固定ページ（slugベース） |
| `navigation` | グローバルナビ（親子構造） |
| `sponsors` / `sponsor_tiers` | スポンサー・ティア管理 |
| `hero_slides` / `hero_settings` | トップヒーロースライダー |
| `top_banners` | トップページバナー |
| `site_videos` | サイト埋め込み動画 |
| `media` | メディアライブラリ |
| `team_photos` / `team_videos` | チーム専用フォト・動画 |

---

## ルーティング概要（`public/index.php`）

### 公開ルート
| URL | コントローラー |
|-----|----------------|
| `/` | TopController |
| `/standings` | StandingsController |
| `/results` / `/results/:id` | ResultsController |
| `/teams` / `/teams/:id` | TeamPublicController |
| `/players` / `/players/:id` | PlayerPublicController |
| `/ranking` | RankingController |
| `/news` / `/news/:id` | NewsController |
| `/magazine` / `/magazine/:slug` | MagazineController |
| `/:slug` | PageController（固定ページ） |

### 管理ルート（`/admin/` プレフィックス）
AuthController / DashboardController / SeasonController / TeamController /
PlayerController / PlayerImportController / MatchController /
ArticleController / ArticleCategoryController / AnnouncementController /
AnnouncementCategoryController / PagesController / NavigationController /
HeroController / TopBannerController / SponsorController /
SiteVideoController / MediaController

---

## Twig グローバル変数

`public/index.php` でリクエストごとに自動注入される：
- `nav_items` — ナビゲーション（子要素含む）
- `sponsor_tiers` — スポンサーティア一覧
- `sponsors_by_tier` — ティアIDをキーとしたスポンサー配列

---

## 集計ロジックの重要ルール

- 順位計算は `status='confirmed'` の試合のみ対象
- タイブレーク順: 勝ち点→勝数→負数→得点→失点→直接対決勝数→直接対決得失点差
- PSランキング並び順: 成功率DESC → 成功数DESC → 試行数DESC
- PSランキング最低試行回数: `settings` テーブルから取得（初期値2）
- レディースランキング: `gender='female'` の選手のみ、上位3位
- アシストは1ゴールにつき1人まで
- PS成功時は自動で `goal_events` にも `ps_goal` レコードを生成

---

## バリデーションルール

- `team_a ≠ team_b`
- 得点者・アシスト者は `scoring_team` 所属選手のみ
- `goal_events` 合計スコア = `matches.team_a_score` / `team_b_score`
- シーズン外の選手は紐付けない

---

## デザイン方針（DESIGN.mdの要約）

- テーマ: スポーティ×プレミアム×グラスモーフィズム
- カラー: `slate` ベース + `cyan` アクセント + ピンク（`#F7008C`）CTA
- 背景: `#F4F8FC`（氷をイメージした薄青白）
- 見出し: `font-black` + 負のトラッキング（`-0.03em`〜`-0.06em`）
- ラベル: 大文字 + 正のトラッキング（`0.18em`〜`0.28em`）
- 管理画面: シンプル・実用重視、入力しやすさ最優先

---

## 開発上の注意

- SQLインジェクション対策: Medooのprepared statement必須
- XSS対策: Twigの自動エスケープを活用
- エラーメッセージ: すべて日本語
- アップロードファイル: `/public/uploads/` 以下のみ
- `.htaccess`: `/mina_claude/public/` 以下のみ適用
- 他DBへの影響ゼロ（MAMPには他プロジェクトが存在する）
- マジックナンバー禁止、集計ロジックはServiceクラスに集約

---

## DBセットアップ手順（ローカル再構築時）

```bash
/Applications/MAMP/Library/bin/mysql -h 127.0.0.1 -P 8889 -uroot -proot < database/schema.sql
/Applications/MAMP/Library/bin/mysql -h 127.0.0.1 -P 8889 -uroot -proot nagaho_db < database/seed.sql
```

---

## 本番環境（ロリポップ）デプロイ情報

### サーバー情報
| 項目 | 値 |
|------|-----|
| サービス | ロリポップ（共有ホスティング） |
| 本番URL | https://nagaho-akita.com/ |
| 管理URL | https://nagaho-akita.com/admin/ |
| FTPルート | `/home/users/1/moo.jp-nagaho/web/` |
| 本番docroot | `/home/users/1/moo.jp-nagaho/web/public/` |
| PHPバージョン | 8.2（管理画面で変更済み） |

### 本番 .env（主要差分）
```
APP_ENV=production
APP_DEBUG=false
BASE_PATH=          ← 空文字（ドメイン直下のため）
DB_HOST=（ロリポップのMySQLホスト）
DB_PORT=3306
DB_NAME=（ロリポップのDB名、アカウント名_xxxx形式）
DB_USER=（ロリポップのDBユーザー）
DB_PASS=（ロリポップのDBパスワード）
```

### .htaccess 使い分け
- ローカル: `public/.htaccess`（`RewriteBase /mina_claude/public/`）
- 本番: `public/.htaccess.production` を `.htaccess` にリネームしてアップ（`RewriteBase /`）

**重要**: 本番 .htaccess の admin ルールは `!-d` 条件を外している（ないと `admin/` が404になる）

```apache
# admin/ 以下は admin/index.php へ（!-d は不要）
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^admin(/.*)?$ admin/index.php [QSA,L]
```

### デプロイ用SQLファイル（database/）
| ファイル | 用途 |
|----------|------|
| `schema_lolipop.sql` | 本番用スキーマ（CREATE DATABASE/USE なし、30テーブル） |
| `seed_lolipop.sql` | 初期データ（DELETE→INSERT、FK順序対応） |
| `data_lolipop.sql` | ローカルデータの全エクスポート（移行時） |
| `fix_urls_lolipop.sql` | localhost URL → 本番URL一括置換 |

phpMyAdminでインポート時の注意:
- `TRUNCATE` は使わず `DELETE FROM`（FK制約をphpMyAdminが各文ごとにリセットするため）
- `CREATE DATABASE`/`USE` 文はロリポップでは権限エラーになるので削除済み

### セッション設定の注意点
`public/index.php` と `public/admin/index.php` 両方でセッションcookie pathを以下にする：
```php
'path' => $sessionConfig['base_path'] ?: '/',
```
`BASE_PATH` が空文字のとき `''` のままだとブラウザによってcookieが正しく送られない。

### アーカイブページ（/archives）
`ArchiveController` は以下2ディレクトリを読む。本番にアップ必須：
- `nagaho_archives/` → FTPルート直下
- `public/archives_data/` → docroot直下

### 選手編集の注意
`PlayerController::edit()` はアクティブシーズンの `season_players` を優先取得し、
なければ最新レコードにフォールバック（修正済み）。
これがないとフォームのシーズン・チームが未選択になり、役割等が保存されない。

### 本番で削除すべき一時ファイル
- `public/debug.php`（DB接続情報が見える）
- `public/phpinfo.php`（PHP設定が見える）

### よくあるエラーと解決策
| エラー | 原因 | 解決 |
|--------|------|------|
| `declare(strict_types=1)` エラー | PHP文の前に他コードがある | `<?php` の次の行に必ず記載 |
| `#1044` CREATE DATABASE 拒否 | ロリポップはDB作成権限なし | schema_lolipop.sql を使用 |
| `#1452` FK制約エラー | 子テーブルへの参照先なし | INSERT順序を親→子に |
| `#1701` TRUNCATE FK エラー | phpMyAdminはFKチェックを各文リセット | DELETE FROMを子→親順で使用 |
| admin/ が404 | .htaccess の `!-d` が admin/ をブロック | .htaccess.production を使う |
| 役割が保存されない | season_player未取得でteam_id=0になる | PlayerController修正済み |
