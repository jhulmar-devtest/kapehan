CREATE TABLE `inventory_waste_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_key` CHAR(36) NOT NULL,
  `inventory_item_id` INT UNSIGNED NOT NULL,
  `selected_batch_id` BIGINT UNSIGNED DEFAULT NULL,
  `quantity` DECIMAL(12,3) NOT NULL,
  `unit_snapshot` VARCHAR(20) NOT NULL,
  `waste_reason` ENUM('expired','damaged','spilled','preparation_error','spoiled','quality_issue','other') NOT NULL,
  `description` VARCHAR(500) DEFAULT NULL,
  `unit_cost_snapshot` DECIMAL(12,4) DEFAULT NULL,
  `estimated_loss` DECIMAL(14,2) DEFAULT NULL,
  `recorded_by_role` VARCHAR(20) DEFAULT NULL,
  `recorded_by_id` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inventory_waste_request` (`request_key`),
  KEY `idx_inventory_waste_item_date` (`inventory_item_id`,`created_at`),
  KEY `idx_inventory_waste_reason_date` (`waste_reason`,`created_at`),
  CONSTRAINT `fk_inventory_waste_item` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_inventory_waste_selected_batch` FOREIGN KEY (`selected_batch_id`) REFERENCES `inventory_batches` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `inventory_waste_batch_allocations` (
  `waste_id` BIGINT UNSIGNED NOT NULL,
  `batch_id` BIGINT UNSIGNED NOT NULL,
  `quantity` DECIMAL(12,3) NOT NULL,
  PRIMARY KEY (`waste_id`,`batch_id`),
  KEY `idx_inventory_waste_allocation_batch` (`batch_id`),
  CONSTRAINT `fk_inventory_waste_allocation_record` FOREIGN KEY (`waste_id`) REFERENCES `inventory_waste_records` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_inventory_waste_allocation_batch` FOREIGN KEY (`batch_id`) REFERENCES `inventory_batches` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
