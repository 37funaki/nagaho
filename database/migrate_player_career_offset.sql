-- players テーブルに通算成績オフセット（移行前の累計）を追加
-- phpMyAdmin の SQL タブで実行してください

ALTER TABLE players
  ADD COLUMN career_goals_offset   INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '移行前通算ゴール数'   AFTER birth_year,
  ADD COLUMN career_assists_offset INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '移行前通算アシスト数' AFTER career_goals_offset;
