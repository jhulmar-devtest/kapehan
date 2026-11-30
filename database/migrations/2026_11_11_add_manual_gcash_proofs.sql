ALTER TABLE `payments`
  ADD COLUMN `gcash_qr_key_snapshot` VARCHAR(52) DEFAULT NULL AFTER `recipient_number`;

CREATE TABLE `payment_proofs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payment_id` INT UNSIGNED NOT NULL,
  `file_key` CHAR(52) NOT NULL,
  `extracted_reference` VARCHAR(20) DEFAULT NULL,
  `ocr_available` TINYINT(1) NOT NULL DEFAULT 0,
  `review_status` ENUM('submitted','verified','rejected') NOT NULL DEFAULT 'submitted',
  `review_note` VARCHAR(255) DEFAULT NULL,
  `reviewed_by_role` VARCHAR(30) DEFAULT NULL,
  `reviewed_by_id` INT UNSIGNED DEFAULT NULL,
  `reviewed_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_payment_proofs_payment_created` (`payment_id`,`created_at`,`id`),
  KEY `idx_payment_proofs_status` (`review_status`,`created_at`),
  CONSTRAINT `fk_payment_proofs_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
