-- ローカルURLを本番URLに一括置換
-- パターン1: http://localhost:8888/mina_claude/public → https://nagaho-akita.com
-- パターン2: /mina_claude/public → （空）※パスに残っているケース

-- media
UPDATE media SET public_url = REPLACE(public_url, 'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE public_url LIKE '%localhost%';
UPDATE media SET file_path  = REPLACE(file_path,  'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE file_path  LIKE '%localhost%';

-- hero_slides
UPDATE hero_slides SET media_url = REPLACE(media_url, 'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE media_url LIKE '%localhost%';

-- sponsors
UPDATE sponsors SET logo_path = REPLACE(logo_path, 'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE logo_path LIKE '%localhost%';
UPDATE sponsors SET link_url  = REPLACE(link_url,  'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE link_url  LIKE '%localhost%';

-- teams
UPDATE teams SET logo_path = REPLACE(logo_path, 'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE logo_path LIKE '%localhost%';

-- articles
UPDATE articles SET eyecatch_url = REPLACE(eyecatch_url, 'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE eyecatch_url LIKE '%localhost%';
UPDATE articles SET og_image_url = REPLACE(og_image_url, 'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE og_image_url LIKE '%localhost%';
UPDATE articles SET body         = REPLACE(body,         'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE body         LIKE '%localhost%';

-- announcements
UPDATE announcements SET eyecatch_url = REPLACE(eyecatch_url, 'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE eyecatch_url LIKE '%localhost%';
UPDATE announcements SET body         = REPLACE(body,         'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE body         LIKE '%localhost%';

-- top_banners
UPDATE top_banners SET bg_path  = REPLACE(bg_path,  'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE bg_path  LIKE '%localhost%';
UPDATE top_banners SET link_url = REPLACE(link_url, 'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE link_url LIKE '%localhost%';

-- pages
UPDATE pages SET og_image_url = REPLACE(og_image_url, 'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE og_image_url LIKE '%localhost%';
UPDATE pages SET fv_image_url = REPLACE(fv_image_url, 'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE fv_image_url LIKE '%localhost%';
UPDATE pages SET body         = REPLACE(body,         'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE body         LIKE '%localhost%';
UPDATE pages SET custom_html  = REPLACE(custom_html,  'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE custom_html  LIKE '%localhost%';

-- settings（site_logo_url など）
UPDATE settings SET value = REPLACE(value, 'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE value LIKE '%localhost%';

-- tournaments
UPDATE tournaments SET eyecatch_url = REPLACE(eyecatch_url, 'http://localhost:8888/mina_claude/public', 'https://nagaho-akita.com') WHERE eyecatch_url LIKE '%localhost%';

-- =====================================================
-- パターン2: /mina_claude/public が残っているものを除去
-- =====================================================
UPDATE media        SET public_url   = REPLACE(public_url,   '/mina_claude/public', '') WHERE public_url   LIKE '%/mina_claude/public%';
UPDATE media        SET file_path    = REPLACE(file_path,    '/mina_claude/public', '') WHERE file_path    LIKE '%/mina_claude/public%';
UPDATE hero_slides  SET media_url    = REPLACE(media_url,    '/mina_claude/public', '') WHERE media_url    LIKE '%/mina_claude/public%';
UPDATE sponsors     SET logo_path    = REPLACE(logo_path,    '/mina_claude/public', '') WHERE logo_path    LIKE '%/mina_claude/public%';
UPDATE sponsors     SET link_url     = REPLACE(link_url,     '/mina_claude/public', '') WHERE link_url     LIKE '%/mina_claude/public%';
UPDATE teams        SET logo_path    = REPLACE(logo_path,    '/mina_claude/public', '') WHERE logo_path    LIKE '%/mina_claude/public%';
UPDATE articles     SET eyecatch_url = REPLACE(eyecatch_url, '/mina_claude/public', '') WHERE eyecatch_url LIKE '%/mina_claude/public%';
UPDATE articles     SET og_image_url = REPLACE(og_image_url, '/mina_claude/public', '') WHERE og_image_url LIKE '%/mina_claude/public%';
UPDATE articles     SET body         = REPLACE(body,         '/mina_claude/public', '') WHERE body         LIKE '%/mina_claude/public%';
UPDATE announcements SET eyecatch_url = REPLACE(eyecatch_url,'/mina_claude/public', '') WHERE eyecatch_url LIKE '%/mina_claude/public%';
UPDATE announcements SET body         = REPLACE(body,        '/mina_claude/public', '') WHERE body         LIKE '%/mina_claude/public%';
UPDATE top_banners  SET bg_path      = REPLACE(bg_path,      '/mina_claude/public', '') WHERE bg_path      LIKE '%/mina_claude/public%';
UPDATE top_banners  SET link_url     = REPLACE(link_url,     '/mina_claude/public', '') WHERE link_url     LIKE '%/mina_claude/public%';
UPDATE pages        SET og_image_url = REPLACE(og_image_url, '/mina_claude/public', '') WHERE og_image_url LIKE '%/mina_claude/public%';
UPDATE pages        SET fv_image_url = REPLACE(fv_image_url, '/mina_claude/public', '') WHERE fv_image_url LIKE '%/mina_claude/public%';
UPDATE pages        SET body         = REPLACE(body,         '/mina_claude/public', '') WHERE body         LIKE '%/mina_claude/public%';
UPDATE pages        SET custom_html  = REPLACE(custom_html,  '/mina_claude/public', '') WHERE custom_html  LIKE '%/mina_claude/public%';
UPDATE settings     SET value        = REPLACE(value,        '/mina_claude/public', '') WHERE value        LIKE '%/mina_claude/public%';
UPDATE tournaments  SET eyecatch_url = REPLACE(eyecatch_url, '/mina_claude/public', '') WHERE eyecatch_url LIKE '%/mina_claude/public%';
