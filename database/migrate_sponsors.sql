-- スポンサー管理テーブル

CREATE TABLE IF NOT EXISTS sponsor_tiers (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tier_level TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1=大, 2=中, 3=小',
    name       VARCHAR(100) NOT NULL DEFAULT '',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uk_tier_level (tier_level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- デフォルト3段階
INSERT INTO sponsor_tiers (tier_level, name, sort_order) VALUES
(1, 'メインスポンサー',     1),
(2, 'オフィシャルスポンサー', 2),
(3, 'サポーター',          3)
ON DUPLICATE KEY UPDATE sort_order = VALUES(sort_order);

CREATE TABLE IF NOT EXISTS sponsors (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tier_id    INT UNSIGNED NOT NULL,
    name       VARCHAR(200) NOT NULL DEFAULT '',
    logo_path  VARCHAR(500) NOT NULL DEFAULT '',
    link_url   VARCHAR(1000) NOT NULL DEFAULT '',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    is_active  TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (tier_id) REFERENCES sponsor_tiers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
