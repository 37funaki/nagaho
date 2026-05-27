-- ファールイベントテーブル追加マイグレーション
-- 実行方法: MySQL/phpMyAdminでこのSQLを実行してください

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
