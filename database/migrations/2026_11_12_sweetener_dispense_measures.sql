-- Optional serving-unit description for sweetness recipes. The stored recipe
-- quantities remain in recipe_unit for exact inventory conversion/deduction.
ALTER TABLE `product_sweetness_recipes`
  ADD COLUMN `dispense_label` VARCHAR(30) DEFAULT NULL AFTER `recipe_unit`,
  ADD COLUMN `quantity_per_dispense` DECIMAL(12,3) DEFAULT NULL AFTER `dispense_label`;

ALTER TABLE `order_details`
  ADD COLUMN `sweetness_measure_snapshot` VARCHAR(300) DEFAULT NULL AFTER `sweetness_percent`;
