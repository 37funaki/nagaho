-- トップページ おすすめコンテンツ（バナー）管理
CREATE TABLE IF NOT EXISTS top_banners (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  slot        TINYINT NOT NULL,
  pattern     ENUM('hero','title','image') NOT NULL DEFAULT 'title',
  bg_path     VARCHAR(500),
  link_url    VARCHAR(500),
  label       VARCHAR(200),
  title       VARCHAR(300),
  subtitle    VARCHAR(300),
  description VARCHAR(500),
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_top_banners_slot (slot)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO top_banners (slot, pattern, bg_path, link_url, label, title, subtitle, description, is_active) VALUES
(1, 'hero',  'https://images.unsplash.com/photo-1517649763962-0c623066013b?auto=format&fit=crop&w=1600&q=80', '/teams',    'PICK UP CONTENT', 'NAGAHO',            'はじめての',         '観戦・参加・ルールまでまずはここから', 1),
(2, 'title', 'https://images.unsplash.com/photo-1547347298-4074fc3086f0?auto=format&fit=crop&w=1200&q=80',  '/standings', NULL,               '観戦の楽しみ方',      NULL, NULL, 1),
(3, 'title', 'https://images.unsplash.com/photo-1517466787929-bc90951d0974?auto=format&fit=crop&w=1200&q=80', '/ranking', NULL,               'データで見るNAGAHO', NULL, NULL, 1),
(4, 'title', 'https://images.unsplash.com/photo-1511884642898-4c92249e20b6?auto=format&fit=crop&w=1200&q=80', '/news',   NULL,               'お知らせ・ニュース',  NULL, NULL, 1);
