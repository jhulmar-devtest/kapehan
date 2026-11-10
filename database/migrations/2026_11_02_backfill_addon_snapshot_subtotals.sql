UPDATE order_detail_addons
SET subtotal_at_time = ROUND(price_at_time * quantity_per_product, 2)
WHERE subtotal_at_time = 0 AND price_at_time > 0;
