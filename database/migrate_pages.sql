-- 固定ページ管理テーブル
CREATE TABLE IF NOT EXISTS `pages` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `parent_id`        INT UNSIGNED NULL DEFAULT NULL,
  `template`         ENUM('generic','free') NOT NULL DEFAULT 'generic',
  `title`            VARCHAR(255) NOT NULL DEFAULT '',
  `slug`             VARCHAR(255) NOT NULL DEFAULT '',
  `meta_title`       VARCHAR(255) NULL DEFAULT NULL,
  `meta_description` TEXT NULL DEFAULT NULL,
  `og_image_url`     VARCHAR(1000) NULL DEFAULT NULL,
  `fv_image_url`     VARCHAR(1000) NULL DEFAULT NULL,
  `body`             LONGTEXT NULL DEFAULT NULL,
  `body_delta`       LONGTEXT NULL DEFAULT NULL,
  `custom_html`      LONGTEXT NULL DEFAULT NULL,
  `status`           ENUM('draft','published') NOT NULL DEFAULT 'draft',
  `is_noindex`       TINYINT(1) NOT NULL DEFAULT 0,
  `sort_order`       INT UNSIGNED NOT NULL DEFAULT 0,
  `duplicated_from`  INT UNSIGNED NULL DEFAULT NULL,
  `created_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_slug` (`slug`),
  INDEX `idx_status`     (`status`),
  INDEX `idx_parent`     (`parent_id`),
  INDEX `idx_sort`       (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- グローバルナビゲーションテーブル
CREATE TABLE IF NOT EXISTS `navigation` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `label`      VARCHAR(100) NOT NULL DEFAULT '',
  `url`        VARCHAR(500) NOT NULL DEFAULT '',
  `page_id`    INT UNSIGNED NULL DEFAULT NULL,
  `parent_id`  INT UNSIGNED NULL DEFAULT NULL,
  `target`     ENUM('_self','_blank') NOT NULL DEFAULT '_self',
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_active`  TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_parent` (`parent_id`),
  INDEX `idx_active` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
