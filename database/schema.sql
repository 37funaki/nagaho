-- ========================================================
-- 秋田県ながぐつアイスホッケー連盟 リーグ戦管理システム
-- schema.sql
-- ========================================================

CREATE DATABASE IF NOT EXISTS nagaho_db
    DEFAULT CHARACTER SET utf8mb4
    DEFAULT COLLATE utf8mb4_unicode_ci;

USE nagaho_db;

-- --------------------------------------------------------
-- 1. seasons（シーズン管理）
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS seasons (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(100) NOT NULL COMMENT 'シーズン名（例: 2026年春季リーグ）',
    start_date  DATE         NOT NULL,
    end_date    DATE         NOT NULL,
    is_active   TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1=現在表示中のシーズン',
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 2. teams（チームマスタ）
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS teams (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(100) NOT NULL,
    short_name  VARCHAR(10)  NOT NULL COMMENT '略称（例: JPM）',
    logo_path   VARCHAR(255) DEFAULT NULL,
    color_code   VARCHAR(7)   DEFAULT '#1e40af' COMMENT 'チームカラー1 (#RRGGBB)',
    color_code_2 VARCHAR(7)   DEFAULT NULL      COMMENT 'チームカラー2 (#RRGGBB)',
    founded_year YEAR         DEFAULT NULL COMMENT '結成年',
    representative VARCHAR(100) DEFAULT NULL COMMENT '代表者名',
    sns_twitter  VARCHAR(255) DEFAULT NULL,
    sns_instagram VARCHAR(255) DEFAULT NULL,
    sns_website  VARCHAR(255) DEFAULT NULL,
    description  TEXT         DEFAULT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_short_name (short_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 3. season_teams（シーズン×チーム中間テーブル）
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS season_teams (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    season_id  INT UNSIGNED NOT NULL,
    team_id    INT UNSIGNED NOT NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_season_team (season_id, team_id),
    CONSTRAINT fk_st_season FOREIGN KEY (season_id) REFERENCES seasons(id) ON DELETE CASCADE,
    CONSTRAINT fk_st_team   FOREIGN KEY (team_id)   REFERENCES teams(id)   ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 4. players（選手マスタ）
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS players (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(100) NOT NULL,
    name_kana   VARCHAR(100) DEFAULT NULL,
    gender      ENUM('male','female','other') NOT NULL DEFAULT 'male',
    birth_year  YEAR         DEFAULT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 5. season_players（シーズン×選手×チーム中間テーブル）
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS season_players (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    season_id  INT UNSIGNED NOT NULL,
    player_id  INT UNSIGNED NOT NULL,
    team_id    INT UNSIGNED NOT NULL,
    number     VARCHAR(5)   DEFAULT NULL COMMENT '背番号',
    position   ENUM('C','FW','DF','GK','other') DEFAULT NULL COMMENT 'ポジション',
    role       VARCHAR(50)  DEFAULT NULL COMMENT '役割（キャプテン等）',
    is_helper  TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '助っ人フラグ（他チームの試合でも出場可）',
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_season_player (season_id, player_id),
    CONSTRAINT fk_sp_season FOREIGN KEY (season_id) REFERENCES seasons(id) ON DELETE CASCADE,
    CONSTRAINT fk_sp_player FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    CONSTRAINT fk_sp_team   FOREIGN KEY (team_id)   REFERENCES teams(id)   ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 6. matches（試合情報）
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS matches (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    season_id     INT UNSIGNED NOT NULL,
    round         INT UNSIGNED NOT NULL COMMENT '節',
    match_date    DATE         NOT NULL,
    match_time    TIME         DEFAULT NULL,
    venue         VARCHAR(200) DEFAULT NULL,
    team_a_id     INT UNSIGNED NOT NULL,
    team_b_id     INT UNSIGNED NOT NULL,
    team_a_score  INT UNSIGNED DEFAULT 0,
    team_b_score  INT UNSIGNED DEFAULT 0,
    status        ENUM('scheduled','draft','confirmed') NOT NULL DEFAULT 'scheduled',
    note          TEXT         DEFAULT NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_m_season  FOREIGN KEY (season_id) REFERENCES seasons(id) ON DELETE CASCADE,
    CONSTRAINT fk_m_team_a  FOREIGN KEY (team_a_id) REFERENCES teams(id)   ON DELETE CASCADE,
    CONSTRAINT fk_m_team_b  FOREIGN KEY (team_b_id) REFERENCES teams(id)   ON DELETE CASCADE,
    CONSTRAINT chk_diff_teams CHECK (team_a_id <> team_b_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 7. goal_events（得点イベント）
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS goal_events (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    match_id     INT UNSIGNED NOT NULL,
    period       TINYINT UNSIGNED NOT NULL COMMENT 'ピリオド (1/2/3/OT)',
    scoring_team_id INT UNSIGNED NOT NULL,
    scorer_id    INT UNSIGNED NOT NULL,
    assister_id  INT UNSIGNED DEFAULT NULL,
    event_type   ENUM('normal','ps_goal') NOT NULL DEFAULT 'normal',
    sort_order   INT UNSIGNED NOT NULL DEFAULT 0,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_ge_match        FOREIGN KEY (match_id)         REFERENCES matches(id)  ON DELETE CASCADE,
    CONSTRAINT fk_ge_scoring_team FOREIGN KEY (scoring_team_id)  REFERENCES teams(id)    ON DELETE CASCADE,
    CONSTRAINT fk_ge_scorer       FOREIGN KEY (scorer_id)        REFERENCES players(id)  ON DELETE CASCADE,
    CONSTRAINT fk_ge_assister     FOREIGN KEY (assister_id)      REFERENCES players(id)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 8. ps_events（PSイベント）
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS ps_events (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    match_id    INT UNSIGNED NOT NULL,
    period      TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1=前半, 2=後半',
    team_id     INT UNSIGNED NOT NULL,
    player_id   INT UNSIGNED NOT NULL,
    result      ENUM('success','failure') NOT NULL,
    sort_order  INT UNSIGNED NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_ps_match  FOREIGN KEY (match_id)  REFERENCES matches(id)  ON DELETE CASCADE,
    CONSTRAINT fk_ps_team   FOREIGN KEY (team_id)   REFERENCES teams(id)    ON DELETE CASCADE,
    CONSTRAINT fk_ps_player FOREIGN KEY (player_id) REFERENCES players(id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 9. users（管理ユーザー）
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username     VARCHAR(50)  NOT NULL,
    password     VARCHAR(255) NOT NULL COMMENT 'bcryptハッシュ',
    display_name VARCHAR(100) NOT NULL,
    role         ENUM('admin','editor','viewer') NOT NULL DEFAULT 'viewer',
    is_active    TINYINT(1)   NOT NULL DEFAULT 1,
    last_login   DATETIME     DEFAULT NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 10. settings（システム設定）
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS settings (
    `key`       VARCHAR(100) NOT NULL,
    `value`     TEXT         NOT NULL,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 10. article_categories（マガジンカテゴリ）
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS article_categories (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name       VARCHAR(100) NOT NULL,
    slug       VARCHAR(100) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_artcat_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 11. articles（マガジン記事）
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS articles (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    season_id        INT UNSIGNED DEFAULT NULL,
    author_id        INT UNSIGNED NOT NULL,
    category_id      INT UNSIGNED NOT NULL,
    title            VARCHAR(255) NOT NULL,
    slug             VARCHAR(255) NOT NULL,
    excerpt          TEXT DEFAULT NULL,
    body             LONGTEXT DEFAULT NULL,
    eyecatch_url     VARCHAR(500) DEFAULT NULL,
    status           ENUM('draft','published') NOT NULL DEFAULT 'draft',
    published_at     DATETIME DEFAULT NULL,
    is_featured      TINYINT(1) NOT NULL DEFAULT 0,
    meta_title       VARCHAR(255) DEFAULT NULL,
    meta_description TEXT DEFAULT NULL,
    og_image_url     VARCHAR(500) DEFAULT NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_article_slug (slug),
    CONSTRAINT fk_art_season   FOREIGN KEY (season_id)   REFERENCES seasons(id)            ON DELETE SET NULL,
    CONSTRAINT fk_art_author   FOREIGN KEY (author_id)   REFERENCES users(id)              ON DELETE CASCADE,
    CONSTRAINT fk_art_category FOREIGN KEY (category_id) REFERENCES article_categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 12. announcement_categories（お知らせカテゴリ）
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS announcement_categories (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name       VARCHAR(100) NOT NULL,
    slug       VARCHAR(100) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_anncat_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 13. announcements（お知らせ）
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS announcements (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id  INT UNSIGNED DEFAULT NULL,
    title        VARCHAR(255) NOT NULL,
    body         LONGTEXT DEFAULT NULL,
    eyecatch_url VARCHAR(500) DEFAULT NULL,
    is_important TINYINT(1)   NOT NULL DEFAULT 0,
    is_ticker    TINYINT(1)   NOT NULL DEFAULT 0,
    ticker_text  VARCHAR(500) DEFAULT NULL,
    status       ENUM('draft','published') NOT NULL DEFAULT 'draft',
    published_at DATETIME DEFAULT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_ann_category FOREIGN KEY (category_id) REFERENCES announcement_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 10. foul_events（ファールイベント）
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS foul_events (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    match_id    INT UNSIGNED NOT NULL,
    period      TINYINT UNSIGNED NOT NULL COMMENT '1=前半, 2=後半',
    team_id     INT UNSIGNED DEFAULT NULL COMMENT 'ファールを犯したチーム（任意）',
    description VARCHAR(500) NOT NULL DEFAULT '',
    sort_order  INT UNSIGNED NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_fe_match FOREIGN KEY (match_id) REFERENCES matches(id) ON DELETE CASCADE,
    CONSTRAINT fk_fe_team  FOREIGN KEY (team_id)  REFERENCES teams(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 大会情報
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS tournaments (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title             VARCHAR(255) NOT NULL,
    held_on_start     DATE NOT NULL,
    held_on_end       DATE DEFAULT NULL,
    entry_deadline    DATE DEFAULT NULL,
    venue_name        VARCHAR(255) DEFAULT NULL,
    venue_address     VARCHAR(255) DEFAULT NULL,
    format_note       VARCHAR(255) DEFAULT NULL,
    description       TEXT DEFAULT NULL,
    description_delta TEXT DEFAULT NULL,
    eyecatch_url      VARCHAR(500) DEFAULT NULL,
    rank1             VARCHAR(100) DEFAULT NULL,
    rank2             VARCHAR(100) DEFAULT NULL,
    rank3             VARCHAR(100) DEFAULT NULL,
    status            ENUM('draft','published') NOT NULL DEFAULT 'draft',
    sort_order        INT UNSIGNED NOT NULL DEFAULT 0,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tournament_documents (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tournament_id INT UNSIGNED NOT NULL,
    label         VARCHAR(100) NOT NULL,
    url           VARCHAR(500) NOT NULL,
    sort_order    INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    CONSTRAINT fk_tdoc_tournament FOREIGN KEY (tournament_id) REFERENCES tournaments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tournament_photos (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tournament_id INT UNSIGNED NOT NULL,
    media_id      INT UNSIGNED NOT NULL,
    caption       VARCHAR(255) DEFAULT NULL,
    sort_order    INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    CONSTRAINT fk_tphoto_tournament FOREIGN KEY (tournament_id) REFERENCES tournaments(id) ON DELETE CASCADE,
    CONSTRAINT fk_tphoto_media      FOREIGN KEY (media_id)      REFERENCES media(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- HISTORY（連盟の歩み）
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS history_records (
    id                 INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    event_date         VARCHAR(100) NOT NULL COMMENT '例: 昭和62年2月16日、平成13年度',
    era                ENUM('昭和','平成','令和','西暦','その他') NOT NULL DEFAULT 'その他',
    era_year           VARCHAR(10) NULL COMMENT '元号の年数（例:62、元）',
    western_year       SMALLINT NULL COMMENT '西暦年（自動算出、表示用）',
    title              VARCHAR(255) NOT NULL COMMENT '大会名・出来事',
    result_achievement TEXT NULL COMMENT '大会結果（改行区切りで複数行）',
    result_note        TEXT NULL COMMENT '補足・括弧書き情報',
    result_free        TEXT NULL COMMENT '自由記入欄',
    status             ENUM('draft','published') NOT NULL DEFAULT 'published',
    sort_order         INT NOT NULL DEFAULT 0 COMMENT '並び順',
    duplicated_from    INT NULL,
    created_at         DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
