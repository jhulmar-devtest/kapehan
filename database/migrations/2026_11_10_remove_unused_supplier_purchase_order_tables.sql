-- Supplier and purchase-order features were removed from the application.
-- The affected tables and inventory_batches.supplier_id were verified empty.
-- Drop dependent tables first, then remove the obsolete batch relationship.
DROP TABLE IF EXISTS `inventory_purchase_receipt_items`;
DROP TABLE IF EXISTS `inventory_purchase_receipts`;
DROP TABLE IF EXISTS `inventory_purchase_order_items`;
DROP TABLE IF EXISTS `inventory_purchase_orders`;
DROP TABLE IF EXISTS `inventory_item_suppliers`;

ALTER TABLE `inventory_batches`
  DROP FOREIGN KEY `fk_inventory_batch_supplier`,
  DROP INDEX `idx_inventory_batch_supplier`,
  DROP COLUMN `supplier_id`;

DROP TABLE IF EXISTS `inventory_suppliers`;
