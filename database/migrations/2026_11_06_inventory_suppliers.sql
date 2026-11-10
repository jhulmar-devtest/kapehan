CREATE TABLE `inventory_suppliers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_name` VARCHAR(160) NOT NULL,
  `contact_person` VARCHAR(120) DEFAULT NULL,
  `contact_number` VARCHAR(40) DEFAULT NULL,
  `email_address` VARCHAR(190) DEFAULT NULL,
  `business_address` VARCHAR(500) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_inventory_supplier_active_name` (`is_active`,`supplier_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `inventory_item_suppliers` (
  `inventory_item_id` INT UNSIGNED NOT NULL,
  `supplier_id` INT UNSIGNED NOT NULL,
  `supplier_item_code` VARCHAR(100) DEFAULT NULL,
  `last_purchase_cost` DECIMAL(12,4) DEFAULT NULL,
  `is_preferred` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`inventory_item_id`,`supplier_id`),
  KEY `idx_item_supplier_supplier` (`supplier_id`,`inventory_item_id`),
  CONSTRAINT `fk_item_supplier_item` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_item_supplier_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `inventory_suppliers` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `inventory_batches`
  ADD COLUMN `supplier_id` INT UNSIGNED DEFAULT NULL AFTER `inventory_item_id`,
  ADD KEY `idx_inventory_batch_supplier` (`supplier_id`),
  ADD CONSTRAINT `fk_inventory_batch_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `inventory_suppliers` (`id`) ON DELETE SET NULL;
