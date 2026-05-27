-- メディアライブラリ テーブル作成
CREATE TABLE IF NOT EXISTS `media` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uploader_id`       INT UNSIGNED NOT NULL DEFAULT 0,
  `original_filename` VARCHAR(255) NOT NULL DEFAULT '',
  `stored_filename`   VARCHAR(255) NOT NULL DEFAULT '',
  `file_path`         VARCHAR(500) NOT NULL DEFAULT '',
  `public_url`        VARCHAR(1000) NOT NULL DEFAULT '',
  `mime_type`         VARCHAR(100) NOT NULL DEFAULT '',
  `file_size`         INT UNSIGNED NOT NULL DEFAULT 0,
  `alt_text`          VARCHAR(500) NULL DEFAULT NULL,
  `caption`           VARCHAR(1000) NULL DEFAULT NULL,
  `created_at`        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_uploader` (`uploader_id`),
  INDEX `idx_mime`     (`mime_type`),
  INDEX `idx_created`  (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
