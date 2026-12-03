<?php

/** Inventory recipes, availability checks, reservations, and deductions. */

/** Format stock quantities consistently, omitting trailing zero decimals. */
function inventoryQuantityDisplay(float|int|string $value): string
{
  $quantity = round((float) $value, 3);
  if ($quantity == 0.0) $quantity = 0.0;
  return rtrim(rtrim(number_format($quantity, 3, '.', ','), '0'), '.');
}

function inventoryCategories(PDO $db): array
{
  return $db->query('SELECT id, name, sort_order FROM inventory_categories WHERE archived_at IS NULL ORDER BY sort_order, name')->fetchAll(PDO::FETCH_ASSOC);
}

function inventoryCategoryExists(PDO $db, string $category): bool
{
  $stmt = $db->prepare('SELECT 1 FROM inventory_categories WHERE name=? AND archived_at IS NULL LIMIT 1');
  $stmt->execute([$category]);
  return (bool)$stmt->fetchColumn();
}

/** Convert a recipe or purchase quantity into the inventory item's stock unit. */
function inventoryQuantityInStockUnit(PDO $db, int $itemId, float $quantity, string $fromUnit): float
{
  $stmt = $db->prepare('SELECT unit, purchase_unit, purchase_to_stock_factor FROM inventory_items WHERE id = ?');
  $stmt->execute([$itemId]);
  $item = $stmt->fetch(PDO::FETCH_ASSOC);
  if (!$item) throw new RuntimeException('Inventory item no longer exists.');
  $toUnit = trim((string) $item['unit']);
  $fromUnit = trim($fromUnit);
  if ($fromUnit === '' || strcasecmp($fromUnit, $toUnit) === 0) return round($quantity, 3);
  if (strcasecmp($fromUnit, (string) ($item['purchase_unit'] ?? '')) === 0) {
    $factor = (float) $item['purchase_to_stock_factor'];
    if ($factor <= 0) throw new RuntimeException('This inventory item has an invalid purchase conversion factor.');
    return round($quantity * $factor, 3);
  }
  $unitMap = [
    'g' => ['mass', 1.0],
    'gram' => ['mass', 1.0],
    'grams' => ['mass', 1.0],
    'kg' => ['mass', 1000.0],
    'kilogram' => ['mass', 1000.0],
    'kilograms' => ['mass', 1000.0],
    'ml' => ['volume', 1.0],
    'milliliter' => ['volume', 1.0],
    'milliliters' => ['volume', 1.0],
    'l' => ['volume', 1000.0],
    'liter' => ['volume', 1000.0],
    'liters' => ['volume', 1000.0],
    'litre' => ['volume', 1000.0],
    'litres' => ['volume', 1000.0],
    'pc' => ['count', 1.0],
    'pcs' => ['count', 1.0],
    'piece' => ['count', 1.0],
    'pieces' => ['count', 1.0],
  ];
  $fromKey = strtolower($fromUnit);
  $toKey = strtolower($toUnit);
  if (!isset($unitMap[$fromKey], $unitMap[$toKey]) || $unitMap[$fromKey][0] !== $unitMap[$toKey][0]) {
    throw new RuntimeException("Cannot convert {$fromUnit} to {$toUnit} for this inventory item. Configure its purchase unit and factor, or use a compatible recipe unit.");
  }
  return round($quantity * $unitMap[$fromKey][1] / $unitMap[$toKey][1], 3);
}

function inventoryCompatibleRecipeUnits(array $item): array
{
  $stock = trim((string) ($item['unit'] ?? ''));
  $purchase = trim((string) ($item['purchase_unit'] ?? ''));
  $units = [$stock];
  $normalized = strtolower($stock);
  if (in_array($normalized, ['g', 'gram', 'grams', 'kg', 'kilogram', 'kilograms'], true)) $units = array_merge($units, ['g', 'kg']);
  if (in_array($normalized, ['ml', 'milliliter', 'milliliters', 'l', 'liter', 'liters', 'litre', 'litres'], true)) $units = array_merge($units, ['ml', 'L']);
  if (in_array($normalized, ['pc', 'pcs', 'piece', 'pieces'], true)) $units = array_merge($units, ['pcs']);
  if ($purchase !== '') $units[] = $purchase;
  return array_values(array_unique($units));
}

/** Archive a stock item without removing recipes, reservations, or audit history. */
function archiveInventoryItem(PDO $db, int $itemId): void
{
  $db->prepare('UPDATE inventory_items SET archived_at = NOW() WHERE id = ? AND archived_at IS NULL')->execute([$itemId]);
  $db->prepare(
    'UPDATE products AS p SET archived_at = NOW()
      WHERE p.archived_at IS NULL AND EXISTS (
        SELECT 1 FROM product_ingredients pi WHERE pi.product_id = p.id AND pi.inventory_item_id = ?
      )'
  )->execute([$itemId]);
  $db->prepare(
    "UPDATE addons a JOIN addon_ingredients ai ON ai.addon_id = a.id
        SET a.archived_at = NOW(), a.status = 'inactive'
      WHERE ai.inventory_item_id = ? AND a.status = 'active' AND a.archived_at IS NULL"
  )->execute([$itemId]);
}

function inventorySizeLabels(PDO $db): array
{
  try {
    $labels = $db->query("SELECT label FROM size_options WHERE is_active = 1 AND archived_at IS NULL ORDER BY sort_order, label")
      ->fetchAll(PDO::FETCH_COLUMN);
    if ($labels) return array_values(array_unique(array_map('strval', $labels)));
  } catch (Throwable $e) {
    // Older installations may not have size_options yet.
  }
  return ['16oz', '22oz'];
}

function inventoryReservationSchemaAvailable(PDO $db): bool
{
  static $available = null;
  if ($available === null) {
    try {
      $available = (bool) $db->query("SHOW TABLES LIKE 'inventory_order_reservations'")->fetchColumn()
        && (bool) $db->query("SHOW TABLES LIKE 'inventory_order_restorations'")->fetchColumn();
    } catch (Throwable $e) {
      $available = false;
    }
  }
  return $available;
}

function inventoryBatchSchemaAvailable(PDO $db): bool
{
  static $available = null;
  if ($available === null) {
    try {
      $available = (bool) $db->query("SHOW TABLES LIKE 'inventory_batches'")->fetchColumn();
    } catch (Throwable $e) {
      $available = false;
    }
  }
  return $available;
}

/** Create a receipt or opening batch inside the caller's transaction. */
function inventoryCreateBatch(PDO $db, int $itemId, float $quantity, ?float $unitCost, ?string $expiresAt, string $actorRole, ?int $actorId, ?string $batchCode = null): int
{
  if (!$db->inTransaction()) throw new LogicException('Inventory batches must be created inside a transaction.');
  if (!inventoryBatchSchemaAvailable($db)) throw new RuntimeException('Inventory batch tracking is not installed. Apply the inventory batch migration.');
  if ($quantity <= 0) throw new InvalidArgumentException('Batch quantity must be positive.');
  if ($batchCode === null || $batchCode === '') {
    // Serialize numbering per item so concurrent receipts cannot receive the same label.
    $itemLock = $db->prepare('SELECT id FROM inventory_items WHERE id = ? FOR UPDATE');
    $itemLock->execute([$itemId]);
    if (!$itemLock->fetchColumn()) throw new RuntimeException('Inventory item not found for this batch.');
    $count = $db->prepare('SELECT COUNT(*) FROM inventory_batches WHERE inventory_item_id = ?');
    $count->execute([$itemId]);
    $batchCode = 'Batch ' . ((int) $count->fetchColumn() + 1);
  }
  $batchStatus = $expiresAt && $expiresAt <= date('Y-m-d') ? 'expired' : 'active';
  $stmt = $db->prepare("INSERT INTO inventory_batches (inventory_item_id, batch_code, received_quantity, remaining_quantity, purchase_cost_per_stock_unit, expires_at, status, created_by_role, created_by_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
  $stmt->execute([$itemId, $batchCode, round($quantity, 3), round($quantity, 3), $unitCost, $expiresAt ?: null, $batchStatus, $actorRole, $actorId]);
  return (int) $db->lastInsertId();
}

/** Consume usable batches in FEFO order and write one movement per batch. */
function inventoryConsumeBatches(PDO $db, int $itemId, float $quantity, string $reason, string $actorRole, ?int $actorId, ?int $orderId = null, ?float $currentOnHand = null, ?int $wasteId = null, bool $includeExpired = false, ?int $specificBatchId = null): float
{
  if (!$db->inTransaction()) throw new LogicException('Inventory batch consumption must run inside a transaction.');
  $quantity = round($quantity, 3);
  if ($quantity <= 0) return (float) $currentOnHand;
  $batchSql = "SELECT id, remaining_quantity, purchase_cost_per_stock_unit, expires_at FROM inventory_batches WHERE inventory_item_id = ? AND status IN ('active','expired') AND remaining_quantity > 0";
  $params = [$itemId];
  if ($specificBatchId !== null) {
    $batchSql .= ' AND id = ?';
    $params[] = $specificBatchId;
  } elseif (!$includeExpired) $batchSql .= ' AND (expires_at IS NULL OR expires_at > CURDATE())';
  $batchSql .= $includeExpired ? ' ORDER BY expires_at IS NULL ASC, expires_at ASC, id ASC FOR UPDATE' : ' ORDER BY expires_at IS NULL ASC, expires_at ASC, id ASC FOR UPDATE';
  $stmt = $db->prepare($batchSql);
  $stmt->execute($params);
  $batches = $stmt->fetchAll(PDO::FETCH_ASSOC);
  $total = array_sum(array_map(static fn($b) => (float) $b['remaining_quantity'], $batches));
  if ($total + 0.000001 < $quantity) throw new RuntimeException('There is not enough unexpired batch stock for inventory item #' . $itemId . '. Review expired stock or receive a new batch.');
  if ($currentOnHand === null) {
    $balance = $db->prepare('SELECT quantity_on_hand FROM inventory_items WHERE id = ? FOR UPDATE');
    $balance->execute([$itemId]);
    $currentOnHand = (float) $balance->fetchColumn();
  }
  $remaining = $quantity;
  $batchUpdate = $db->prepare("UPDATE inventory_batches SET remaining_quantity = ?, status = CASE WHEN ? <= 0 THEN 'depleted' WHEN expires_at IS NOT NULL AND expires_at <= CURDATE() THEN 'expired' ELSE 'active' END WHERE id = ?");
  $stockUpdate = $db->prepare('UPDATE inventory_items SET quantity_on_hand = quantity_on_hand - ? WHERE id = ? AND quantity_on_hand + 0.000001 >= ?');
  $log = $db->prepare('INSERT INTO inventory_log (inventory_item_id, change_amount, unit_cost_snapshot, reason, order_id, actor_role, actor_id, previous_stock, new_stock, batch_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
  $deduction = $orderId === null ? null : $db->prepare('INSERT INTO inventory_order_batch_deductions (order_id, inventory_item_id, batch_id, quantity) VALUES (?, ?, ?, ?)');
  $wasteAllocation = $wasteId === null ? null : $db->prepare('INSERT INTO inventory_waste_batch_allocations (waste_id, batch_id, quantity) VALUES (?, ?, ?)');
  foreach ($batches as $batch) {
    if ($remaining <= 0.000001) break;
    $take = min($remaining, (float) $batch['remaining_quantity']);
    $nextBatch = round((float) $batch['remaining_quantity'] - $take, 3);
    $batchUpdate->execute([$nextBatch, $nextBatch, (int) $batch['id']]);
    $stockUpdate->execute([$take, $itemId, $take]);
    if ($stockUpdate->rowCount() !== 1) throw new RuntimeException('Inventory changed while recording a batch deduction. Please retry.');
    $before = (float) $currentOnHand;
    $currentOnHand = round($before - $take, 3);
    $log->execute([$itemId, -$take, $batch['purchase_cost_per_stock_unit'], $reason, $orderId, $actorRole, $actorId, $before, $currentOnHand, (int) $batch['id']]);
    if ($deduction) $deduction->execute([$orderId, $itemId, (int) $batch['id'], $take]);
    if ($wasteAllocation) $wasteAllocation->execute([$wasteId, (int) $batch['id'], $take]);
    $remaining = round($remaining - $take, 3);
  }
  return (float) $currentOnHand;
}

/** Automatically record and deduct all expired stock batches, once per batch. */
function inventoryProcessExpiredBatches(PDO $db, int $limit = 200): int
{
  if ($db->inTransaction()) return 0;
  if (!inventoryBatchSchemaAvailable($db)) return 0;

  foreach (['inventory_waste_records', 'inventory_waste_batch_allocations'] as $table) {
    // MySQL/MariaDB do not accept native prepared placeholders in SHOW TABLES.
    // These names are fixed constants, so querying them directly is safe.
    if (!$db->query("SHOW TABLES LIKE '{$table}'")->fetchColumn()) {
      throw new RuntimeException('Automatic expiration disposal requires the inventory waste tracking migration.');
    }
  }

  $limit = max(1, min(1000, $limit));
  $candidates = $db->query(
    "SELECT b.id, b.inventory_item_id
       FROM inventory_batches b
       JOIN inventory_items i ON i.id = b.inventory_item_id
      WHERE b.remaining_quantity > 0
        AND b.expires_at IS NOT NULL AND b.expires_at <= CURDATE()
        AND b.status IN ('active','expired') AND i.archived_at IS NULL
      ORDER BY b.inventory_item_id, b.id
      LIMIT {$limit}"
  )->fetchAll(PDO::FETCH_ASSOC);

  $processed = 0;
  $failures = 0;
  foreach ($candidates as $candidate) {
    $itemId = (int) $candidate['inventory_item_id'];
    $batchId = (int) $candidate['id'];
    try {
      $db->beginTransaction();
      $itemStmt = $db->prepare('SELECT id, unit, quantity_on_hand, cost_per_unit FROM inventory_items WHERE id = ? AND archived_at IS NULL FOR UPDATE');
      $itemStmt->execute([$itemId]);
      $item = $itemStmt->fetch(PDO::FETCH_ASSOC);
      $batchStmt = $db->prepare("SELECT id, batch_code, remaining_quantity, purchase_cost_per_stock_unit, expires_at FROM inventory_batches WHERE id = ? AND inventory_item_id = ? AND remaining_quantity > 0 AND expires_at IS NOT NULL AND expires_at <= CURDATE() AND status IN ('active','expired') FOR UPDATE");
      $batchStmt->execute([$batchId, $itemId]);
      $batch = $batchStmt->fetch(PDO::FETCH_ASSOC);
      if (!$item || !$batch) {
        $db->commit();
        continue;
      }

      $quantity = round((float) $batch['remaining_quantity'], 3);
      if ($quantity <= 0) {
        $db->commit();
        continue;
      }
      if ((float) $item['quantity_on_hand'] + 0.000001 < $quantity) {
        throw new RuntimeException('Batch stock exceeds the item on-hand balance for inventory item #' . $itemId . '.');
      }
      $unitCost = (float) ($batch['purchase_cost_per_stock_unit'] ?? $item['cost_per_unit']);
      $bytes = random_bytes(16);
      $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
      $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
      $hex = bin2hex($bytes);
      $requestKey = substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
      $description = 'Expired automatically on ' . $batch['expires_at'] . '.';
      $db->prepare(
        "INSERT INTO inventory_waste_records (request_key, inventory_item_id, selected_batch_id, quantity, unit_snapshot, waste_reason, description, unit_cost_snapshot, estimated_loss, recorded_by_role, recorded_by_id) VALUES (?, ?, ?, ?, ?, 'expired', ?, ?, ?, 'system', NULL)"
      )->execute([$requestKey, $itemId, $batchId, $quantity, $item['unit'], $description, $unitCost, round($quantity * $unitCost, 2)]);
      $wasteId = (int) $db->lastInsertId();
      inventoryConsumeBatches($db, $itemId, $quantity, 'waste', 'system', null, null, (float) $item['quantity_on_hand'], $wasteId, true, $batchId);
      $db->commit();
      $processed++;
    } catch (Throwable $e) {
      if ($db->inTransaction()) $db->rollBack();
      $failures++;
      error_log('Automatic expired inventory disposal failed for batch #' . $batchId . ': ' . $e->getMessage());
    }
  }
  if ($failures > 0) throw new RuntimeException($failures . ' expired inventory batch(es) could not be disposed. Check the PHP error log.');
  return $processed;
}

function inventoryAddonSchemaAvailable(PDO $db): bool
{
  static $available = null;
  if ($available === null) {
    try {
      $available = (bool) $db->query("SHOW TABLES LIKE 'addon_ingredients'")->fetchColumn();
    } catch (Throwable $e) {
      $available = false;
    }
  }
  return $available;
}

function inventoryOrderAddonSnapshotSchemaAvailable(PDO $db): bool
{
  static $available = null;
  if ($available === null) {
    try {
      $available = (bool) $db->query("SHOW TABLES LIKE 'order_detail_addons'")->fetchColumn()
        && (bool) $db->query("SHOW TABLES LIKE 'order_detail_addon_ingredients'")->fetchColumn();
    } catch (Throwable $e) {
      $available = false;
    }
  }
  return $available;
}

/** Availability for optional add-ons; unlinked add-ons remain untracked. */
function inventoryAddonAvailabilityMap(PDO $db, array $addonIds): array
{
  $addonIds = array_values(array_unique(array_filter(array_map('intval', $addonIds))));
  if (!$addonIds || !inventoryAddonSchemaAvailable($db)) return array_fill_keys($addonIds, true);
  $stmt = $db->prepare(
    'SELECT ai.addon_id, ai.inventory_item_id, ai.qty_per_unit, ai.recipe_unit, i.unit
       FROM addon_ingredients ai JOIN inventory_items i ON i.id = ai.inventory_item_id
      WHERE ai.addon_id IN (' . implode(',', array_fill(0, count($addonIds), '?')) . ')'
  );
  $stmt->execute($addonIds);
  $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
  $availability = array_fill_keys($addonIds, false);
  if (!$rows) return $availability;
  $stock = inventoryStockSnapshot($db, array_column($rows, 'inventory_item_id'));
  $hasRecipe = [];
  foreach ($rows as $row) {
    $addonId = (int) $row['addon_id'];
    $itemId = (int) $row['inventory_item_id'];
    if (!isset($availability[$addonId])) continue;
    if (!isset($hasRecipe[$addonId])) $availability[$addonId] = true;
    $hasRecipe[$addonId] = true;
    $required = inventoryQuantityInStockUnit($db, $itemId, (float) $row['qty_per_unit'], (string) ($row['recipe_unit'] ?: $row['unit']));
    if (!isset($stock[$itemId]) || $stock[$itemId]['available'] + 0.000001 < $required) {
      $availability[$addonId] = false;
    }
  }
  return $availability;
}

/** Sweetness options are intentionally fixed to familiar percentages while
 * their labels, availability, ingredients, and quantities are product data. */
function inventorySweetnessDefinitions(): array
{
  return [
    0 => ['label' => 'No Sugar', 'sort_order' => 1],
    25 => ['label' => '25% Sweet', 'sort_order' => 2],
    50 => ['label' => '50% Sweet', 'sort_order' => 3],
    75 => ['label' => 'Less Sweet', 'sort_order' => 4],
    100 => ['label' => 'Regular', 'sort_order' => 5],
    120 => ['label' => 'Extra Sweet', 'sort_order' => 6],
  ];
}

function inventorySweetnessPercentFromSelection(mixed $selection): ?int
{
  if (is_numeric($selection) && (string) (int) $selection === (string) $selection) {
    $percent = (int) $selection;
    return array_key_exists($percent, inventorySweetnessDefinitions()) ? $percent : null;
  }
  $legacy = [
    'No Sugar' => 0,
    '50% Sugar' => 50,
    'Less Sugar' => 75,
    'Full Sugar' => 100,
  ];
  return $legacy[(string) $selection] ?? null;
}

/** Resolve size-specific sweetness settings, falling back to the default. */
function inventorySweetnessConfig(PDO $db, int $productId, string $sizeLabel, ?int $percent = null): array
{
  $sizeLabel = trim($sizeLabel);
  $sizeStmt = $db->prepare('SELECT COUNT(*) FROM product_sweetness_levels WHERE product_id = ? AND size_label = ?');
  $sizeStmt->execute([$productId, $sizeLabel]);
  $effectiveSize = $sizeLabel !== '' && (int) $sizeStmt->fetchColumn() > 0 ? $sizeLabel : '';
  $where = 'product_id = ? AND size_label = ?';
  $params = [$productId, $effectiveSize];
  if ($percent !== null) {
    $where .= ' AND sweetness_percent = ?';
    $params[] = $percent;
  }
  $stmt = $db->prepare("SELECT id, product_id, size_label, sweetness_percent, label, is_enabled FROM product_sweetness_levels WHERE {$where} ORDER BY sort_order, sweetness_percent");
  $stmt->execute($params);
  $levels = $stmt->fetchAll(PDO::FETCH_ASSOC);
  if (!$levels) return ['size_label' => $effectiveSize, 'levels' => [], 'selected' => null, 'ingredients' => [], 'ingredient_ids' => []];

  $selected = $percent === null ? null : null;
  foreach ($levels as $level) if ($percent !== null && (int) $level['sweetness_percent'] === $percent) $selected = $level;
  $levelIds = array_map(static fn($level) => (int) $level['id'], $levels);
  $marks = implode(',', array_fill(0, count($levelIds), '?'));
  $ingredientStmt = $db->prepare(
    "SELECT DISTINCT r.inventory_item_id FROM product_sweetness_recipes r WHERE r.sweetness_level_id IN ({$marks})"
  );
  $ingredientStmt->execute($levelIds);
  $ingredientIds = array_map('intval', $ingredientStmt->fetchAll(PDO::FETCH_COLUMN));
  $ingredients = [];
  if ($selected) {
    $recipeStmt = $db->prepare(
      'SELECT r.inventory_item_id, r.recipe_unit, r.quantity_per_drink, r.dispense_label, r.quantity_per_dispense, i.name AS item_name, i.unit AS stock_unit
         FROM product_sweetness_recipes r JOIN inventory_items i ON i.id = r.inventory_item_id
        WHERE r.sweetness_level_id = ? ORDER BY i.name'
    );
    $recipeStmt->execute([(int) $selected['id']]);
    foreach ($recipeStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
      $itemId = (int) $row['inventory_item_id'];
      $unit = (string) ($row['recipe_unit'] ?: $row['stock_unit']);
      $ingredients[] = [
        'inventory_item_id' => $itemId,
        'inventory_item_name' => (string) $row['item_name'],
        'quantity_per_drink' => (float) $row['quantity_per_drink'],
        'recipe_unit' => $unit,
        'dispense_label' => trim((string) ($row['dispense_label'] ?? '')),
        'quantity_per_dispense' => $row['quantity_per_dispense'] === null ? null : (float) $row['quantity_per_dispense'],
        'stock_unit' => (string) $row['stock_unit'],
        'quantity_stock_unit' => inventoryQuantityInStockUnit($db, $itemId, (float) $row['quantity_per_drink'], $unit),
      ];
    }
  }
  return ['size_label' => $effectiveSize, 'levels' => $levels, 'selected' => $selected, 'ingredients' => $ingredients, 'ingredient_ids' => $ingredientIds];
}

function inventorySweetnessOptions(PDO $db, int $productId, string $sizeLabel = ''): array
{
  $config = inventorySweetnessConfig($db, $productId, $sizeLabel);
  $recipeStmt = $db->prepare(
    'SELECT l.sweetness_percent, r.quantity_per_drink, r.recipe_unit, r.dispense_label, r.quantity_per_dispense, i.name AS item_name, i.unit AS stock_unit
       FROM product_sweetness_levels l
       JOIN product_sweetness_recipes r ON r.sweetness_level_id = l.id
       JOIN inventory_items i ON i.id = r.inventory_item_id
      WHERE l.product_id = ? AND l.size_label = ?
      ORDER BY l.sort_order, l.sweetness_percent, i.name'
  );
  $recipeStmt->execute([$productId, $config['size_label']]);
  $detailsByPercent = [];
  foreach ($recipeStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $quantity = (float) $row['quantity_per_drink'];
    if ($quantity <= 0) continue;
    $measure = trim((string) ($row['dispense_label'] ?? ''));
    $perMeasure = $row['quantity_per_dispense'] === null ? null : (float) $row['quantity_per_dispense'];
    if ($measure !== '' && $perMeasure !== null && $perMeasure > 0) {
      $amount = round($quantity / $perMeasure, 3);
      $amountText = rtrim(rtrim(number_format($amount, 3, '.', ''), '0'), '.');
      $plural = abs($amount - 1.0) < 0.0005 ? '' : (preg_match('/s\z/i', $measure) ? '' : 's');
      $detailsByPercent[(int) $row['sweetness_percent']][] = $amountText . ' ' . $measure . $plural . ' ' . $row['item_name'];
    } else {
      $amountText = rtrim(rtrim(number_format($quantity, 3, '.', ''), '0'), '.');
      $unit = trim((string) ($row['recipe_unit'] ?: $row['stock_unit']));
      $detailsByPercent[(int) $row['sweetness_percent']][] = trim($amountText . ' ' . $unit . ' ' . $row['item_name']);
    }
  }
  $options = [];
  foreach (array_filter($config['levels'], static fn($level) => (bool) $level['is_enabled']) as $level) {
    $percent = (int) $level['sweetness_percent'];
    $options[] = [
      'percent' => $percent,
      'label' => (string) $level['label'],
      'details' => $detailsByPercent[$percent] ?? [],
    ];
  }
  return $options;
}

/** Return the default recipe with size-specific and sweetness-specific amounts overriding it. */
function inventoryRecipeForProduct(PDO $db, int $productId, string $sizeLabel = '', int|string|null $sugarLevel = null): array
{
  $stmt = $db->prepare(
    "SELECT pi.inventory_item_id, pi.qty_per_unit, pi.size_label, pi.recipe_unit, i.unit
       FROM product_ingredients pi JOIN inventory_items i ON i.id = pi.inventory_item_id
      WHERE product_id = ? AND (size_label = ? OR size_label = '')
      ORDER BY CASE WHEN size_label = '' THEN 0 ELSE 1 END"
  );
  $stmt->execute([$productId, $sizeLabel]);
  $recipe = [];
  foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $id = (int) $row['inventory_item_id'];
    $recipe[$id] = inventoryQuantityInStockUnit($db, $id, (float) $row['qty_per_unit'], (string) ($row['recipe_unit'] ?: $row['unit']));
  }
  if ($sugarLevel !== null) {
    $percent = inventorySweetnessPercentFromSelection($sugarLevel);
    if ($percent !== null) {
      $sweetness = inventorySweetnessConfig($db, $productId, $sizeLabel, $percent);
      if ($sweetness['selected'] && !(bool) $sweetness['selected']['is_enabled']) throw new RuntimeException('That sweetness option is not available for this product.');
      foreach ($sweetness['ingredient_ids'] as $sweetenerId) unset($recipe[$sweetenerId]);
      foreach ($sweetness['ingredients'] as $ingredient) {
        $itemId = (int) $ingredient['inventory_item_id'];
        $quantity = (float) $ingredient['quantity_stock_unit'];
        if ($quantity > 0) $recipe[$itemId] = ($recipe[$itemId] ?? 0.0) + $quantity;
      }
    }
  }
  return array_filter($recipe, static fn($amount) => (float) $amount > 0);
}

/** Estimate how many units of a selected product configuration remain makeable. */
function inventoryProductStockEstimate(PDO $db, int $productId, string $sizeLabel = '', array $addonIds = [], array $addonQuantities = [], ?string $sugarLevel = null): array
{
  $productStmt = $db->prepare('SELECT p.has_sizes, p.has_sugar FROM products p JOIN categories c ON c.id = p.category_id WHERE p.id = ? AND p.is_available = 1 AND p.archived_at IS NULL AND c.archived_at IS NULL LIMIT 1');
  $productStmt->execute([$productId]);
  $product = $productStmt->fetch(PDO::FETCH_ASSOC);
  if (!$product) throw new RuntimeException('This product is no longer available.');

  $sizeLabel = trim($sizeLabel);
  if (!(bool) $product['has_sizes']) $sizeLabel = '';
  elseif ($sizeLabel !== '' && !in_array($sizeLabel, inventorySizeLabels($db), true)) {
    throw new RuntimeException('The selected size is no longer available.');
  }

  if ((bool) $product['has_sugar']) {
    $options = inventorySweetnessOptions($db, $productId, $sizeLabel);
    if ($options) {
      $availablePercents = array_column($options, 'percent');
      $requestedPercent = $sugarLevel === null || $sugarLevel === '' ? (in_array(100, $availablePercents, true) ? 100 : (int) $availablePercents[0]) : inventorySweetnessPercentFromSelection($sugarLevel);
      if ($requestedPercent === null || !in_array($requestedPercent, $availablePercents, true)) throw new RuntimeException('Choose an enabled sweetness option for this product.');
      $sugarLevel = (string) $requestedPercent;
    } elseif ($sugarLevel !== null && $sugarLevel !== '') {
      throw new RuntimeException('Sweetness choices are not configured for this product.');
    } else $sugarLevel = null;
  } else {
    $sugarLevel = null;
  }

  $usage = inventoryRecipeForProduct($db, $productId, $sizeLabel, $sugarLevel);
  $trackedStmt = $db->prepare('SELECT 1 FROM product_ingredients WHERE product_id = ? UNION SELECT 1 FROM product_sugar_recipes WHERE product_id = ? UNION SELECT 1 FROM product_sweetness_levels WHERE product_id = ? LIMIT 1');
  $trackedStmt->execute([$productId, $productId, $productId]);
  $tracked = (bool) $trackedStmt->fetchColumn();

  $addonIds = array_values(array_unique(array_filter(
    array_map('intval', array_filter($addonIds, 'is_scalar')),
    static fn($id) => $id > 0
  )));
  if ($addonIds) {
    if (!inventoryAddonSchemaAvailable($db)) {
      throw new RuntimeException('Add-on inventory tracking is not set up yet.');
    }
    $allowedStmt = $db->prepare(
      "SELECT a.id, a.default_quantity
         FROM addons a
        WHERE a.status = 'active' AND a.archived_at IS NULL
          AND a.id IN (" . implode(',', array_fill(0, count($addonIds), '?')) . ')'
    );
    $allowedStmt->execute($addonIds);
    $allowedRows = $allowedStmt->fetchAll(PDO::FETCH_ASSOC);
    $allowed = [];
    foreach ($allowedRows as $allowedRow) $allowed[(int) $allowedRow['id']] = (float) $allowedRow['default_quantity'];
    if (count($allowed) !== count($addonIds)) throw new RuntimeException('An add-on is no longer available for this product.');
    foreach ($addonIds as $addonId) {
      $selectedQty = $addonQuantities[(string) $addonId] ?? $addonQuantities[$addonId] ?? 1;
      if (!is_numeric($selectedQty) || (int) $selectedQty < 1 || (int) $selectedQty > 20) throw new RuntimeException('Invalid add-on quantity.');
      $addonRecipe = $db->prepare('SELECT ai.inventory_item_id, ai.qty_per_unit, ai.recipe_unit, i.unit FROM addon_ingredients ai JOIN inventory_items i ON i.id = ai.inventory_item_id WHERE ai.addon_id = ?');
      $addonRecipe->execute([$addonId]);
      $rows = $addonRecipe->fetchAll(PDO::FETCH_ASSOC);
      if (!$rows) throw new RuntimeException('Inventory use has not been configured for a selected add-on.');
      foreach ($rows as $row) {
        $itemId = (int) $row['inventory_item_id'];
        $perAddon = inventoryQuantityInStockUnit($db, $itemId, (float) $row['qty_per_unit'], (string) ($row['recipe_unit'] ?: $row['unit']));
        $usage[$itemId] = ($usage[$itemId] ?? 0.0) + ($perAddon * (float) $allowed[$addonId] * (int) $selectedQty);
      }
      $tracked = true;
    }
  }

  if (!$usage) {
    if ($tracked) throw new RuntimeException('This product size does not have a complete inventory recipe.');
    return ['tracked' => false, 'max_quantity' => null, 'low_stock' => false];
  }

  $stock = inventoryStockSnapshot($db, array_keys($usage));
  $maxQuantity = 999;
  $lowStock = false;
  foreach ($usage as $itemId => $perUnit) {
    if ($perUnit <= 0 || !isset($stock[$itemId])) {
      $maxQuantity = 0;
      $lowStock = true;
      continue;
    }
    $available = max(0, (float) $stock[$itemId]['available']);
    $maxQuantity = min($maxQuantity, (int) floor(($available + 0.000001) / $perUnit));
    if ($available <= (float) ($stock[$itemId]['reorder_level'] ?? 0)) $lowStock = true;
  }

  return ['tracked' => true, 'max_quantity' => max(0, $maxQuantity), 'low_stock' => $lowStock];
}

/** Aggregate recipe use for order-detail rows, honoring size labels in notes. */
function inventoryRequirementsForDetails(PDO $db, array $details): array
{
  $sizeLabels = inventorySizeLabels($db);
  $recipeCache = [];
  $trackedProductCache = [];
  $addonCache = [];
  $addonRecipeCache = [];
  $usage = [];
  foreach ($details as $detail) {
    $productId = (int) ($detail['product_id'] ?? 0);
    $quantity = max(0, (int) ($detail['quantity'] ?? $detail['qty'] ?? 0));
    if ($productId < 1 || $quantity < 1) continue;
    $note = trim((string) ($detail['customization_note'] ?? $detail['note'] ?? ''));
    $leadingPart = trim((preg_split('/\s(?:·|-|–)\s/u', $note, 2)[0] ?? ''));
    $sizeLabel = in_array($leadingPart, $sizeLabels, true) ? $leadingPart : '';
    $sweetnessPercent = isset($detail['sweetness_percent']) ? (int) $detail['sweetness_percent'] : inventorySweetnessPercentFromSelection((string) ($detail['sugar_level'] ?? ''));
    if ($sweetnessPercent === null) {
      foreach (preg_split('/\s(?:·|-|–)\s/u', $note) as $notePart) {
        $legacyPercent = inventorySweetnessPercentFromSelection(trim($notePart));
        if ($legacyPercent !== null) {
          $sweetnessPercent = $legacyPercent;
          break;
        }
      }
    }
    $hasSweetenerSnapshot = false;
    $detailId = (int) ($detail['id'] ?? 0);
    $sweetenerSnapshots = [];
    if ($detailId > 0) {
      $snapshotStmt = $db->prepare('SELECT inventory_item_id, quantity_used_stock_unit FROM order_detail_sweetener_snapshots WHERE order_detail_id = ?');
      $snapshotStmt->execute([$detailId]);
      $sweetenerSnapshots = $snapshotStmt->fetchAll(PDO::FETCH_ASSOC);
      $hasSweetenerSnapshot = (bool) $sweetenerSnapshots;
    }
    $cacheKey = $productId . '|' . $sizeLabel . '|' . ($hasSweetenerSnapshot ? 'snapshot' : (string) ($sweetnessPercent ?? ''));
    if (!array_key_exists($cacheKey, $recipeCache)) {
      $recipeCache[$cacheKey] = inventoryRecipeForProduct($db, $productId, $sizeLabel, $hasSweetenerSnapshot ? null : $sweetnessPercent);
      if ($hasSweetenerSnapshot) {
        $configured = inventorySweetnessConfig($db, $productId, $sizeLabel);
        foreach ($configured['ingredient_ids'] as $sweetenerId) unset($recipeCache[$cacheKey][$sweetenerId]);
        foreach ($sweetenerSnapshots as $snapshot) unset($recipeCache[$cacheKey][(int) $snapshot['inventory_item_id']]);
      }
    }
    if (!$recipeCache[$cacheKey] && !$hasSweetenerSnapshot) {
      if (!array_key_exists($productId, $trackedProductCache)) {
        $tracked = $db->prepare('SELECT 1 FROM product_ingredients WHERE product_id = ? UNION SELECT 1 FROM product_sugar_recipes WHERE product_id = ? UNION SELECT 1 FROM product_sweetness_levels WHERE product_id = ? LIMIT 1');
        try {
          $tracked->execute([$productId, $productId, $productId]);
        } catch (PDOException $e) {
          if (!str_starts_with((string) $e->getCode(), '42')) throw $e;
          $tracked = $db->prepare('SELECT 1 FROM product_ingredients WHERE product_id = ? LIMIT 1');
          $tracked->execute([$productId]);
        }
        $trackedProductCache[$productId] = (bool) $tracked->fetchColumn();
      }
      if ($trackedProductCache[$productId]) {
        throw new RuntimeException('The selected size does not have a complete inventory recipe. Please choose another size or contact the cashier.');
      }
    }
    foreach ($recipeCache[$cacheKey] as $itemId => $amountPerUnit) {
      $usage[$itemId] = ($usage[$itemId] ?? 0.0) + ((float) $amountPerUnit * $quantity);
    }

    if ($hasSweetenerSnapshot) {
      foreach ($sweetenerSnapshots as $snapshot) {
        $itemId = (int) $snapshot['inventory_item_id'];
        $usage[$itemId] = ($usage[$itemId] ?? 0.0) + (float) $snapshot['quantity_used_stock_unit'];
      }
    }

    $hasAddonSnapshot = false;
    $detailId = (int) ($detail['id'] ?? 0);
    if ($detailId > 0 && inventoryOrderAddonSnapshotSchemaAvailable($db)) {
      $snapshotStmt = $db->prepare(
        'SELECT i.inventory_item_id, i.qty_per_addon, i.recipe_unit, inv.unit, a.quantity_per_product
           FROM order_detail_addons a
           JOIN order_detail_addon_ingredients i ON i.order_detail_addon_id = a.id
           JOIN inventory_items inv ON inv.id = i.inventory_item_id
          WHERE a.order_detail_id = ?'
      );
      $snapshotStmt->execute([$detailId]);
      $snapshots = $snapshotStmt->fetchAll(PDO::FETCH_ASSOC);
      if ($snapshots) {
        $hasAddonSnapshot = true;
        foreach ($snapshots as $snapshot) {
          $itemId = (int) $snapshot['inventory_item_id'];
          $perAddon = inventoryQuantityInStockUnit($db, $itemId, (float) $snapshot['qty_per_addon'], (string) ($snapshot['recipe_unit'] ?: $snapshot['unit']));
          $usage[$itemId] = ($usage[$itemId] ?? 0.0) + ($perAddon * (float) $snapshot['quantity_per_product'] * $quantity);
        }
      }
    }

    if (!$hasAddonSnapshot && $note !== '') {
      $addonSegment = '';
      foreach (preg_split('/\s(?:·|-|–)\s/u', $note) as $part) {
        if (preg_match('/^\s*\+/u', $part)) {
          $addonSegment = trim($part);
          break;
        }
      }
      if ($addonSegment !== '') {
        if (!inventoryAddonSchemaAvailable($db)) {
          throw new RuntimeException('Add-on inventory tracking is not set up yet. Apply the add-on inventory migration, then try again.');
        }
        if (!array_key_exists($productId, $addonCache)) {
          $choices = $db->prepare(
            "SELECT a.id, a.name FROM addons a JOIN product_addons pa ON pa.addon_id = a.id
              WHERE pa.product_id = ? AND a.status = 'active' AND a.archived_at IS NULL"
          );
          $choices->execute([$productId]);
          $addonCache[$productId] = [];
          foreach ($choices->fetchAll(PDO::FETCH_ASSOC) as $choice) {
            $addonCache[$productId][(string) $choice['name']] = (int) $choice['id'];
          }
        }
        preg_match_all('/(?:^|,\s*)\+([^,]+)/u', $addonSegment, $matches);
        foreach ($matches[1] ?? [] as $rawName) {
          $addonName = trim($rawName);
          if ($addonName === '' || !isset($addonCache[$productId][$addonName])) continue;
          $addonId = $addonCache[$productId][$addonName];
          if (!array_key_exists($addonId, $addonRecipeCache)) {
            $addonStmt = $db->prepare('SELECT ai.inventory_item_id, ai.qty_per_unit, ai.recipe_unit, i.unit FROM addon_ingredients ai JOIN inventory_items i ON i.id = ai.inventory_item_id WHERE ai.addon_id = ?');
            $addonStmt->execute([$addonId]);
            $addonRecipeCache[$addonId] = $addonStmt->fetchAll(PDO::FETCH_ASSOC);
            if (!$addonRecipeCache[$addonId]) {
              throw new RuntimeException('Inventory use has not been set up for the ' . $addonName . ' add-on. Please contact the administrator.');
            }
          }
          foreach ($addonRecipeCache[$addonId] as $addonIngredient) {
            $itemId = (int) $addonIngredient['inventory_item_id'];
            $perAddon = inventoryQuantityInStockUnit($db, $itemId, (float) $addonIngredient['qty_per_unit'], (string) ($addonIngredient['recipe_unit'] ?: $addonIngredient['unit']));
            $usage[$itemId] = ($usage[$itemId] ?? 0.0) + ($perAddon * $quantity);
          }
        }
      }
    }
  }
  foreach ($usage as $itemId => $amount) $usage[$itemId] = round($amount, 3);
  return array_filter($usage, static fn($amount) => $amount > 0);
}

/** Stock available for new orders is on hand minus active pre-order holds. */
function inventoryStockSnapshot(PDO $db, ?array $itemIds = null, bool $forUpdate = false): array
{
  if (!$db->inTransaction()) {
    try {
      inventoryProcessExpiredBatches($db);
    } catch (Throwable $e) {
      error_log('Could not process expired inventory before stock snapshot: ' . $e->getMessage());
    }
  }
  $params = [];
  $where = '';
  if ($itemIds !== null) {
    $itemIds = array_values(array_unique(array_map('intval', $itemIds)));
    if (!$itemIds) return [];
    $where = ' WHERE id IN (' . implode(',', array_fill(0, count($itemIds), '?')) . ')';
    $params = $itemIds;
  }
  $sql = 'SELECT id, name, unit, quantity_on_hand, reorder_level, cost_per_unit FROM inventory_items' . $where . ' ORDER BY id';
  if ($forUpdate) $sql .= ' FOR UPDATE';
  $stmt = $db->prepare($sql);
  $stmt->execute($params);
  $items = [];
  foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $id = (int) $row['id'];
    $items[$id] = [
      'id' => $id,
      'name' => $row['name'],
      'unit' => $row['unit'],
      'on_hand' => (float) $row['quantity_on_hand'],
      'reserved' => 0.0,
      'reorder_level' => (float) $row['reorder_level'],
      'cost_per_unit' => (float) $row['cost_per_unit'],
      'usable' => (float) $row['quantity_on_hand'],
    ];
  }
  if ($items && inventoryBatchSchemaAvailable($db)) {
    $ids = array_keys($items);
    $batchStmt = $db->prepare(
      "SELECT inventory_item_id, COALESCE(SUM(remaining_quantity), 0) AS usable_quantity
         FROM inventory_batches
        WHERE inventory_item_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
          AND status = 'active' AND remaining_quantity > 0
          AND (expires_at IS NULL OR expires_at > CURDATE())
        GROUP BY inventory_item_id"
    );
    $batchStmt->execute($ids);
    $batchUsable = [];
    foreach ($batchStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
      $id = (int) $row['inventory_item_id'];
      $batchUsable[$id] = (float) $row['usable_quantity'];
    }
    foreach ($items as $id => $item) $items[$id]['usable'] = $batchUsable[$id] ?? 0.0;
  }
  if ($items && inventoryReservationSchemaAvailable($db)) {
    $ids = array_keys($items);
    $reserved = $db->prepare(
      "SELECT r.inventory_item_id, r.reserved_quantity
         FROM inventory_order_reservations r JOIN orders o ON o.id = r.order_id
        WHERE r.inventory_item_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
          AND o.status IN ('pending','preparing','ready')
          AND NOT EXISTS (SELECT 1 FROM inventory_order_deductions d WHERE d.order_id = r.order_id)"
        . ($forUpdate ? ' FOR UPDATE' : '')
    );
    $reserved->execute($ids);
    foreach ($reserved->fetchAll(PDO::FETCH_ASSOC) as $row) {
      $id = (int) $row['inventory_item_id'];
      if (isset($items[$id])) $items[$id]['reserved'] += (float) $row['reserved_quantity'];
    }
  }
  foreach ($items as &$item) $item['available'] = $item['usable'] - $item['reserved'];
  unset($item);
  return $items;
}

/** A product is available if untracked or at least one active size can be made. */
function inventoryProductAvailabilityMap(PDO $db, array $productIds): array
{
  $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));
  if (!$productIds) return [];
  $productStmt = $db->prepare(
    'SELECT id, has_sizes, has_sugar FROM products WHERE id IN (' . implode(',', array_fill(0, count($productIds), '?')) . ')'
  );
  $productStmt->execute($productIds);
  $products = [];
  foreach ($productStmt->fetchAll(PDO::FETCH_ASSOC) as $product) $products[(int) $product['id']] = $product;
  $stmt = $db->prepare(
    'SELECT pi.product_id, pi.inventory_item_id, pi.qty_per_unit, pi.size_label, pi.recipe_unit, i.unit
       FROM product_ingredients pi JOIN inventory_items i ON i.id = pi.inventory_item_id
      WHERE pi.product_id IN (' . implode(',', array_fill(0, count($productIds), '?')) . ')'
  );
  $stmt->execute($productIds);
  $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
  $sugarRows = [];
  try {
    $sugarStmt = $db->prepare(
      'SELECT sr.product_id, sr.inventory_item_id, sr.size_label, sr.full_sugar_qty, sr.recipe_unit, i.unit
         FROM product_sugar_recipes sr JOIN inventory_items i ON i.id = sr.inventory_item_id
        WHERE sr.product_id IN (' . implode(',', array_fill(0, count($productIds), '?')) . ')'
    );
    $sugarStmt->execute($productIds);
    $sugarRows = $sugarStmt->fetchAll(PDO::FETCH_ASSOC);
  } catch (PDOException $e) {
    if (!str_starts_with((string) $e->getCode(), '42')) throw $e; // older database before migration
  }
  $availability = array_fill_keys($productIds, true);
  if (!$rows && !$sugarRows) return $availability;

  $itemIds = array_merge(array_column($rows, 'inventory_item_id'), array_column($sugarRows, 'inventory_item_id'));
  $stock = inventoryStockSnapshot($db, $itemIds);
  $byProduct = [];
  foreach ($rows as $row) {
    $pid = (int) $row['product_id'];
    $size = (string) $row['size_label'];
    $itemId = (int) $row['inventory_item_id'];
    $byProduct[$pid][$size][$itemId] = inventoryQuantityInStockUnit($db, $itemId, (float) $row['qty_per_unit'], (string) ($row['recipe_unit'] ?: $row['unit']));
  }
  $sugarByProduct = [];
  foreach ($sugarRows as $row) {
    $pid = (int) $row['product_id'];
    $itemId = (int) $row['inventory_item_id'];
    $sugarByProduct[$pid][(string) $row['size_label']][$itemId] = inventoryQuantityInStockUnit($db, $itemId, (float) $row['full_sugar_qty'], (string) ($row['recipe_unit'] ?: $row['unit']));
  }
  foreach ($productIds as $pid) {
    if (empty($products[$pid])) continue;
    if (empty($byProduct[$pid]) && empty($sugarByProduct[$pid])) continue;
    $sizes = !empty($products[$pid]['has_sizes']) ? inventorySizeLabels($db) : [''];
    $canMake = false;
    foreach ($sizes as $size) {
      $recipe = $byProduct[$pid][''] ?? [];
      foreach (($byProduct[$pid][$size] ?? []) as $itemId => $amount) $recipe[$itemId] = $amount;
      foreach (($sugarByProduct[$pid][''] ?? []) as $itemId => $amount) $recipe[$itemId] = $amount;
      foreach (($sugarByProduct[$pid][$size] ?? []) as $itemId => $amount) $recipe[$itemId] = $amount;
      $recipe = array_filter($recipe, static fn($amount) => (float) $amount > 0);
      if (!$recipe) continue;
      $fits = true;
      foreach ($recipe as $itemId => $amount) {
        if (!isset($stock[$itemId]) || $stock[$itemId]['available'] + 0.000001 < (float) $amount) {
          $fits = false;
          break;
        }
      }
      if ($fits) {
        $canMake = true;
        break;
      }
    }
    $availability[$pid] = $canMake;
  }
  return $availability;
}

function inventoryOrderRequirements(PDO $db, int $orderId): array
{
  $stmt = $db->prepare('SELECT id, product_id, quantity, customization_note, sugar_level, sweetness_percent FROM order_details WHERE order_id = ?');
  $stmt->execute([$orderId]);
  return inventoryRequirementsForDetails($db, $stmt->fetchAll(PDO::FETCH_ASSOC));
}

/** Reserve ingredients for an online order within its checkout transaction. */
function reserveInventoryForOrder(PDO $db, int $orderId, string $actorRole, ?int $actorId, bool $includeAvailabilityDetails = true): void
{
  if (!$db->inTransaction()) throw new LogicException('Inventory reservations must run inside the order transaction.');
  $db->prepare('SELECT id FROM orders WHERE id = ? FOR UPDATE')->execute([$orderId]);
  $usage = inventoryOrderRequirements($db, $orderId);
  if (!$usage) return;
  if (!inventoryReservationSchemaAvailable($db)) {
    throw new RuntimeException('Inventory reservations are not set up yet. Apply the inventory availability migration, then try again.');
  }
  $existing = $db->prepare('SELECT COUNT(*) FROM inventory_order_reservations WHERE order_id = ?');
  $existing->execute([$orderId]);
  if ((int) $existing->fetchColumn() > 0) return;

  $stock = inventoryStockSnapshot($db, array_keys($usage), true);
  foreach ($usage as $itemId => $required) {
    if (!isset($stock[$itemId])) throw new RuntimeException('A recipe ingredient no longer exists. Please contact the cashier.');
    // Reserve only stock that is actually usable: active, unexpired batch stock
    // less reservations already held by other pending orders.
    $available = $stock[$itemId]['available'];
    if ($available + 0.000001 < $required) {
      if (!$includeAvailabilityDetails) {
        throw new RuntimeException('One or more items are no longer available in the requested quantity. Please reduce the quantity or choose another item.');
      }
      throw new RuntimeException(sprintf(
        'Not enough %s for this order. Available: %s %s; required: %s %s.',
        $stock[$itemId]['name'],
        number_format(max(0, $available), 3),
        $stock[$itemId]['unit'],
        number_format($required, 3),
        $stock[$itemId]['unit']
      ));
    }
  }
  $insert = $db->prepare(
    'INSERT INTO inventory_order_reservations (order_id, inventory_item_id, reserved_quantity, actor_role, actor_id) VALUES (?, ?, ?, ?, ?)'
  );
  foreach ($usage as $itemId => $required) $insert->execute([$orderId, $itemId, $required, $actorRole, $actorId]);
}

/** Deduct recipes once, converting a pre-order reservation or checking a walk-in. */
function deductInventoryForOrder(PDO $db, int $orderId, string $actorRole, ?int $actorId): void
{
  if (!$db->inTransaction()) throw new LogicException('Inventory deductions must run inside the order transaction.');
  $db->prepare('SELECT id FROM orders WHERE id = ? FOR UPDATE')->execute([$orderId]);
  $alreadyProcessed = $db->prepare('SELECT 1 FROM inventory_order_deductions WHERE order_id = ?');
  $alreadyProcessed->execute([$orderId]);
  if ($alreadyProcessed->fetchColumn()) return;

  $reservedForOrder = [];
  if (inventoryReservationSchemaAvailable($db)) {
    $stmt = $db->prepare('SELECT inventory_item_id, reserved_quantity FROM inventory_order_reservations WHERE order_id = ?');
    $stmt->execute([$orderId]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $reservedForOrder[(int) $row['inventory_item_id']] = (float) $row['reserved_quantity'];
  }
  // A pre-order's reservation is the recipe snapshot from checkout time.
  // Keep that exact amount through preparation even if an admin edits the
  // product recipe or its sugar-level quantities after the order was placed.
  $usage = $reservedForOrder ?: inventoryOrderRequirements($db, $orderId);
  $stock = inventoryStockSnapshot($db, array_keys($usage), true);
  foreach ($usage as $itemId => $required) {
    if (!isset($stock[$itemId])) throw new RuntimeException('An inventory item in this product recipe no longer exists.');
    $available = $stock[$itemId]['available'];
    if ($reservedForOrder) {
      $thisOrderReserved = $reservedForOrder[$itemId] ?? 0.0;
      if ($thisOrderReserved + $available + 0.000001 < $required) {
        throw new RuntimeException('Not enough ' . $stock[$itemId]['name'] . ' to prepare this order. Restock it before preparing this order.');
      }
    } elseif ($available + 0.000001 < $required) {
      throw new RuntimeException(sprintf(
        'Not enough %s to prepare this order. Available: %s %s; required: %s %s.',
        $stock[$itemId]['name'],
        number_format(max(0, $available), 3),
        $stock[$itemId]['unit'],
        number_format($required, 3),
        $stock[$itemId]['unit']
      ));
    }
  }
  if ($usage && !inventoryBatchSchemaAvailable($db)) throw new RuntimeException('Inventory batches are not installed. Apply the inventory batch migration before processing tracked orders.');
  foreach ($usage as $itemId => $amount) {
    $amount = round($amount, 3);
    if ($amount <= 0) continue;
    inventoryConsumeBatches($db, (int) $itemId, $amount, 'order_deduction', $actorRole, $actorId, $orderId, $stock[$itemId]['on_hand']);
  }
  $db->prepare('INSERT INTO inventory_order_deductions (order_id, actor_role, actor_id) VALUES (?, ?, ?)')
    ->execute([$orderId, $actorRole, $actorId]);
  if (inventoryReservationSchemaAvailable($db)) {
    $db->prepare('DELETE FROM inventory_order_reservations WHERE order_id = ?')->execute([$orderId]);
  }
}

/** Release a pending stock hold or restore deducted stock on cancellation. */
function restoreInventoryForCancelledOrder(PDO $db, int $orderId, string $actorRole, ?int $actorId, bool $reverseDeduction = false): void
{
  if (!$db->inTransaction()) throw new LogicException('Inventory restoration must run inside the order transaction.');
  $db->prepare('SELECT id FROM orders WHERE id = ? FOR UPDATE')->execute([$orderId]);
  if (!inventoryReservationSchemaAvailable($db)) return;

  $deduction = $db->prepare('SELECT 1 FROM inventory_order_deductions WHERE order_id = ?');
  $deduction->execute([$orderId]);
  if ($deduction->fetchColumn() && $reverseDeduction) {
    $restored = $db->prepare('SELECT 1 FROM inventory_order_restorations WHERE order_id = ?');
    $restored->execute([$orderId]);
    if (!$restored->fetchColumn()) {
      $batchDeductions = $db->prepare('SELECT d.inventory_item_id, d.batch_id, d.quantity, b.purchase_cost_per_stock_unit FROM inventory_order_batch_deductions d JOIN inventory_batches b ON b.id = d.batch_id WHERE d.order_id = ? ORDER BY d.inventory_item_id, b.expires_at IS NULL, b.expires_at, b.id FOR UPDATE');
      $batchDeductions->execute([$orderId]);
      $batchRows = $batchDeductions->fetchAll(PDO::FETCH_ASSOC);
      if ($batchRows) {
        $batchRestore = $db->prepare("UPDATE inventory_batches SET remaining_quantity = remaining_quantity + ?, status = CASE WHEN expires_at IS NOT NULL AND expires_at <= CURDATE() THEN 'expired' ELSE 'active' END WHERE id = ?");
        $itemRestore = $db->prepare('UPDATE inventory_items SET quantity_on_hand = quantity_on_hand + ? WHERE id = ?');
        $log = $db->prepare("INSERT INTO inventory_log (inventory_item_id, change_amount, unit_cost_snapshot, reason, order_id, actor_role, actor_id, previous_stock, new_stock, batch_id) VALUES (?, ?, ?, 'order_reversal', ?, ?, ?, ?, ?, ?)");
        $balances = [];
        foreach ($batchRows as $row) {
          $itemId = (int) $row['inventory_item_id'];
          $batchId = (int) $row['batch_id'];
          $amount = round((float) $row['quantity'], 3);
          if (!isset($balances[$itemId])) {
            $balanceStmt = $db->prepare('SELECT quantity_on_hand FROM inventory_items WHERE id = ? FOR UPDATE');
            $balanceStmt->execute([$itemId]);
            $balances[$itemId] = (float) $balanceStmt->fetchColumn();
          }
          $before = $balances[$itemId];
          $after = round($before + $amount, 3);
          $batchRestore->execute([$amount, $batchId]);
          $itemRestore->execute([$amount, $itemId]);
          $log->execute([$itemId, $amount, $row['purchase_cost_per_stock_unit'], $orderId, $actorRole, $actorId, $before, $after, $batchId]);
          $balances[$itemId] = $after;
        }
      } else {
        // Historical deductions predate batch attribution; restore them to the
        // seeded legacy batch while preserving the original movement record.
        $saleLog = $db->prepare("SELECT inventory_item_id, SUM(change_amount) AS change_amount, MAX(unit_cost_snapshot) AS unit_cost_snapshot FROM inventory_log WHERE order_id = ? AND reason IN ('sale', 'order_deduction') GROUP BY inventory_item_id");
        $saleLog->execute([$orderId]);
        $changes = $saleLog->fetchAll(PDO::FETCH_ASSOC);
        $batchFind = $db->prepare("SELECT id FROM inventory_batches WHERE inventory_item_id = ? AND batch_code = CONCAT('LEGACY-', ?) FOR UPDATE");
        $batchRestore = $db->prepare("UPDATE inventory_batches SET remaining_quantity = remaining_quantity + ?, status = 'active' WHERE id = ?");
        $itemRestore = $db->prepare('UPDATE inventory_items SET quantity_on_hand = quantity_on_hand + ? WHERE id = ?');
        $log = $db->prepare("INSERT INTO inventory_log (inventory_item_id, change_amount, unit_cost_snapshot, reason, order_id, actor_role, actor_id, previous_stock, new_stock, batch_id) VALUES (?, ?, ?, 'order_reversal', ?, ?, ?, ?, ?, ?)");
        foreach ($changes as $row) {
          $itemId = (int) $row['inventory_item_id'];
          $amount = round(abs((float) $row['change_amount']), 3);
          if ($amount <= 0) continue;
          $batchFind->execute([$itemId, $itemId]);
          $batchId = (int) $batchFind->fetchColumn();
          if (!$batchId) throw new RuntimeException('Legacy inventory batch is missing; cannot reverse this historical order safely.');
          $balanceStmt = $db->prepare('SELECT quantity_on_hand FROM inventory_items WHERE id = ? FOR UPDATE');
          $balanceStmt->execute([$itemId]);
          $before = (float) $balanceStmt->fetchColumn();
          $after = round($before + $amount, 3);
          $batchRestore->execute([$amount, $batchId]);
          $itemRestore->execute([$amount, $itemId]);
          $log->execute([$itemId, $amount, $row['unit_cost_snapshot'], $orderId, $actorRole, $actorId, $before, $after, $batchId]);
        }
      }
      $db->prepare('INSERT INTO inventory_order_restorations (order_id, actor_role, actor_id) VALUES (?, ?, ?)')
        ->execute([$orderId, $actorRole, $actorId]);
    }
  }
  $db->prepare('DELETE FROM inventory_order_reservations WHERE order_id = ?')->execute([$orderId]);
}
