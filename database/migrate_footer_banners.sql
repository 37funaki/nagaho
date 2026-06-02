-- フッター「NAGAHO TOOLS」バナー管理（スポンサーセクション上部に表示）
CREATE TABLE IF NOT EXISTS footer_banners (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  slot        TINYINT NOT NULL,
  image_path  VARCHAR(500),
  link_url    VARCHAR(500),
  label       VARCHAR(200),
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_footer_banners_slot (slot)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO footer_banners (slot, image_path, link_url, label, is_active) VALUES
(1, NULL, NULL, 'バナー1', 1),
(2, NULL, NULL, 'バナー2', 1);
