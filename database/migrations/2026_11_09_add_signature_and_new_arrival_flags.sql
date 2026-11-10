-- Product merchandising controls for the shared customer menu.
ALTER TABLE `products`
  ADD COLUMN `is_signature` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_available`,
  ADD COLUMN `is_new_arrival` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_signature`,
  ADD KEY `idx_products_signature_menu` (`is_signature`, `is_available`, `archived_at`),
  ADD KEY `idx_products_new_arrival_menu` (`is_new_arrival`, `is_available`, `created_at`);
