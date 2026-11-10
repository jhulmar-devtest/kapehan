<?php

/**
 * Save Inventory Item API Endpoint
 * POST: Insert new inventory item (+ optional starting-stock restock log entry)
 * Returns: JSON response
 *
 * Added so the "Add Inventory Item"
 * modal can stay open and reset after each save (AJAX) instead of doing a
 * full page POST+redirect per item — the old approach meant an admin
 * entering a dozen ingredients had to reopen the modal a dozen times.
 */
require_once __DIR__ . '/../../config/init.php';
require_once __DIR__ . '/../../includes/inventory.php';
requireRole(ROLE_ADMIN);

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['success' => false, 'error' => 'Method not allowed']);
  exit;
}

verifyCsrf();

$name    = sanitizeString($_POST['name'] ?? '', 120);
$unit    = sanitizeString($_POST['unit'] ?? '', 20);
$purchaseUnit = sanitizeString($_POST['purchase_unit'] ?? $unit, 20);
$purchaseFactor = round((float) ($_POST['purchase_to_stock_factor'] ?? 1), 6);
$startingPurchaseQty = array_key_exists('starting_purchase_quantity', $_POST)
  ? round((float) $_POST['starting_purchase_quantity'], 3)
  : null;
$trackBatches = ($_POST['batch_tracking_enabled'] ?? '') === '1';
$initialExpiration = trim((string) ($_POST['initial_expires_at'] ?? ''));
$category = sanitizeString($_POST['category'] ?? '', 80);
$openingBatches = null;
$qty = $startingPurchaseQty === null
  ? round((float) ($_POST['quantity_on_hand'] ?? 0), 3)
  : round($startingPurchaseQty * $purchaseFactor, 3);
if (array_key_exists('opening_batches', $_POST)) {
  $purchaseFactor = round($purchaseFactor, 3);
  $openingBatchesRaw = $_POST['opening_batches'];
  $decodedOpeningBatches = is_string($openingBatchesRaw) ? json_decode($openingBatchesRaw, true) : null;
  if (!is_array($decodedOpeningBatches)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Starting stock batches are invalid. Refresh the form and try again.']);
    exit;
  }

  $groupedOpeningBatches = [];
  foreach ($decodedOpeningBatches as $batchLine) {
    if (!is_array($batchLine) || !isset($batchLine['purchase_quantity']) || !is_numeric($batchLine['purchase_quantity'])) {
      http_response_code(400);
      echo json_encode(['success' => false, 'error' => 'Enter a valid quantity for each starting stock batch.']);
      exit;
    }
    $purchaseQuantity = round((float) $batchLine['purchase_quantity'], 3);
    $expiresAt = trim((string) ($batchLine['expires_at'] ?? ''));
    $validExpiration = $expiresAt === '' || (preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiresAt) && strtotime($expiresAt) !== false && date('Y-m-d', strtotime($expiresAt)) === $expiresAt);
    if ($purchaseQuantity < 0 || !$validExpiration) {
      http_response_code(400);
      echo json_encode(['success' => false, 'error' => 'Each starting batch must have a non-negative quantity and a valid expiration date.']);
      exit;
    }
    $stockQuantity = round($purchaseQuantity * $purchaseFactor, 3);
    if ($stockQuantity <= 0) continue;
    if ($trackBatches && $expiresAt === '') {
      http_response_code(400);
      echo json_encode(['success' => false, 'error' => 'Enter an expiration date for every starting stock batch.']);
      exit;
    }
    $groupKey = $expiresAt === '' ? '__no_expiration__' : $expiresAt;
    if (!isset($groupedOpeningBatches[$groupKey])) {
      $groupedOpeningBatches[$groupKey] = ['quantity' => 0.0, 'expires_at' => $expiresAt ?: null];
    }
    $groupedOpeningBatches[$groupKey]['quantity'] = round($groupedOpeningBatches[$groupKey]['quantity'] + $stockQuantity, 3);
  }
  $openingBatches = array_values($groupedOpeningBatches);
  $qty = round(array_sum(array_column($openingBatches, 'quantity')), 3);
}
$reorder = round((float) ($_POST['reorder_level'] ?? 0), 3);
$cost    = round((float) ($_POST['cost_per_unit'] ?? 0), 2);
$isAddon = ($_POST['is_addon'] ?? '') === '1';
$addonName = sanitizeString($_POST['addon_name'] ?? '', 120);
$addonPrice = round((float) ($_POST['addon_price'] ?? 0), 2);
$addonQty = round((float) ($_POST['addon_quantity_per_unit'] ?? 0), 3);
$addonRecipeUnit = sanitizeString($_POST['addon_recipe_unit'] ?? $unit, 20);
$addonDescription = sanitizeString($_POST['addon_description'] ?? '', 500);
$addonMeasure = sanitizeString($_POST['addon_measurement_unit'] ?? 'serving', 40);
$addonDefaultQty = round((float) ($_POST['addon_default_quantity'] ?? 1), 3);

if (empty($name) || empty($unit) || empty($purchaseUnit) || $purchaseFactor <= 0 || $purchaseFactor > 1000000000) {
  http_response_code(400);
  echo json_encode(['success' => false, 'error' => 'Name and unit are required']);
  exit;
}
if ($qty < 0 || ($openingBatches === null && $initialExpiration !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $initialExpiration) || strtotime($initialExpiration) === false || date('Y-m-d', strtotime($initialExpiration)) !== $initialExpiration)) || ($openingBatches === null && $trackBatches && $qty > 0 && $initialExpiration === '')) {
  http_response_code(400);
  echo json_encode(['success' => false, 'error' => 'Starting stock must be non-negative, and tracked opening stock needs a valid expiration date.']);
  exit;
}

if ($isAddon && ($addonName === '' || $addonMeasure === '' || $addonPrice < 0 || $addonQty <= 0 || $addonDefaultQty <= 0 || $addonDefaultQty > 999999)) {
  http_response_code(400);
  echo json_encode(['success' => false, 'error' => 'Add-on name, measurement, non-negative price, and positive quantities are required']);
  exit;
}

try {
  $db = Database::getInstance();
  if (!inventoryCategoryExists($db, $category)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Choose a valid inventory category.']);
    exit;
  }
  $db->beginTransaction();
  $duplicateItem = $db->prepare('SELECT id FROM inventory_items WHERE name = ? AND unit = ? LIMIT 1');
  $duplicateItem->execute([$name, $unit]);
  if ($duplicateItem->fetchColumn()) {
    $db->rollBack();
    http_response_code(409);
    echo json_encode(['success' => false, 'error' => 'A stock item with that name and unit already exists. Select the existing item instead.']);
    exit;
  }
  if ($isAddon) {
    $duplicate = $db->prepare('SELECT COUNT(*) FROM addons WHERE name = ?');
    $duplicate->execute([$addonName]);
    if ((int) $duplicate->fetchColumn() > 0) {
      $db->rollBack();
      http_response_code(409);
      echo json_encode(['success' => false, 'error' => 'An add-on with that name already exists. Edit its inventory item instead.']);
      exit;
    }
  }
  $db->prepare(
    "INSERT INTO inventory_items (name, category, unit, purchase_unit, purchase_to_stock_factor, batch_tracking_enabled, quantity_on_hand, reorder_level, cost_per_unit) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
  )->execute([$name, $category, $unit, $purchaseUnit, $purchaseFactor, $trackBatches ? 1 : 0, $qty, $reorder, $cost]);
  $newId = (int) $db->lastInsertId();

  if ($qty > 0) {
    $batchGroups = $openingBatches ?? [['quantity' => $qty, 'expires_at' => $initialExpiration ?: null]];
    $stockBeforeBatch = 0.0;
    foreach ($batchGroups as $batchGroup) {
      $batchQuantity = round((float) $batchGroup['quantity'], 3);
      if ($batchQuantity <= 0) continue;
      $batchId = inventoryCreateBatch($db, $newId, $batchQuantity, $cost, $batchGroup['expires_at'], ROLE_ADMIN, currentUserId());
      $stockAfterBatch = round($stockBeforeBatch + $batchQuantity, 3);
      $db->prepare("INSERT INTO inventory_log (inventory_item_id, change_amount, unit_cost_snapshot, reason, actor_role, actor_id, previous_stock, new_stock, batch_id) VALUES (?, ?, ?, 'restock', ?, ?, ?, ?, ?)")
        ->execute([$newId, $batchQuantity, $cost, ROLE_ADMIN, currentUserId(), $stockBeforeBatch, $stockAfterBatch, $batchId]);
      $stockBeforeBatch = $stockAfterBatch;
    }
  }

  $addonId = null;
  if ($isAddon) {
    inventoryQuantityInStockUnit($db, $newId, $addonQty, $addonRecipeUnit);
    $db->prepare("INSERT INTO addons (name, description, price, measurement_unit, default_quantity, status) VALUES (?, ?, ?, ?, ?, 'active')")
      ->execute([$addonName, $addonDescription ?: null, $addonPrice, $addonMeasure, $addonDefaultQty]);
    $addonId = (int) $db->lastInsertId();
    $db->prepare("INSERT INTO addon_ingredients (addon_id, inventory_item_id, recipe_unit, qty_per_unit) VALUES (?, ?, ?, ?)")
      ->execute([$addonId, $newId, $addonRecipeUnit, $addonQty]);
  }

  auditLog(ROLE_ADMIN, currentUserId(), 'add_inventory_item', 'inventory_items', $newId);
  $db->commit();

  echo json_encode([
    'success' => true,
    'item' => [
      'id' => $newId,
      'name' => $name,
      'category' => $category,
      'unit' => $unit,
      'quantity_on_hand' => $qty,
      'reorder_level' => $reorder,
      'cost_per_unit' => $cost,
      'is_addon' => $isAddon,
      'addon_name' => $isAddon ? $addonName : null,
      'addon_price' => $isAddon ? $addonPrice : null,
    ],
    'addon' => $isAddon ? [
      'id' => $addonId,
      'name' => $addonName,
      'description' => $addonDescription ?: null,
      'price' => $addonPrice,
      'measurement_unit' => $addonMeasure,
      'default_quantity' => $addonDefaultQty,
      'stock_summary' => $name . ' · ' . number_format($addonQty, 3) . ' ' . $unit,
    ] : null,
  ]);
} catch (\Throwable $e) {
  if (isset($db) && $db->inTransaction()) $db->rollBack();
  error_log('Save inventory item error: ' . $e->getMessage());
  http_response_code(500);
  echo json_encode(['success' => false, 'error' => 'Failed to save item']);
}
