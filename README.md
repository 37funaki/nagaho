# 秋田県ながぐつアイスホッケー連盟 リーグ戦管理システム

## ローカル起動手順（MAMP）

### 前提条件
- MAMP がインストールされていること（PHP 8.2 / MySQL 8.0）
- ドキュメントルート: `/Applications/MAMP/htdocs/`

### 1. MAMP を起動
MAMP を起動し、Apache・MySQL が起動していることを確認。

### 2. .env の設定
```
cp .env.example .env
```
必要に応じて `DB_USER`, `DB_PASS` を修正（MAMPデフォルト: root/root）。

### 3. Composer インストール（初回のみ）
```
/Applications/MAMP/bin/php/php8.2.0/bin/php /Applications/MAMP/bin/php/composer install
```

### 4. データベース作成
```
/Applications/MAMP/Library/bin/mysql -u root -proot --host=127.0.0.1 --port=3306 < database/schema.sql
/Applications/MAMP/Library/bin/mysql -u root -proot --host=127.0.0.1 --port=3306 nagaho_db < database/seed.sql
```

### 5. アクセス
- 公開画面: http://localhost:8888/mina_claude/public/
- 管理画面: http://localhost:8888/mina_claude/public/admin/

### 初期管理者アカウント
| 項目 | 値 |
|------|-----|
| ユーザー名 | `admin` |
| パスワード | `nagahoadmin` |

**ログイン後、必ずパスワードを変更してください。**

---

## ロリポップへのデプロイ手順

### 1. `.env` の本番設定
```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.jp
BASE_PATH=/

DB_HOST=mysql***-*****.lolipop.jp
DB_PORT=3306
DB_NAME=your_db_name
DB_USER=your_db_user
DB_PASS=your_db_pass
```

### 2. ファイルアップロード
FTP/SSH でサーバーへアップロード。  
**ドキュメントルートは `public/` フォルダ。** その他ファイル（`src/`, `templates/`, `vendor/` 等）は公開ディレクトリの外に配置。

推奨構成:
```
~/public_html/        ← ここに public/ の中身をアップ
~/nagaho_app/         ← src/, templates/, vendor/, config/ 等
```

この場合 `config/app.php` の `paths.root` が合うよう調整が必要。

### 3. データベース
phpMyAdmin で `schema.sql` → `seed.sql` の順に実行。

### 4. .htaccess
ロリポップの `RewriteBase` は `BASE_PATH` に合わせて調整。

---

## ディレクトリ構成

```
mina_claude/
├── public/              # ドキュメントルート
│   ├── index.php        # 公開フロントコントローラー
│   ├── admin/index.php  # 管理画面フロントコントローラー
│   ├── uploads/         # アップロードファイル
│   └── assets/          # CSS/JS/画像
├── src/
│   ├── Controllers/Admin/   # 管理画面コントローラー
│   ├── Controllers/Public/  # 公開コントローラー
│   ├── Services/            # 集計ロジック
│   ├── Middleware/          # 認証ミドルウェア
│   └── Helpers/             # DI ファクトリ
├── templates/
│   ├── admin/               # 管理画面テンプレート
│   └── public/              # 公開テンプレート
├── database/
│   ├── schema.sql           # テーブル定義
│   └── seed.sql             # 初期データ
├── config/app.php           # アプリケーション設定
├── .env                     # 環境変数（本番はサーバー設定）
└── composer.json
```

---

## ロール権限

| 操作 | admin | editor | viewer |
|------|-------|--------|--------|
| 全 CRUD | ✓ | - | - |
| 試合結果入力 | ✓ | ✓ | - |
| 閲覧のみ | ✓ | ✓ | ✓ |

---

## 注意事項

- `DB_NAME` は `nagaho_db` 固定（他プロジェクトDBに影響しない）
- アップロードファイルは `public/uploads/` 以下のみ
- Twig キャッシュは `var/cache/twig/` (本番時は `writable` に変更)
