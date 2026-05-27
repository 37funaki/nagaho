-- トップページ おすすめ動画
CREATE TABLE IF NOT EXISTS site_videos (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  title       VARCHAR(200),
  youtube_url VARCHAR(500) NOT NULL,
  sort_order  INT NOT NULL DEFAULT 0,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_site_videos_sort (sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- チームおすすめ動画（最大2件）
CREATE TABLE IF NOT EXISTS team_videos (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  team_id     INT NOT NULL,
  title       VARCHAR(200),
  youtube_url VARCHAR(500) NOT NULL,
  sort_order  TINYINT NOT NULL DEFAULT 1,
  INDEX idx_team_videos_team_id (team_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
