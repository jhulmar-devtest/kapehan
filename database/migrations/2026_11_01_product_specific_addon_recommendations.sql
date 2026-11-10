-- Keep add-ons as a global catalog while storing per-product recommendations
-- and explicit compatibility overrides. Existing assignments remain recommended.
ALTER TABLE addons
  ADD COLUMN description VARCHAR(500) NULL AFTER name,
  ADD COLUMN measurement_unit VARCHAR(40) NOT NULL DEFAULT 'serving' AFTER price,
  ADD COLUMN default_quantity DECIMAL(8,3) NOT NULL DEFAULT 1.000 AFTER measurement_unit;

ALTER TABLE product_addons
  ADD COLUMN is_recommended TINYINT(1) NOT NULL DEFAULT 1 AFTER addon_id,
  ADD COLUMN is_available TINYINT(1) NOT NULL DEFAULT 1 AFTER is_recommended,
  ADD COLUMN default_quantity DECIMAL(8,3) NOT NULL DEFAULT 1.000 AFTER is_available,
  ADD COLUMN sort_order INT NOT NULL DEFAULT 0 AFTER default_quantity;

ALTER TABLE order_detail_addons
  ADD COLUMN measurement_unit_snapshot VARCHAR(40) NOT NULL DEFAULT 'serving' AFTER addon_name_snapshot,
  ADD COLUMN measurement_amount_snapshot DECIMAL(8,3) NOT NULL DEFAULT 1.000 AFTER measurement_unit_snapshot,
  ADD COLUMN subtotal_at_time DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER price_at_time;

-- Preserve a useful label for old orders where the existing inventory recipe
-- has one unambiguous unit. Multi-ingredient add-ons keep the safe generic unit.
UPDATE order_detail_addons oda
JOIN (
  SELECT ai.addon_id, MIN(i.unit) AS unit_name, COUNT(DISTINCT i.unit) AS unit_count
  FROM addon_ingredients ai
  JOIN inventory_items i ON i.id = ai.inventory_item_id
  GROUP BY ai.addon_id
) recipe ON recipe.addon_id = oda.addon_id
JOIN addons a ON a.id = oda.addon_id
SET oda.measurement_unit_snapshot = recipe.unit_name
WHERE recipe.unit_count = 1;


