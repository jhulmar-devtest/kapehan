-- Preserve an auditable before/after stock balance on inventory movements.
ALTER TABLE `inventory_log`
  ADD COLUMN `previous_stock` DECIMAL(12,3) DEFAULT NULL AFTER `actor_id`,
  ADD COLUMN `new_stock` DECIMAL(12,3) DEFAULT NULL AFTER `previous_stock`;
