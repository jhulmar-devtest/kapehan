-- Replace fixed sweetness quantities with per-product, per-size options and
-- one or more inventory sweetener ingredients. Keep the old recipe table as
-- historical compatibility data; existing order labels remain readable.
ALTER TABLE `order_details`
  MODIFY COLUMN `sugar_level` VARCHAR(60) DEFAULT NULL,
  ADD COLUMN `sweetness_percent` TINYINT UNSIGNED DEFAULT NULL AFTER `sugar_level`;

CREATE TABLE `product_sweetness_levels` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `size_label` VARCHAR(30) NOT NULL DEFAULT '',
  `sweetness_percent` TINYINT UNSIGNED NOT NULL,
  `label` VARCHAR(50) NOT NULL,
  `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_product_sweetness_level` (`product_id`,`size_label`,`sweetness_percent`),
  KEY `idx_product_sweetness_enabled` (`product_id`,`size_label`,`is_enabled`,`sort_order`),
  CONSTRAINT `fk_product_sweetness_level_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `product_sweetness_recipes` (
  `sweetness_level_id` INT UNSIGNED NOT NULL,
  `inventory_item_id` INT UNSIGNED NOT NULL,
  `recipe_unit` VARCHAR(20) DEFAULT NULL,
  `quantity_per_drink` DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  PRIMARY KEY (`sweetness_level_id`,`inventory_item_id`),
  KEY `idx_product_sweetness_inventory` (`inventory_item_id`),
  CONSTRAINT `fk_product_sweetness_recipe_level` FOREIGN KEY (`sweetness_level_id`) REFERENCES `product_sweetness_levels` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_product_sweetness_recipe_inventory` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `order_detail_sweetener_snapshots` (
  `order_detail_id` INT UNSIGNED NOT NULL,
  `inventory_item_id` INT UNSIGNED NOT NULL,
  `inventory_item_name_snapshot` VARCHAR(120) NOT NULL,
  `quantity_per_drink_stock_unit` DECIMAL(12,3) NOT NULL,
  `quantity_used_stock_unit` DECIMAL(12,3) NOT NULL,
  `stock_unit_snapshot` VARCHAR(20) NOT NULL,
  PRIMARY KEY (`order_detail_id`,`inventory_item_id`),
  KEY `idx_order_sweetener_inventory` (`inventory_item_id`),
  CONSTRAINT `fk_order_sweetener_snapshot_detail` FOREIGN KEY (`order_detail_id`) REFERENCES `order_details` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_order_sweetener_snapshot_inventory` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Migrate existing configured recipes without inventing quantities.
-- Existing Full/Less/Half/None map to 100/75/50/0. New 25 and 120 levels
-- start disabled at zero and can be enabled after an admin sets their amounts.
INSERT INTO `product_sweetness_levels` (`product_id`,`size_label`,`sweetness_percent`,`label`,`is_enabled`,`sort_order`)
SELECT legacy.`product_id`, legacy.`size_label`, levels.`pct`, levels.`label`, levels.`is_enabled`, levels.`sort_order`
  FROM `product_sugar_recipes` legacy
  JOIN (
    SELECT 0 AS `pct`, 'No Sugar' AS `label`, 1 AS `sort_order`, 1 AS `is_enabled` UNION ALL
    SELECT 25, '25% Sweet', 2, 0 UNION ALL
    SELECT 50, '50% Sweet', 3, 1 UNION ALL
    SELECT 75, 'Less Sweet', 4, 1 UNION ALL
    SELECT 100, 'Regular', 5, 1 UNION ALL
    SELECT 120, 'Extra Sweet', 6, 0
  ) levels;

INSERT INTO `product_sweetness_recipes` (`sweetness_level_id`,`inventory_item_id`,`recipe_unit`,`quantity_per_drink`)
SELECT level_row.`id`, legacy.`inventory_item_id`, legacy.`recipe_unit`,
       CASE level_row.`sweetness_percent`
         WHEN 0 THEN legacy.`no_sugar_qty`
         WHEN 25 THEN 0
         WHEN 50 THEN legacy.`half_sugar_qty`
         WHEN 75 THEN legacy.`less_sugar_qty`
         WHEN 100 THEN legacy.`full_sugar_qty`
         WHEN 120 THEN 0
       END
  FROM `product_sugar_recipes` legacy
  JOIN `product_sweetness_levels` level_row
    ON level_row.`product_id` = legacy.`product_id`
   AND level_row.`size_label` = legacy.`size_label`;

UPDATE `order_details`
   SET `sweetness_percent` = CASE `sugar_level`
     WHEN 'No Sugar' THEN 0 WHEN '50% Sugar' THEN 50 WHEN 'Less Sugar' THEN 75 WHEN 'Full Sugar' THEN 100 ELSE NULL END
 WHERE `sugar_level` IN ('No Sugar','50% Sugar','Less Sugar','Full Sugar');
