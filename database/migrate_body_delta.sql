-- articles と announcements に body_delta カラムを追加
ALTER TABLE `articles`
  ADD COLUMN `body_delta` LONGTEXT NULL DEFAULT NULL AFTER `body`;

ALTER TABLE `announcements`
  ADD COLUMN `body_delta` LONGTEXT NULL DEFAULT NULL AFTER `body`;
