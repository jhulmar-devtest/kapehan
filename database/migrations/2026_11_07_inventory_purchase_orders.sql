CREATE TABLE `inventory_purchase_orders` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `po_number` VARCHAR(32) NOT NULL,
  `supplier_id` INT UNSIGNED NOT NULL,
  `status` ENUM('draft','ordered','partially_received','received','cancelled') NOT NULL DEFAULT 'draft',
  `order_date` DATE NOT NULL,
  `expected_delivery_date` DATE DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `created_by_role` VARCHAR(20) DEFAULT NULL,
  `created_by_id` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inventory_po_number` (`po_number`),
  KEY `idx_inventory_po_supplier_status` (`supplier_id`,`status`,`order_date`),
  CONSTRAINT `fk_inventory_po_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `inventory_suppliers` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `inventory_purchase_order_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `purchase_order_id` BIGINT UNSIGNED NOT NULL,
  `inventory_item_id` INT UNSIGNED NOT NULL,
  `item_name_snapshot` VARCHAR(120) NOT NULL,
  `purchase_unit_snapshot` VARCHAR(20) NOT NULL,
  `conversion_factor_snapshot` DECIMAL(14,6) NOT NULL,
  `requested_quantity` DECIMAL(12,3) NOT NULL,
  `received_quantity` DECIMAL(12,3) NOT NULL DEFAULT 0,
  `unit_cost` DECIMAL(12,4) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_inventory_po_item_po` (`purchase_order_id`,`id`),
  KEY `idx_inventory_po_item_inventory` (`inventory_item_id`),
  CONSTRAINT `fk_inventory_po_item_po` FOREIGN KEY (`purchase_order_id`) REFERENCES `inventory_purchase_orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_inventory_po_item_inventory` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `inventory_purchase_receipts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `purchase_order_id` BIGINT UNSIGNED NOT NULL,
  `request_key` CHAR(36) NOT NULL,
  `received_by_role` VARCHAR(20) DEFAULT NULL,
  `received_by_id` INT UNSIGNED DEFAULT NULL,
  `received_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inventory_receipt_request` (`request_key`),
  KEY `idx_inventory_receipt_po` (`purchase_order_id`,`received_at`),
  CONSTRAINT `fk_inventory_receipt_po` FOREIGN KEY (`purchase_order_id`) REFERENCES `inventory_purchase_orders` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `inventory_purchase_receipt_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `receipt_id` BIGINT UNSIGNED NOT NULL,
  `purchase_order_item_id` BIGINT UNSIGNED NOT NULL,
  `received_purchase_quantity` DECIMAL(12,3) NOT NULL,
  `received_stock_quantity` DECIMAL(12,3) NOT NULL,
  `batch_id` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_receipt_po_line` (`receipt_id`,`purchase_order_item_id`),
  KEY `idx_receipt_item_po_line` (`purchase_order_item_id`),
  CONSTRAINT `fk_receipt_item_receipt` FOREIGN KEY (`receipt_id`) REFERENCES `inventory_purchase_receipts` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_receipt_item_po_line` FOREIGN KEY (`purchase_order_item_id`) REFERENCES `inventory_purchase_order_items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_receipt_item_batch` FOREIGN KEY (`batch_id`) REFERENCES `inventory_batches` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
