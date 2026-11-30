-- Track one measured sweetener ingredient at different amounts for each
-- sweetness choice. An optional size row overrides the default quantities.
ALTER TABLE `order_details`
  ADD COLUMN `sugar_level` ENUM('Full Sugar','Less Sugar','50% Sugar','No Sugar') DEFAULT NULL AFTER `customization_note`;

CREATE TABLE `product_sugar_recipes` (
  `product_id` INT UNSIGNED NOT NULL,
  `size_label` VARCHAR(30) NOT NULL DEFAULT '',
  `inventory_item_id` INT UNSIGNED NOT NULL,
  `recipe_unit` VARCHAR(20) DEFAULT NULL,
  `full_sugar_qty` DECIMAL(12,3) NOT NULL,
  `less_sugar_qty` DECIMAL(12,3) NOT NULL,
  `half_sugar_qty` DECIMAL(12,3) NOT NULL,
  `no_sugar_qty` DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`product_id`,`size_label`),
  KEY `idx_product_sugar_inventory_item` (`inventory_item_id`),
  CONSTRAINT `fk_product_sugar_recipe_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_product_sugar_recipe_inventory` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
