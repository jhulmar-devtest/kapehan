<?php

/** Rebuild an order line from current catalog data instead of trusting browser prices. */
function priceOrderLine(PDO $db, array $item): array
{
  $productId = (int) ($item['product_id'] ?? $item['productId'] ?? 0);
  $stmt = $db->prepare('SELECT p.id, p.name, p.price, p.has_sizes, p.has_sugar, p.is_available FROM products p JOIN categories c ON c.id = p.category_id WHERE p.id = ? AND p.archived_at IS NULL AND c.archived_at IS NULL');
  $stmt->execute([$productId]);
  $product = $stmt->fetch(PDO::FETCH_ASSOC);
  if (!$product || !(int) $product['is_available']) {
    throw new RuntimeException('A selected product is no longer available. Please refresh the menu.');
  }

  $qty = (int) ($item['qty'] ?? 1);
  if ($qty < 1 || $qty > 99) throw new RuntimeException('Product quantity must be between 1 and 99.');

  $size = trim((string) ($item['size'] ?? ''));
  $sizeAdjustment = 0.0;
  if ((int) $product['has_sizes']) {
    if ($size === '') throw new RuntimeException('Choose a size for ' . $product['name'] . '.');
    $sizeStmt = $db->prepare('SELECT price_adjustment FROM size_options WHERE label = ? AND is_active = 1 AND archived_at IS NULL');
    $sizeStmt->execute([$size]);
    $adjustment = $sizeStmt->fetchColumn();
    if ($adjustment === false) throw new RuntimeException('That size is no longer available for ' . $product['name'] . '.');
    $sizeAdjustment = (float) $adjustment;
  } else {
    $size = '';
  }

  $sweetnessPercent = null;
  $sweetnessLabel = null;
  $sweetnessMeasureSnapshot = '';
  $sweetenerIngredients = [];
  $requestedSweetness = $item['sweetness_percent'] ?? $item['sweetness'] ?? $item['sugar'] ?? $item['sugar_level'] ?? '';
  if (!is_scalar($requestedSweetness)) $requestedSweetness = '';
  $requestedSweetness = trim((string) $requestedSweetness);
  if ((int) $product['has_sugar'] === 1) {
    $sweetnessOptions = inventorySweetnessOptions($db, $productId, $size);
    if ($sweetnessOptions) {
      $sweetnessPercent = $requestedSweetness === ''
        ? (in_array(100, array_column($sweetnessOptions, 'percent'), true) ? 100 : (int) $sweetnessOptions[0]['percent'])
        : inventorySweetnessPercentFromSelection($requestedSweetness);
      $selectedOption = null;
      foreach ($sweetnessOptions as $option) if ((int) $option['percent'] === $sweetnessPercent) $selectedOption = $option;
      if (!$selectedOption) throw new RuntimeException('Choose an enabled sweetness option for ' . $product['name'] . '.');
      $sweetnessLabel = (string) $selectedOption['label'];
      $sweetnessMeasureSnapshot = implode(' · ', array_map('strval', $selectedOption['details'] ?? []));
      $sweetnessConfig = inventorySweetnessConfig($db, $productId, $size, $sweetnessPercent);
      $sweetenerIngredients = $sweetnessConfig['ingredients'];
    } elseif ($requestedSweetness !== '' && inventorySweetnessPercentFromSelection($requestedSweetness) === null) {
      throw new RuntimeException('Sweetness options are not configured for ' . $product['name'] . '. Refresh the menu and try again.');
    }
  } elseif ($requestedSweetness !== '') {
    throw new RuntimeException('Sweetness options are not available for ' . $product['name'] . '. Refresh the menu and try again.');
  }

  $addonIds = $item['addon_ids'] ?? [];
  $addonQuantities = $item['addon_quantities'] ?? [];
  if (!is_array($addonQuantities)) $addonQuantities = [];
  if (!is_array($addonIds)) $addonIds = [];
  // Accept old saved carts during rollout, but resolve add-ons only against
  // the active catalog and still price them from the DB. Product assignments
  // mark recommendations; they do not restrict customer experimentation.
  if (!$addonIds && !empty($item['addons']) && is_array($item['addons'])) {
    $addonIds = array_map('strval', $item['addons']);
  }
  $addonIds = array_values(array_unique(array_filter(array_map('strval', $addonIds), static fn($v) => $v !== '')));
  $addons = [];
  if ($addonIds) {
    $choices = $db->prepare(
      "SELECT a.id, a.name, a.price, a.measurement_unit,
              a.default_quantity AS default_quantity
         FROM addons a
        WHERE a.status = 'active' AND a.archived_at IS NULL
          AND EXISTS (SELECT 1 FROM addon_ingredients ai WHERE ai.addon_id = a.id)"
    );
    $choices->execute();
    $allowed = [];
    foreach ($choices->fetchAll(PDO::FETCH_ASSOC) as $choice) {
      $allowed[(string) $choice['id']] = $choice;
      $allowed[(string) $choice['name']] = $choice;
    }
    foreach ($addonIds as $addonKey) {
      if (!isset($allowed[$addonKey])) throw new RuntimeException('An add-on is no longer available for ' . $product['name'] . '.');
      $choice = $allowed[$addonKey];
      $selectedQuantity = $addonQuantities[(string) $choice['id']] ?? $addonQuantities[(int) $choice['id']] ?? 1;
      if (!is_numeric($selectedQuantity) || (float) $selectedQuantity < 1 || (float) $selectedQuantity > 20 || (int) $selectedQuantity != (float) $selectedQuantity) {
        throw new RuntimeException('Add-on quantity must be a whole number between 1 and 20.');
      }
      $selectedQuantity = (int) $selectedQuantity;
      $recipe = $db->prepare(
        'SELECT ai.inventory_item_id, ai.qty_per_unit, ai.recipe_unit, i.name
           FROM addon_ingredients ai JOIN inventory_items i ON i.id = ai.inventory_item_id
          WHERE ai.addon_id = ?'
      );
      $recipe->execute([(int) $choice['id']]);
      $ingredients = $recipe->fetchAll(PDO::FETCH_ASSOC);
      if (!$ingredients) throw new RuntimeException('Inventory use is not configured for the ' . $choice['name'] . ' add-on.');
      $addons[] = [
        'id' => (int) $choice['id'],
        'name' => $choice['name'],
        'price' => (float) $choice['price'],
        'measurement_unit' => (string) $choice['measurement_unit'],
        'quantity' => $selectedQuantity,
        'default_quantity' => (float) $choice['default_quantity'],
        'ingredients' => array_map(static fn($row) => [
          'inventory_item_id' => (int) $row['inventory_item_id'],
          'inventory_item_name' => $row['name'],
          'qty_per_addon' => (float) $row['qty_per_unit'] * (float) $choice['default_quantity'],
          'recipe_unit' => (string) ($row['recipe_unit'] ?? ''),
        ], $ingredients),
      ];
    }
  }

  $addonTotal = array_sum(array_map(static fn($addon) => (float) $addon['price'] * (int) $addon['quantity'], $addons));
  $price = round((float) $product['price'] + $sizeAdjustment + $addonTotal, 2);
  // Client prices are comparison-only: they let us stop checkout when the
  // catalog changed while the cart was open, but never determine the charge.
  $displayedPrice = $item['displayed_price'] ?? $item['unit_price'] ?? $item['price'] ?? null;
  if ($displayedPrice !== null && is_numeric($displayedPrice) && abs(round((float) $displayedPrice, 2) - $price) > 0.009) {
    throw new RuntimeException('A menu price or option changed while your cart was open. Please refresh your cart and review the updated total.');
  }
  $notes = [];
  if ($size !== '') $notes[] = $size;
  if ($sweetnessLabel !== null) $notes[] = $sweetnessLabel;
  if ($sweetnessMeasureSnapshot !== '') $notes[] = 'Sweetener: ' . $sweetnessMeasureSnapshot;
  if ($addons) $notes[] = '+' . implode(', +', array_map(static fn($addon) => $addon['name'] . ' ' . $addon['quantity'] . ' ' . $addon['measurement_unit'], $addons));
  $customNote = trim((string) ($item['custom_note'] ?? $item['customNote'] ?? $item['note'] ?? ''));
  if ($customNote !== '') $notes[] = sanitizeString($customNote, 180);

  return [
    'product_id' => (int) $product['id'],
    'qty' => $qty,
    'sugar_level' => $sweetnessLabel,
    'sweetness_percent' => $sweetnessPercent,
    'sweetness_measure_snapshot' => sanitizeString($sweetnessMeasureSnapshot, 300),
    'sweetener_ingredients' => $sweetenerIngredients,
    'price' => $price,
    'sub' => round($price * $qty, 2),
    'note' => sanitizeString(implode(' · ', $notes), 300),
    'addons' => $addons,
  ];
}

/** Save exact selected sweetener use so later recipe edits cannot rewrite history. */
function saveOrderLineSweetenerSnapshots(PDO $db, int $detailId, int $quantity, array $ingredients): void
{
  if (!$ingredients) return;
  $stmt = $db->prepare(
    'INSERT INTO order_detail_sweetener_snapshots
      (order_detail_id, inventory_item_id, inventory_item_name_snapshot, quantity_per_drink_stock_unit, quantity_used_stock_unit, stock_unit_snapshot)
     VALUES (?, ?, ?, ?, ?, ?)'
  );
  foreach ($ingredients as $ingredient) {
    $perDrink = (float) ($ingredient['quantity_stock_unit'] ?? 0);
    if ($perDrink < 0) continue;
    $stmt->execute([
      $detailId,
      (int) $ingredient['inventory_item_id'],
      (string) $ingredient['inventory_item_name'],
      round($perDrink, 3),
      round($perDrink * $quantity, 3),
      (string) $ingredient['stock_unit'],
    ]);
  }
}

/** Save add-on name, price and recipe snapshots against the newly inserted line. */
function saveOrderLineAddonSnapshots(PDO $db, int $detailId, array $addons): void
{
  if (!$addons) return;
  $addOnStmt = $db->prepare(
    'INSERT INTO order_detail_addons (order_detail_id, addon_id, addon_name_snapshot, measurement_unit_snapshot, measurement_amount_snapshot, price_at_time, subtotal_at_time, quantity_per_product)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
  );
  $ingredientStmt = $db->prepare(
    'INSERT INTO order_detail_addon_ingredients (order_detail_addon_id, inventory_item_id, inventory_item_name_snapshot, qty_per_addon, recipe_unit)
     VALUES (?, ?, ?, ?, ?)'
  );
  foreach ($addons as $addon) {
    $addOnStmt->execute([$detailId, $addon['id'], $addon['name'], $addon['measurement_unit'], $addon['default_quantity'], $addon['price'], round((float)$addon['price'] * (int)$addon['quantity'], 2), $addon['quantity']]);
    $addonLineId = (int) $db->lastInsertId();
    foreach ($addon['ingredients'] as $ingredient) {
      $ingredientStmt->execute([$addonLineId, $ingredient['inventory_item_id'], $ingredient['inventory_item_name'], $ingredient['qty_per_addon'], $ingredient['recipe_unit'] ?: null]);
    }
  }
}

/** Attach immutable add-on snapshots to receipt/order detail rows. */
function attachOrderLineAddonSnapshots(PDO $db, array $items): array
{
  $detailIds = array_values(array_unique(array_filter(array_map(static fn($item) => (int) ($item['detail_id'] ?? 0), $items))));
  if (!$detailIds) return $items;
  $map = [];
  try {
    $stmt = $db->prepare(
      'SELECT order_detail_id, addon_name_snapshot, measurement_unit_snapshot, measurement_amount_snapshot,
              price_at_time, subtotal_at_time, quantity_per_product
         FROM order_detail_addons
        WHERE order_detail_id IN (' . implode(',', array_fill(0, count($detailIds), '?')) . ')
        ORDER BY id'
    );
    $stmt->execute($detailIds);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $addon) $map[(int) $addon['order_detail_id']][] = $addon;
  } catch (Throwable $e) {
    // Pre-snapshot legacy installations continue to show the customization note.
  }
  foreach ($items as &$item) $item['addons'] = $map[(int) ($item['detail_id'] ?? 0)] ?? [];
  unset($item);
  return $items;
}
