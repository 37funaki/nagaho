-- ps_eventsにperiodカラムを追加するマイグレーション
-- phpMyAdminのSQLタブで実行してください

ALTER TABLE ps_events
  ADD COLUMN period TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1=前半, 2=後半'
  AFTER match_id;
