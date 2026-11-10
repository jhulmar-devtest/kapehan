-- Keep the walk-in PWD/Senior VAT exemption and discount breakdown on the order
-- so receipts and reports can explain the amount collected after checkout.
ALTER TABLE `orders`
  ADD COLUMN `subtotal_amount` DECIMAL(10,2) DEFAULT NULL AFTER `total_amount`,
  ADD COLUMN `vat_amount` DECIMAL(10,2) DEFAULT NULL AFTER `subtotal_amount`,
  ADD COLUMN `vat_exemption_amount` DECIMAL(10,2) DEFAULT NULL AFTER `vat_amount`,
  ADD COLUMN `discount_type` ENUM('none','pwd','senior') DEFAULT NULL AFTER `vat_exemption_amount`,
  ADD COLUMN `discount_amount` DECIMAL(10,2) DEFAULT NULL AFTER `discount_type`;
