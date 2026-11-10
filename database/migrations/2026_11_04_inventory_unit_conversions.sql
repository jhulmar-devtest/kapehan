-- Keep inventory_items.unit as the stored stock unit. Purchase units may
-- differ, and recipe units are explicit so conversions are validated.
ALTER TABLE `inventory_items`
  ADD COLUMN `purchase_unit` VARCHAR(20) DEFAULT NULL AFTER `unit`,
  ADD COLUMN `purchase_to_stock_factor` DECIMAL(14,6) NOT NULL DEFAULT 1.000000 AFTER `purchase_unit`;

UPDATE `inventory_items` SET `purchase_unit` = `unit` WHERE `purchase_unit` IS NULL OR `purchase_unit` = '';

ALTER TABLE `product_ingredients`
  ADD COLUMN `recipe_unit` VARCHAR(20) DEFAULT NULL AFTER `size_label`;

ALTER TABLE `addon_ingredients`
  ADD COLUMN `recipe_unit` VARCHAR(20) DEFAULT NULL AFTER `inventory_item_id`;

ALTER TABLE `order_detail_addon_ingredients`
  ADD COLUMN `recipe_unit` VARCHAR(20) DEFAULT NULL AFTER `qty_per_addon`;
