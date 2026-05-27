-- FVスライドショー・テキスト・CTA設定

CREATE TABLE IF NOT EXISTS hero_slides (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  sort_order INT NOT NULL DEFAULT 0,
  media_type ENUM('image','video') NOT NULL DEFAULT 'image',
  media_url  VARCHAR(1000) NOT NULL,
  is_active  TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hero_settings (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  setting_key   VARCHAR(100) NOT NULL,
  setting_value TEXT,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_hero_settings_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- デフォルトスライド（既存の Unsplash 画像）
INSERT IGNORE INTO hero_slides (sort_order, media_type, media_url) VALUES
(1, 'image', 'https://images.unsplash.com/photo-1515703407324-5f753afd8be8?auto=format&fit=crop&w=1800&q=80'),
(2, 'image', 'https://images.unsplash.com/photo-1517649763962-0c623066013b?auto=format&fit=crop&w=1800&q=80'),
(3, 'image', 'https://images.unsplash.com/photo-1547347298-4074fc3086f0?auto=format&fit=crop&w=1800&q=80');

-- デフォルト設定
INSERT IGNORE INTO hero_settings (setting_key, setting_value) VALUES
('headline_main',   '氷上で、'),
('headline_accent', '誰でも熱狂できる。'),
('subtext',         '秋田県ながぐつアイスホッケーリーグ。試合結果・順位表・個人成績をリアルタイムで確認できる公式サイト。'),
('cta_1_text',  '試合結果を見る'),
('cta_1_url',   '/results'),
('cta_1_style', 'primary'),
('cta_2_text',  '順位表'),
('cta_2_url',   '/standings'),
('cta_2_style', 'ghost'),
('cta_3_text',  '個人ランキング'),
('cta_3_url',   '/ranking'),
('cta_3_style', 'cyan');
