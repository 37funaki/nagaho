-- teamsテーブルにチームカラー2を追加
-- phpMyAdmin の SQL タブで実行してください

ALTER TABLE teams
  ADD COLUMN color_code_2 VARCHAR(7) DEFAULT NULL COMMENT 'チームカラー2 (#RRGGBB)'
  AFTER color_code;
