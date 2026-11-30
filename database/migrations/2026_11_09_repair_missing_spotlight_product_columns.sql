-- Repair schema drift when the spotlight migration was recorded as applied
-- but one or both columns are absent from products.
SET @kapehan_spotlight_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'spotlight_pinned') = 0,
  'ALTER TABLE `products` ADD COLUMN `spotlight_pinned` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_available`',
  'UPDATE `products` SET `id` = `id` WHERE 0'
);
PREPARE kapehan_spotlight_stmt FROM @kapehan_spotlight_sql;
EXECUTE kapehan_spotlight_stmt;
DEALLOCATE PREPARE kapehan_spotlight_stmt;

SET @kapehan_spotlight_until_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'spotlight_pinned_until') = 0,
  'ALTER TABLE `products` ADD COLUMN `spotlight_pinned_until` DATETIME DEFAULT NULL AFTER `spotlight_pinned`',
  'UPDATE `products` SET `id` = `id` WHERE 0'
);
PREPARE kapehan_spotlight_until_stmt FROM @kapehan_spotlight_until_sql;
EXECUTE kapehan_spotlight_until_stmt;
DEALLOCATE PREPARE kapehan_spotlight_until_stmt;
