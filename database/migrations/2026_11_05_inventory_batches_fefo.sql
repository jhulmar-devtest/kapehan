ALTER TABLE `inventory_items`
  ADD COLUMN `batch_tracking_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `purchase_to_stock_factor`;

CREATE TABLE `inventory_batches` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `inventory_item_id` INT UNSIGNED NOT NULL,
  `batch_code` VARCHAR(80) NOT NULL,
  `received_quantity` DECIMAL(12,3) NOT NULL,
  `remaining_quantity` DECIMAL(12,3) NOT NULL,
  `purchase_cost_per_stock_unit` DECIMAL(12,4) DEFAULT NULL,
  `received_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATE DEFAULT NULL,
  `status` ENUM('active','depleted','expired','void') NOT NULL DEFAULT 'active',
  `created_by_role` VARCHAR(20) DEFAULT NULL,
  `created_by_id` INT UNSIGNED DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inventory_batch_code` (`inventory_item_id`,`batch_code`),
  KEY `idx_inventory_batch_fefo` (`inventory_item_id`,`status`,`expires_at`,`id`),
  CONSTRAINT `fk_inventory_batch_item` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Preserve each existing on-hand balance as a no-expiry legacy batch.
INSERT INTO `inventory_batches`
  (`inventory_item_id`,`batch_code`,`received_quantity`,`remaining_quantity`,`purchase_cost_per_stock_unit`,`received_at`,`expires_at`,`status`)
SELECT i.id, CONCAT('LEGACY-', i.id), i.quantity_on_hand, i.quantity_on_hand, i.cost_per_unit,
       COALESCE(i.updated_at, NOW()), NULL, IF(i.quantity_on_hand > 0, 'active', 'depleted')
  FROM `inventory_items` i
 WHERE NOT EXISTS (SELECT 1 FROM `inventory_batches` b WHERE b.inventory_item_id = i.id);

ALTER TABLE `inventory_log`
  ADD COLUMN `batch_id` BIGINT UNSIGNED DEFAULT NULL AFTER `new_stock`,
  ADD KEY `idx_inventory_log_batch` (`batch_id`),
  ADD CONSTRAINT `fk_inventory_log_batch` FOREIGN KEY (`batch_id`) REFERENCES `inventory_batches` (`id`) ON DELETE SET NULL;

CREATE TABLE `inventory_order_batch_deductions` (
  `order_id` INT UNSIGNED NOT NULL,
  `inventory_item_id` INT UNSIGNED NOT NULL,
  `batch_id` BIGINT UNSIGNED NOT NULL,
  `quantity` DECIMAL(12,3) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`order_id`,`inventory_item_id`,`batch_id`),
  KEY `idx_order_batch_deduction_batch` (`batch_id`),
  CONSTRAINT `fk_order_batch_deduction_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_order_batch_deduction_item` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_order_batch_deduction_batch` FOREIGN KEY (`batch_id`) REFERENCES `inventory_batches` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
