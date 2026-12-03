<?php
// ============================================================
// public/admin/inventory.php
//
// Tab 3 of 4 (item 13 / item 12). Tracks raw stock (milk, beans,
// cups, etc.), flags anything under its reorder level, and logs
// every restock/waste adjustment to inventory_log for a paper trail.
//
// Product recipes are managed on admin/recipes.php. Recipe quantities are
// deducted for walk-in sales and when a pre-order enters preparation.
// ============================================================

require_once __DIR__ . '/../../config/init.php';
require_once __DIR__ . '/../../includes/inventory.php';
requireRole(ROLE_ADMIN);
$db = Database::getInstance();
$inventoryCategories = inventoryCategories($db);
try {
  inventoryProcessExpiredBatches($db);
} catch (Throwable $e) {
  error_log('Inventory page could not process expired batches: ' . $e->getMessage());
}

// ---- Adjust stock (restock / waste / correction) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['adjust_item'])) {
  verifyCsrf();
  $id     = (int) ($_POST['item_id'] ?? 0);
  if (($_POST['reason'] ?? '') === 'waste') {
    flash('global', 'Use Waste & Spoilage to record a loss reason and waste history.', 'warning');
    redirect(APP_URL . '/admin/inventory-waste.php');
  }
  $reason = in_array($_POST['reason'] ?? '', ['restock', 'correction'], true) ? $_POST['reason'] : 'correction';
  $amount = round((float) ($_POST['amount'] ?? 0), 3);
  $restockCostRaw = trim((string) ($_POST['restock_cost_per_unit'] ?? ''));
  // Waste always subtracts, restock always adds, correction uses the sign the admin typed
  $change = $reason === 'waste' ? -abs($amount) : ($reason === 'restock' ? abs($amount) : $amount);

  if ($reason === 'restock' && ($restockCostRaw === '' || !is_numeric($restockCostRaw) || (float) $restockCostRaw < 0)) {
    flash('global', 'Enter the purchase cost per unit for this restock.', 'error');
    redirect(APP_URL . '/admin/inventory.php');
  }

  if ($id && $amount != 0) {
    $db->beginTransaction();
    $costStmt = $db->prepare('SELECT cost_per_unit, quantity_on_hand, batch_tracking_enabled FROM inventory_items WHERE id = ? AND archived_at IS NULL FOR UPDATE');
    $costStmt->execute([$id]);
    $current = $costStmt->fetch(PDO::FETCH_ASSOC);
    if (!$current) {
      $db->rollBack();
      flash('global', 'Inventory item not found.', 'error');
      redirect(APP_URL . '/admin/inventory.php');
    }
    $currentCost = (float) $current['cost_per_unit'];
    $previousStock = (float) $current['quantity_on_hand'];
    $newStock = round($previousStock + $change, 3);
    if ($newStock < 0) {
      $db->rollBack();
      flash('global', 'This adjustment cannot reduce stock below zero.', 'error');
      redirect(APP_URL . '/admin/inventory.php');
    }
    $costSnapshot = $reason === 'restock' ? round((float) $restockCostRaw, 2) : $currentCost;
    try {
      $expiresAt = trim((string) ($_POST['expires_at'] ?? ''));
      if ($change > 0 && (int) $current['batch_tracking_enabled'] && $expiresAt === '') throw new RuntimeException('Enter the expiration date for this tracked stock batch.');
      if ($expiresAt !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiresAt) || strtotime($expiresAt) === false || date('Y-m-d', strtotime($expiresAt)) !== $expiresAt)) throw new RuntimeException('Enter a valid batch expiration date.');
      if ($change > 0) {
        $batchId = inventoryCreateBatch($db, $id, $change, $costSnapshot, $expiresAt ?: null, ROLE_ADMIN, currentUserId());
        if ($reason === 'restock') {
          $db->prepare("UPDATE inventory_items SET quantity_on_hand = ?, cost_per_unit = ? WHERE id = ? AND archived_at IS NULL")
            ->execute([$newStock, $costSnapshot, $id]);
        } else {
          $db->prepare('UPDATE inventory_items SET quantity_on_hand = ? WHERE id = ? AND archived_at IS NULL')->execute([$newStock, $id]);
        }
        $db->prepare('INSERT INTO inventory_log (inventory_item_id, change_amount, unit_cost_snapshot, reason, actor_role, actor_id, previous_stock, new_stock, batch_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
          ->execute([$id, $change, $costSnapshot, $reason, ROLE_ADMIN, currentUserId(), $previousStock, $newStock, $batchId]);
      } else {
        inventoryConsumeBatches($db, $id, abs($change), $reason, ROLE_ADMIN, currentUserId(), null, $previousStock);
      }
      $db->commit();
    } catch (Throwable $e) {
      if ($db->inTransaction()) $db->rollBack();
      flash('global', $e instanceof RuntimeException ? $e->getMessage() : 'Could not record the stock adjustment.', 'error');
      redirect(APP_URL . '/admin/inventory.php');
    }
    auditLog(ROLE_ADMIN, currentUserId(), 'adjust_inventory', 'inventory_items', $id);
    flash('global', 'Stock updated.', 'success');
  }
  redirect(APP_URL . '/admin/inventory.php');
}

// ---- Edit item details (name/unit/reorder level/cost) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_item'])) {
  verifyCsrf();
  $id = (int) ($_POST['item_id'] ?? 0);
  $name = sanitizeString($_POST['name'] ?? '', 120);
  $category = sanitizeString($_POST['category'] ?? '', 80);
  $unit = sanitizeString($_POST['unit'] ?? '', 20);
  $purchaseUnit = sanitizeString($_POST['purchase_unit'] ?? '', 20) ?: $unit;
  $purchaseFactor = round((float) ($_POST['purchase_to_stock_factor'] ?? 1), 6);
  $trackBatches = ($_POST['batch_tracking_enabled'] ?? '') === '1';
  $reorder = round((float) ($_POST['reorder_level'] ?? 0), 3);
  $cost = round((float) ($_POST['cost_per_unit'] ?? 0), 2);
  if (!inventoryCategoryExists($db, $category)) {
    flash('global', 'Choose a valid inventory category.', 'error');
    redirect(APP_URL . '/admin/inventory.php');
  }
  if ($id && !empty($name) && !empty($unit) && !empty($purchaseUnit) && $purchaseFactor > 0 && $purchaseFactor <= 1000000000) {
    $isAddon = ($_POST['is_addon'] ?? '') === '1';
    $addonName = sanitizeString($_POST['addon_name'] ?? '', 120);
    $addonPrice = round((float) ($_POST['addon_price'] ?? 0), 2);
    $addonQty = round((float) ($_POST['addon_quantity_per_unit'] ?? 0), 3);
    $addonRecipeUnit = sanitizeString($_POST['addon_recipe_unit'] ?? $unit, 20);
    $addonDescription = sanitizeString($_POST['addon_description'] ?? '', 500);
    $addonMeasure = sanitizeString($_POST['addon_measurement_unit'] ?? 'serving', 40);
    $addonDefaultQty = round((float) ($_POST['addon_default_quantity'] ?? 1), 3);

    if ($isAddon && ($addonName === '' || $addonMeasure === '' || $addonRecipeUnit === '' || $addonPrice < 0 || $addonQty <= 0 || $addonDefaultQty <= 0 || $addonDefaultQty > 999999)) {
      flash('global', 'Add-on name, measurement, a non-negative price, and positive quantities are required.', 'error');
      redirect(APP_URL . '/admin/inventory.php');
    }

    try {
      $db->beginTransaction();
      $oldCostStmt = $db->prepare('SELECT cost_per_unit, unit, quantity_on_hand FROM inventory_items WHERE id = ? AND archived_at IS NULL FOR UPDATE');
      $oldCostStmt->execute([$id]);
      $oldItem = $oldCostStmt->fetch(PDO::FETCH_ASSOC);
      if (!$oldItem) throw new RuntimeException('Inventory item not found.');
      $oldCost = $oldItem['cost_per_unit'];
      if (strcasecmp((string)$oldItem['unit'], $unit) !== 0) {
        $history = $db->prepare('SELECT (SELECT COUNT(*) FROM product_ingredients WHERE inventory_item_id=?) + (SELECT COUNT(*) FROM addon_ingredients WHERE inventory_item_id=?) + (SELECT COUNT(*) FROM inventory_log WHERE inventory_item_id=?) + (SELECT COUNT(*) FROM inventory_batches WHERE inventory_item_id=? AND received_quantity>0)');
        $history->execute([$id, $id, $id, $id]);
        if ((float)$oldItem['quantity_on_hand'] > 0 || (int)$history->fetchColumn() > 0) throw new RuntimeException('The stock unit cannot change after stock, recipes, add-ons, batches, or movements exist. Create a new item and update its recipe instead.');
      }
      $db->prepare("UPDATE inventory_items SET name=?, category=?, unit=?, purchase_unit=?, purchase_to_stock_factor=?, batch_tracking_enabled=?, reorder_level=?, cost_per_unit=? WHERE id=? AND archived_at IS NULL")
        ->execute([$name, $category, $unit, $purchaseUnit, $purchaseFactor, $trackBatches ? 1 : 0, $reorder, $cost, $id]);
      if (abs((float) $oldCost - $cost) >= 0.005) {
        $db->prepare(
          "INSERT INTO inventory_log (inventory_item_id, change_amount, unit_cost_snapshot, reason, actor_role, actor_id) VALUES (?, 0, ?, 'cost_update', ?, ?)"
        )->execute([$id, $cost, ROLE_ADMIN, currentUserId()]);
      }

      $existing = $db->prepare("SELECT a.id FROM addons a JOIN addon_ingredients ai ON ai.addon_id = a.id WHERE ai.inventory_item_id = ? ORDER BY a.id LIMIT 1");
      $existing->execute([$id]);
      $addonId = (int) ($existing->fetchColumn() ?: 0);

      if ($isAddon) {
        $duplicate = $db->prepare('SELECT COUNT(*) FROM addons WHERE name = ? AND id <> ?');
        $duplicate->execute([$addonName, $addonId]);
        if ((int) $duplicate->fetchColumn() > 0) {
          $db->rollBack();
          flash('global', 'An add-on with that name already exists. Edit its inventory item instead.', 'error');
          redirect(APP_URL . '/admin/inventory.php');
        }
        if ($addonId) {
          $db->prepare("UPDATE addons SET name=?, description=?, price=?, measurement_unit=?, default_quantity=?, status='active' WHERE id=?")
            ->execute([$addonName, $addonDescription ?: null, $addonPrice, $addonMeasure, $addonDefaultQty, $addonId]);
          $db->prepare("DELETE FROM addon_ingredients WHERE addon_id=?")->execute([$addonId]);
        } else {
          $db->prepare("INSERT INTO addons (name, description, price, measurement_unit, default_quantity, status) VALUES (?, ?, ?, ?, ?, 'active')")
            ->execute([$addonName, $addonDescription ?: null, $addonPrice, $addonMeasure, $addonDefaultQty]);
          $addonId = (int) $db->lastInsertId();
        }
        inventoryQuantityInStockUnit($db, $id, $addonQty, $addonRecipeUnit);
        $db->prepare("INSERT INTO addon_ingredients (addon_id, inventory_item_id, recipe_unit, qty_per_unit) VALUES (?, ?, ?, ?)")
          ->execute([$addonId, $id, $addonRecipeUnit, $addonQty]);
      } elseif ($addonId) {
        // Keep the mapping and product assignments so the add-on can be restored later.
        $db->prepare("UPDATE addons SET status='inactive' WHERE id=?")->execute([$addonId]);
      }

      $db->commit();
      auditLog(ROLE_ADMIN, currentUserId(), 'edit_inventory_item', 'inventory_items', $id);
      flash('global', 'Item details updated.', 'success');
    } catch (\Throwable $e) {
      if ($db->inTransaction()) $db->rollBack();
      error_log('Edit inventory/add-on error: ' . $e->getMessage());
      flash('global', 'Could not update item and add-on settings.', 'error');
    }
  }
  redirect(APP_URL . '/admin/inventory.php');
}

// ---- Archive item ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['archive_item'])) {
  verifyCsrf();
  $id = (int) ($_POST['item_id'] ?? 0);

  try {
    $db->beginTransaction();
    archiveInventoryItem($db, $id);
    $db->commit();
    auditLog(ROLE_ADMIN, currentUserId(), 'archive_inventory_item', 'inventory_items', $id);
    flash('global', 'Inventory item archived. Dependent products and add-ons were hidden to protect stock accuracy. You can restore records from Archive.', 'success');
  } catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('Archive inventory item failed: ' . $e->getMessage());
    flash('global', 'Could not archive this inventory item.', 'error');
  }
  redirect(APP_URL . '/admin/inventory.php');
}

$items = $db->query("SELECT * FROM inventory_items WHERE archived_at IS NULL ORDER BY name")->fetchAll();
$addonMappings = $db->query("SELECT ai.inventory_item_id, ai.qty_per_unit, ai.recipe_unit, a.id AS addon_id, a.name AS addon_name, a.description AS addon_description, a.price AS addon_price, a.status AS addon_status, a.measurement_unit, a.default_quantity, COALESCE(sold.units_sold,0) AS addon_units_sold FROM addon_ingredients ai JOIN addons a ON a.id=ai.addon_id LEFT JOIN (SELECT oda.addon_id, SUM(oda.quantity_per_product * od.quantity) AS units_sold FROM order_detail_addons oda JOIN order_details od ON od.id=oda.order_detail_id GROUP BY oda.addon_id) sold ON sold.addon_id=a.id ORDER BY a.id")->fetchAll();
$batchRows = $db->query("SELECT inventory_item_id,expires_at,SUM(remaining_quantity) AS remaining_quantity FROM inventory_batches WHERE remaining_quantity>0 GROUP BY inventory_item_id,expires_at ORDER BY expires_at IS NULL,expires_at")->fetchAll(PDO::FETCH_ASSOC);
$batchSummaryByItem = [];
foreach ($batchRows as $batchRow) {
  $batchSummaryByItem[(int)$batchRow['inventory_item_id']][] = [
    'expires_at' => $batchRow['expires_at'],
    'remaining_quantity' => (float)$batchRow['remaining_quantity'],
  ];
}
$addonByItem = [];
foreach ($addonMappings as $mapping) {
  $addonByItem[(int) $mapping['inventory_item_id']] = $mapping;
}
$stockSnapshot = inventoryStockSnapshot($db, array_column($items, 'id'));
foreach ($items as &$item) {
  $stock = $stockSnapshot[(int) $item['id']] ?? ['reserved' => 0, 'available' => (float) $item['quantity_on_hand']];
  $item['reserved_quantity'] = $stock['reserved'];
  $item['available_quantity'] = $stock['available'];
  $item['addon'] = $addonByItem[(int) $item['id']] ?? null;
  $item['batches'] = $batchSummaryByItem[(int)$item['id']] ?? [];
}
unset($item);
$outOfStockItems = array_values(array_filter($items, static fn($item) => (float)$item['available_quantity'] <= 0));
$outOfStockCount = count($outOfStockItems);
$inventoryValue = array_sum(array_map(static fn($i) => (float)$i['quantity_on_hand'] * (float)$i['cost_per_unit'], $items));
$expirationAlerts = $db->query("SELECT b.id,b.batch_code,(SELECT COUNT(*) FROM inventory_batches b2 WHERE b2.inventory_item_id=b.inventory_item_id AND b2.id<=b.id) AS batch_number,b.inventory_item_id,b.remaining_quantity,b.expires_at,i.name,i.unit,i.cost_per_unit,DATEDIFF(b.expires_at,CURDATE()) AS days_left FROM inventory_batches b JOIN inventory_items i ON i.id=b.inventory_item_id WHERE b.remaining_quantity>0 AND b.expires_at>CURDATE() AND b.expires_at<=DATE_ADD(CURDATE(),INTERVAL 7 DAY) AND i.archived_at IS NULL ORDER BY b.expires_at,i.name")->fetchAll(PDO::FETCH_ASSOC);
$nearestExpirationRows = $db->query("SELECT inventory_item_id,MIN(expires_at) AS nearest_expiration FROM inventory_batches WHERE remaining_quantity>0 AND expires_at>CURDATE() GROUP BY inventory_item_id")->fetchAll(PDO::FETCH_KEY_PAIR);
$expirySummary = $db->query("SELECT SUM(b.expires_at<=CURDATE()) AS expired_count FROM inventory_batches b JOIN inventory_items i ON i.id=b.inventory_item_id WHERE b.remaining_quantity>0 AND b.expires_at IS NOT NULL AND i.archived_at IS NULL")->fetch(PDO::FETCH_ASSOC) ?: [];
$expiredBatchCount = (int)($expirySummary['expired_count'] ?? 0);
$lowStockItems = array_values(array_filter($items, static fn($item) => (float)$item['available_quantity'] > 0 && (float)$item['available_quantity'] <= (float)$item['reorder_level']));
$lowStockCount = count($lowStockItems);
$stockAlertItems = array_merge($lowStockItems, $outOfStockItems);
$activityDate = trim((string)($_GET['activity_date'] ?? date('Y-m-d')));
$activityDateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $activityDate);
if (!$activityDateObject || $activityDateObject->format('Y-m-d') !== $activityDate) {
  $activityDate = date('Y-m-d');
  $activityDateObject = new DateTimeImmutable($activityDate);
}
$activityDateStart = $activityDateObject->format('Y-m-d 00:00:00');
$activityDateEnd = $activityDateObject->modify('+1 day')->format('Y-m-d 00:00:00');
$recentWasteItems = $db->query("SELECT w.id,w.created_at,w.waste_reason,w.quantity,w.unit_snapshot,w.selected_batch_id,i.name,(SELECT COUNT(*) FROM inventory_batches b2 WHERE b2.inventory_item_id=b.inventory_item_id AND b2.id<=b.id) AS batch_number FROM inventory_waste_records w JOIN inventory_items i ON i.id=w.inventory_item_id LEFT JOIN inventory_batches b ON b.id=w.selected_batch_id WHERE w.created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY) ORDER BY w.created_at DESC,w.id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
$recentWasteReasonLabels = ['damaged' => 'Damaged', 'spilled' => 'Spilled', 'preparation_error' => 'Preparation error', 'spoiled' => 'Spoiled', 'other' => 'Other', 'expired' => 'Expired', 'quality_issue' => 'Quality issue'];

// ---- Activity for the selected calendar day (today by default) ----
$activityStmt = $db->prepare(
  "SELECT l.*, i.name AS item_name, i.unit, o.order_number
   FROM inventory_log l
   JOIN inventory_items i ON l.inventory_item_id = i.id
   LEFT JOIN orders o ON o.id = l.order_id
   WHERE l.created_at >= ? AND l.created_at < ?
   ORDER BY l.created_at DESC, l.id DESC"
);
$activityStmt->execute([$activityDateStart, $activityDateEnd]);
$recentLog = $activityStmt->fetchAll(PDO::FETCH_ASSOC);
$activityOrderIds = array_values(array_unique(array_filter(array_map(static fn($log) => (int) ($log['order_id'] ?? 0), $recentLog))));
$orderProductsByOrder = [];
if ($activityOrderIds) {
  $orderProductStmt = $db->prepare(
    'SELECT od.order_id, p.name AS product_name, SUM(od.quantity) AS product_quantity
       FROM order_details od
       JOIN products p ON p.id = od.product_id
      WHERE od.order_id IN (' . implode(',', array_fill(0, count($activityOrderIds), '?')) . ')
      GROUP BY od.order_id, p.id, p.name
      ORDER BY p.name'
  );
  $orderProductStmt->execute($activityOrderIds);
  foreach ($orderProductStmt->fetchAll(PDO::FETCH_ASSOC) as $orderedProduct) {
    $orderProductsByOrder[(int) $orderedProduct['order_id']][] = $orderedProduct;
  }
}

// Visual metadata per log type. Anything that isn't restock/waste/correction
// (e.g. deductions from sales or pre-orders) falls back to "order".
$activityMeta = [
  'restock'    => ['label' => 'Restock',    'icon' => 'fa-box-open'],
  'waste'      => ['label' => 'Waste',      'icon' => 'fa-trash-can'],
  'correction' => ['label' => 'Correction', 'icon' => 'fa-sliders'],
  'cost_update' => ['label' => 'Cost updated', 'icon' => 'fa-money-bill-wave'],
  'order'      => ['label' => 'Order',      'icon' => 'fa-receipt'],
  'order_deduction' => ['label' => 'Order deduction', 'icon' => 'fa-receipt'],
  'order_reversal' => ['label' => 'Order reversal', 'icon' => 'fa-rotate-left'],
];

function activityDayLabel(string $datetime): string
{
  $day = date('Y-m-d', strtotime($datetime));
  if ($day === date('Y-m-d')) return 'Today';
  if ($day === date('Y-m-d', strtotime('-1 day'))) return 'Yesterday';
  return date('D, M j', strtotime($datetime));
}

function logQtyHtml(array $log): string
{
  $change = (float) $log['change_amount'];
  $cls = $change >= 0 ? 'log-change-pos' : 'log-change-neg';
  return '<div class="log-qty ' . $cls . '">' . ($change >= 0 ? '+' : '−') . inventoryQuantityDisplay(abs($change))
    . ' <span style="font-weight:500;font-size:11.5px">' . e($log['unit']) . '</span></div>';
}

// day label => list of entries (a single row, or one group per order)
$logGroups = [];
$orderSlots = [];
foreach ($recentLog as $log) {
  $day = activityDayLabel($log['created_at']);
  $orderId = (int) ($log['order_id'] ?? 0);

  if ($orderId) {
    $key = $day . '|' . $orderId; // an order spanning two days shows under each day
    if (!isset($orderSlots[$key])) {
      $logGroups[$day][] = [
        'kind'         => 'order',
        'order_number' => $log['order_number'] ?: ('#' . $orderId),
        'products'     => $orderProductsByOrder[$orderId] ?? [],
        'time'         => $log['created_at'],
        'lines'        => [],
      ];
      $orderSlots[$key] = array_key_last($logGroups[$day]);
    }
    $logGroups[$day][$orderSlots[$key]]['lines'][] = $log;
  } else {
    $logGroups[$day][] = ['kind' => 'single', 'log' => $log];
  }
}

// Full item movement history with the per-unit cost snapshot recorded at
// the time of each movement. Older entries remain without a cost snapshot.
try {
  $historyRows = $db->query(
    "SELECT l.inventory_item_id, l.change_amount, l.unit_cost_snapshot, l.reason,
            l.previous_stock, l.new_stock, l.created_at, o.order_number
       FROM inventory_log l
       LEFT JOIN orders o ON o.id = l.order_id
      ORDER BY l.created_at DESC, l.id DESC"
  )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
  // Older installations may not have stock-balance snapshot columns yet.
  $historyRows = $db->query(
    "SELECT l.inventory_item_id, l.change_amount, l.unit_cost_snapshot, l.reason,
            NULL AS previous_stock, NULL AS new_stock, l.created_at, o.order_number
       FROM inventory_log l
       LEFT JOIN orders o ON o.id = l.order_id
      ORDER BY l.created_at DESC, l.id DESC"
  )->fetchAll(PDO::FETCH_ASSOC);
}
$historyByItem = [];
$dailyDeductions = [];
foreach ($historyRows as $row) {
  $itemId = (int) $row['inventory_item_id'];
  $timestamp = strtotime($row['created_at']);
  $reason = (string) $row['reason'];
  $change = (float) $row['change_amount'];

  if ($reason === 'sale') {
    $dateKey = date('Y-m-d', $timestamp);
    $key = $itemId . '|' . $dateKey;
    if (!isset($dailyDeductions[$key])) {
      $dailyDeductions[$key] = [
        'item_id' => $itemId,
        'date' => date('M j, Y', $timestamp),
        'reason' => 'sale_daily',
        'change' => 0.0,
        'cost' => null,
        'weighted_cost_total' => 0.0,
        'deducted_quantity' => 0.0,
        'has_missing_cost' => false,
        'sort_at' => strtotime($dateKey . ' 23:59:59'),
      ];
    }
    $quantity = abs($change);
    $dailyDeductions[$key]['change'] += $change;
    $dailyDeductions[$key]['deducted_quantity'] += $quantity;
    if ($row['unit_cost_snapshot'] === null) {
      $dailyDeductions[$key]['has_missing_cost'] = true;
    } else {
      $dailyDeductions[$key]['weighted_cost_total'] += $quantity * (float) $row['unit_cost_snapshot'];
    }
    continue;
  }

  $historyByItem[$itemId][] = [
    'date' => date('M j, Y g:i A', $timestamp),
    'reason' => $reason,
    'change' => $change,
    'cost' => $row['unit_cost_snapshot'] === null ? null : (float) $row['unit_cost_snapshot'],
    'previous_stock' => $row['previous_stock'] === null ? null : (float) $row['previous_stock'],
    'new_stock' => $row['new_stock'] === null ? null : (float) $row['new_stock'],
    'sort_at' => $timestamp,
  ];
}
foreach ($dailyDeductions as $daily) {
  if (!$daily['has_missing_cost'] && $daily['deducted_quantity'] > 0) {
    $daily['cost'] = $daily['weighted_cost_total'] / $daily['deducted_quantity'];
  }
  $itemId = (int) $daily['item_id'];
  unset($daily['item_id'], $daily['weighted_cost_total'], $daily['deducted_quantity'], $daily['has_missing_cost']);
  $historyByItem[$itemId][] = $daily;
}
foreach ($historyByItem as &$itemHistory) {
  usort($itemHistory, static fn($a, $b) => $b['sort_at'] <=> $a['sort_at']);
  foreach ($itemHistory as &$entry) unset($entry['sort_at']);
  unset($entry);
}
unset($itemHistory);

layoutHeader('Inventory');
?>
<style>
  .inv-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.7fr) minmax(320px, .9fr);
    gap: 20px;
    align-items: start;
  }

  .page-header {
    align-items: flex-start;
    gap: 16px;
  }

  .page-header-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 8px;
  }

  .inventory-summary-grid {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 12px;
    margin: 0 0 18px;
  }

  .inventory-summary-grid>.card,
  .inventory-summary-grid>button {
    min-width: 0;
    min-height: 108px;
    border-radius: var(--radius-lg, 14px);
  }

  .inventory-summary-grid .card-body {
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 5px;
    height: 100%;
  }

  .inventory-summary-grid strong {
    font-size: 1.35rem !important;
    font-variant-numeric: tabular-nums;
  }

  .inv-grid>* {
    min-width: 0;
  }

  .inventory-main-column>.card {
    border-radius: var(--radius-lg, 14px);
  }

  .inventory-side-column>.card {
    border-radius: var(--radius-lg, 14px);
    overflow: hidden;
  }

  .recent-waste-list {
    padding-top: 0;
  }

  .recent-waste-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid var(--border-color);
  }

  .recent-waste-row:last-child {
    border-bottom: 0;
  }

  .recent-waste-row>strong {
    min-width: 0;
    overflow-wrap: anywhere;
  }

  .recent-waste-row>span {
    text-align: right;
    white-space: nowrap;
    font-weight: 650;
    font-variant-numeric: tabular-nums;
  }

  .recent-waste-meta {
    min-width: 0;
  }

  .recent-waste-meta strong {
    display: block;
    overflow-wrap: anywhere;
  }

  .recent-waste-meta small {
    display: block;
    margin-top: 4px;
    color: var(--text-muted);
    font-size: .72rem;
    line-height: 1.4;
  }

  .activity-card {
    overflow: hidden;
  }

  .activity-card>.card-header {
    gap: 12px;
    flex-wrap: wrap;
  }

  .inventory-main-column,
  .inventory-side-column {
    min-width: 0;
  }

  .inventory-side-column {
    display: grid;
    gap: 16px;
    align-content: start;
  }

  .expiration-alert-list {
    max-height: 280px;
    overflow-y: auto;
  }

  .activity-date-filter {
    display: flex;
    align-items: end;
    gap: 8px;
    flex-wrap: wrap;
  }

  .activity-date-filter .form-group {
    margin: 0;
  }

  .low-stock-summary {
    width: 100%;
    text-align: left;
    color: inherit;
    font: inherit;
    padding: 0;
    background: var(--surface-color);
    cursor: pointer;
  }

  .low-stock-summary:hover {
    border-color: var(--primary-color);
    transform: translateY(-1px);
  }

  .stock-alert-summary {
    transition: border-color var(--transition-fast), box-shadow var(--transition-fast), transform var(--transition-fast);
  }

  .stock-alert-summary.has-alert.stock-alert-low {
    background: var(--color-warning-bg, #fff8e7);
    border-color: var(--color-warning-border, #e5b94d);
    color: var(--color-warning, #704c00);
  }

  .stock-alert-summary.has-alert.stock-alert-out {
    background: var(--color-error-bg, #fff1f0);
    border-color: var(--color-error-border, #efb4b0);
    color: var(--color-error, #8d1914);
  }

  .stock-alert-summary .stock-alert-label {
    display: flex;
    align-items: center;
    gap: 7px;
    font-weight: 700;
  }

  .stock-alert-summary .stock-alert-state {
    display: block;
    margin-top: 4px;
    font-size: 12px;
    font-weight: 600;
  }

  .low-stock-summary:focus-visible {
    outline: 3px solid var(--primary-color);
    outline-offset: 2px;
  }

  @media (max-width:1220px) {
    .inventory-summary-grid {
      grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .inv-grid {
      grid-template-columns: 1fr;
    }
  }

  @media (max-width:600px) {
    .page-header {
      align-items: stretch;
      flex-direction: column;
    }

    .page-header-actions {
      justify-content: flex-start;
    }

    .inventory-summary-grid {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .inventory-summary-grid>.card,
    .inventory-summary-grid>button {
      min-height: 94px;
    }
  }

  @media (max-width:560px) {
    .activity-date-filter {
      width: 100%;
    }

    .activity-date-filter input[type="date"] {
      width: 100%;
    }
  }

  /* ---- Recent Activity ---- */
  .activity-card .card-body {
    padding: 0;
  }

  .activity-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    padding: 12px 16px;
    border-bottom: 1px solid var(--border-color);
  }

  .activity-chip {
    border: 1px solid var(--border-color);
    background: transparent;
    color: var(--text-muted);
    font: inherit;
    font-size: 12px;
    font-weight: 600;
    padding: 4px 12px;
    border-radius: 999px;
    cursor: pointer;
    transition: all var(--transition-fast);
  }

  .activity-chip:hover {
    color: var(--text-color);
    border-color: var(--text-muted);
  }

  .activity-chip.active {
    background: var(--primary-color);
    border-color: var(--primary-color);
    color: #fff;
  }

  .activity-scroll {
    max-height: 560px;
    overflow-y: auto;
  }

  .activity-day {
    position: sticky;
    top: 0;
    z-index: 1;
    background: var(--surface-raised);
    padding: 6px 16px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--text-muted);
    border-bottom: 1px solid var(--border-color);
  }

  [data-log-day][hidden] {
    display: none;
  }

  .log-row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 16px;
    border-bottom: 1px solid var(--border-color);
  }

  .log-row[hidden] {
    display: none;
  }

  .log-icon {
    flex: 0 0 34px;
    height: 34px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    font-size: 14px;
  }

  .log-type-restock .log-icon {
    background: #e6f4ea;
    color: #1e7a3d;
  }

  .log-type-waste .log-icon {
    background: #fdecea;
    color: #b3261e;
  }

  .log-type-correction .log-icon {
    background: #fff4e0;
    color: #b26a00;
  }

  .log-type-order .log-icon {
    background: #e8f0fe;
    color: #1a56c4;
  }

  .log-type-cost_update .log-icon {
    background: #f1eafe;
    color: #6941c6;
  }

  .log-main {
    flex: 1;
    min-width: 0;
  }

  .log-name {
    font-weight: 600;
    font-size: 13.5px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  .log-meta {
    font-size: 12px;
    color: var(--text-muted);
    margin-top: 2px;
  }

  .log-product-meta {
    overflow-wrap: anywhere;
    line-height: 1.4;
  }

  .log-product-list {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    margin-top: 7px;
  }

  .log-product-label {
    margin-right: 2px;
    color: var(--text-muted);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .06em;
    text-transform: uppercase;
  }

  .log-product-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    max-width: 100%;
    padding: 4px 9px;
    border: 1px solid var(--border-color);
    border-radius: 999px;
    background: var(--primary-subtle);
    color: var(--text-color);
    font-size: 11.5px;
    line-height: 1.25;
  }

  .log-product-chip strong {
    color: var(--primary-color);
    font-size: 11px;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
  }

  .log-product-name {
    min-width: 0;
    overflow-wrap: anywhere;
  }

  .log-order-summary-meta {
    margin-top: 6px;
  }

  .log-qty {
    flex: 0 0 auto;
    text-align: right;
    font-weight: 700;
    font-size: 13.5px;
    font-variant-numeric: tabular-nums;
  }

  .log-change-pos {
    color: #1e7a3d;
  }

  .log-change-neg {
    color: #b3261e;
  }

  /* Order groups */
  .log-order {
    border-bottom: 1px solid var(--border-color);
  }

  .log-order[hidden] {
    display: none;
  }

  .log-order>summary {
    list-style: none;
    cursor: pointer;
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 12px 16px;
  }

  .log-order>summary .log-icon {
    margin-top: 1px;
  }

  .log-order>summary .log-chevron {
    margin-top: 5px;
  }

  .log-order>summary::-webkit-details-marker {
    display: none;
  }

  .log-order>summary:hover {
    background: var(--surface-raised);
  }

  .log-chevron {
    color: var(--text-muted);
    font-size: 11px;
    transition: transform var(--transition-fast);
  }

  .log-order[open] .log-chevron {
    transform: rotate(90deg);
  }

  .log-order-lines {
    padding: 0 16px 10px 62px;
  }

  .log-line {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    gap: 12px;
    padding: 6px 0;
    font-size: 13px;
    border-top: 1px dashed var(--border-color);
  }

  .log-line:first-child {
    border-top: none;
  }

  .log-line-name {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .activity-empty {
    padding: 28px 16px;
    text-align: center;
    color: var(--text-muted);
    font-size: 13.5px;
  }

  .activity-empty[hidden] {
    display: none;
  }

  .activity-more {
    padding: 12px 16px;
    border-top: 1px solid var(--border-color);
    text-align: center;
  }

  .inv-item-link {
    background: none;
    border: none;
    padding: 0;
    font: inherit;
    font-weight: 600;
    color: var(--text-color);
    cursor: pointer;
    text-align: left;
    text-decoration: underline;
    text-decoration-color: transparent;
    transition: text-decoration-color var(--transition-fast), color var(--transition-fast);
  }

  .inv-item-link:hover {
    color: var(--primary-color);
    text-decoration-color: var(--primary-color);
  }

  /* Stock list: keep the familiar desktop table, with clearer hierarchy and
     compact, tappable item cards on narrow screens. */
  .inventory-list-card {
    overflow: hidden;
  }

  .inventory-list-toolbar {
    padding: var(--space-4);
    border-bottom: 1px solid var(--border-color);
    display: flex;
    align-items: end;
    gap: var(--space-3);
    flex-wrap: wrap;
  }

  .inventory-table {
    width: 100%;
    min-width: 800px;
    table-layout: fixed;
  }

  .inventory-table th:nth-child(1) {
    width: 25%;
  }

  .inventory-table th:nth-child(2) {
    width: 22%;
  }

  .inventory-table th:nth-child(3) {
    width: 17%;
    padding-right: 22px;
  }

  .inventory-table th:nth-child(4) {
    width: 15%;
    padding-left: 22px;
  }

  .inventory-table th:nth-child(3),
  .inventory-table tbody td:nth-child(3),
  .inventory-table th:nth-child(4),
  .inventory-table tbody td:nth-child(4) {
    text-align: center;
  }

  .inventory-table th:nth-child(5) {
    width: 21%;
  }

  .inventory-table th {
    padding-top: 14px;
    padding-bottom: 14px;
  }

  .inventory-table tbody tr[data-inventory-row] td {
    padding: 11px 12px;
    vertical-align: middle;
  }

  .inventory-table tbody tr[data-inventory-row]:hover td {
    background: #f7f8fa;
  }

  .inventory-table tbody tr.inventory-row-attention td {
    background: #fff8f5;
  }

  .inventory-table tbody tr.inventory-row-attention:hover td {
    background: #fff1eb;
  }

  .inventory-item-name {
    display: block;
    font-size: .92rem;
    font-weight: 700;
    line-height: 1.35;
  }

  .inventory-item-category {
    display: inline-flex;
    width: fit-content;
    max-width: 100%;
    margin-top: 6px;
    white-space: nowrap;
  }

  .inventory-item-meta {
    display: grid;
    justify-items: start;
    gap: 5px;
    width: max-content;
    max-width: 100%;
    margin-top: 7px;
    padding: 7px 9px;
    border: 1px solid #dce9e1;
    border-radius: 9px;
    background: #f5faf6;
    color: #355b46;
    font-size: .74rem;
    line-height: 1.35;
  }

  .inventory-addon-label {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    flex: 0 0 auto;
    padding: 4px 7px;
    border: 1px solid #d7e9dc;
    border-radius: 999px;
    background: #e9f5ec;
    color: #23734b;
    font-size: .68rem;
    font-weight: 750;
    white-space: nowrap;
  }

  .inventory-addon-details {
    display: flex;
    align-items: baseline;
    flex-wrap: wrap;
    min-width: 0;
    gap: 2px 8px;
  }

  .inventory-addon-name {
    overflow-wrap: anywhere;
    font-weight: 750;
    color: var(--text-color);
  }

  .inventory-addon-amount {
    color: var(--text-muted);
    white-space: nowrap;
  }

  .inventory-item-meta.is-paused {
    border-color: #f0d8b2;
    background: #fffaf1;
  }

  .inventory-item-meta.is-paused .inventory-addon-label {
    border-color: #f0d8b2;
    background: #fff1d4;
    color: #8a5b10;
  }

  .inventory-stock-value {
    font-size: .94rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
  }

  .inventory-stock-meta {
    color: var(--text-muted);
    font-size: .74rem;
    line-height: 1.35;
    margin-top: 3px;
  }

  .inventory-stock-state {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: .68rem;
    line-height: 1;
    font-weight: 700;
    border-radius: 999px;
    padding: 5px 8px;
    margin-top: 5px;
    white-space: nowrap;
  }

  .inventory-stock-state.is-low {
    color: #9a5700;
    background: #fff0cc;
  }

  .inventory-stock-state.is-out {
    color: #a12622;
    background: #fde8e7;
  }

  .inventory-stock-state.is-healthy {
    color: #18734a;
    background: #e7f5ed;
  }

  .inventory-table .inventory-numeric {
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
  }

  .inventory-row-actions {
    display: grid;
    grid-template-columns: repeat(4, 34px);
    align-items: center;
    justify-content: end;
    gap: 6px;
  }

  .inventory-row-actions .btn {
    width: 34px;
    min-height: 34px;
    padding: 0;
    justify-content: center;
  }

  .inventory-row-actions form {
    display: inline-flex;
  }

  .details-summary {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
    margin-bottom: 18px;
  }

  .details-summary-item {
    background: var(--surface-raised);
    border-radius: var(--radius-md);
    padding: 10px 12px;
  }

  .details-summary-label {
    font-size: 0.7rem;
    color: var(--text-muted);
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    margin-bottom: 3px;
  }

  .details-summary-value {
    font-weight: 700;
    font-size: 0.95rem;
  }

  @media (max-width: 480px) {
    .details-summary {
      grid-template-columns: 1fr;
    }
  }

  @media (max-width: 760px) {
    .inventory-list-toolbar {
      align-items: stretch !important;
    }

    .inventory-list-toolbar>div {
      min-width: 100% !important;
    }

    .inventory-list-toolbar #inventory-result-count {
      padding-bottom: 0 !important;
    }

    .inventory-table {
      width: 100%;
      min-width: 0;
      table-layout: auto;
      border-collapse: separate;
      border-spacing: 0;
    }

    .inventory-table thead {
      display: none;
    }

    .inventory-table tbody {
      display: grid;
      gap: 10px;
      padding: 12px;
    }

    .inventory-table tbody tr[data-inventory-row] {
      display: grid;
      grid-template-columns: minmax(0, 1fr) auto;
      gap: 0 12px;
      border: 1px solid var(--border-color);
      border-radius: 12px;
      overflow: hidden;
      background: var(--surface-color);
      box-shadow: 0 2px 8px rgba(20, 27, 40, .04);
    }

    .inventory-table tbody tr[data-inventory-row].inventory-row-attention {
      border-color: #f2c1ad;
    }

    .inventory-table tbody tr[data-inventory-row] td {
      display: block;
      min-width: 0;
      padding: 10px 12px;
      border: 0;
      font-size: .82rem;
    }

    .inventory-table tbody tr[data-inventory-row] td::before {
      content: attr(data-label);
      display: block;
      margin-bottom: 4px;
      color: var(--text-muted);
      font-size: .65rem;
      font-weight: 700;
      letter-spacing: .06em;
      text-transform: uppercase;
    }

    .inventory-table tbody tr[data-inventory-row] td[data-label="Item"] {
      grid-column: 1 / -1;
      border-bottom: 1px solid var(--border-color);
      padding-top: 13px;
      padding-bottom: 12px;
    }

    .inventory-item-meta {
      width: 100%;
      max-width: 100%;
    }

    .inventory-table tbody tr[data-inventory-row] td[data-label="On Hand"] {
      grid-column: 1 / -1;
    }

    .inventory-table tbody tr[data-inventory-row] td[data-label="Actions"] {
      grid-column: 1 / -1;
      border-top: 1px solid var(--border-color);
      padding-top: 10px;
    }

    .inventory-table tbody tr[data-inventory-row] td[data-label="Actions"]::before {
      content: "Quick actions";
    }

    .inventory-row-actions {
      grid-template-columns: repeat(4, minmax(40px, 1fr));
    }

    .inventory-row-actions .btn {
      width: 100%;
      justify-content: center;
    }

    .inventory-table tbody tr#inventory-search-empty {
      display: block;
      padding: 12px;
    }

    .inventory-table tbody tr#inventory-search-empty[hidden] {
      display: none;
    }
  }

  /* Add-item modal: grouped setup steps and a scrollable form on smaller screens. */
  #add-item-modal {
    padding: 16px;
  }

  #edit-item-modal {
    padding: 16px;
    overscroll-behavior: contain;
  }

  #add-item-modal .add-item-modal {
    width: min(920px, 96vw);
    max-height: 92vh;
    display: flex;
    flex-direction: column;
    overflow: hidden;
  }

  #edit-item-modal .add-item-modal {
    width: min(920px, 96vw);
    max-height: 92vh;
    display: flex;
    flex-direction: column;
    overflow: hidden;
  }

  #edit-item-modal .edit-item-form {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    min-height: 0;
    overflow: hidden;
  }

  #add-item-modal .add-item-modal-header,
  #edit-item-modal .add-item-modal-header,
  #add-item-modal .add-item-modal-footer {
    flex: 0 0 auto;
  }

  #edit-item-modal .add-item-modal-footer {
    flex: 0 0 auto;
  }

  #add-item-modal .add-item-modal-header {
    align-items: flex-start;
  }

  #edit-item-modal .add-item-modal-header {
    align-items: flex-start;
  }

  .add-item-modal-subtitle {
    margin-top: 4px;
    color: var(--text-muted);
    font-size: .82rem;
  }

  #add-item-modal .add-item-modal-body {
    min-height: 0;
    overflow-y: auto;
    padding: 20px 24px;
  }

  #edit-item-modal .add-item-modal-body {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    touch-action: pan-y;
    padding: 20px 24px;
  }

  .add-item-guidance {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px 14px;
    margin-bottom: 18px;
    border: 1px solid var(--border-color);
    border-radius: 10px;
    background: var(--surface-raised);
    color: var(--text-secondary);
    font-size: .82rem;
    line-height: 1.5;
  }

  .add-item-guidance>i {
    margin-top: 2px;
    color: var(--primary-color);
  }

  .add-item-section {
    padding: 18px 0;
    border-top: 1px solid var(--border-color);
  }

  .add-item-section-heading {
    display: flex;
    align-items: center;
    gap: 11px;
    margin-bottom: 15px;
  }

  .add-item-step {
    display: grid;
    place-items: center;
    width: 30px;
    height: 30px;
    flex: 0 0 30px;
    border-radius: 50%;
    background: var(--surface-raised);
    color: var(--primary-color);
    font-size: .82rem;
    font-weight: 800;
  }

  .add-item-section-heading h3 {
    margin: 0;
    font-size: .96rem;
  }

  .add-item-section-heading p {
    margin: 3px 0 0;
    color: var(--text-muted);
    font-size: .78rem;
  }

  .add-item-fields {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 16px;
  }

  .add-item-fields .form-group {
    min-width: 0;
  }

  .add-item-factor-field {
    grid-column: 1 / -1;
  }

  .add-item-unit-input {
    display: flex;
    align-items: stretch;
  }

  .add-item-unit-input input {
    min-width: 0;
    border-radius: var(--radius-md, 8px) 0 0 var(--radius-md, 8px);
  }

  .add-item-unit-input span {
    display: grid;
    place-items: center;
    min-width: 62px;
    padding: 0 10px;
    border: 1px solid var(--border-color);
    border-left: 0;
    border-radius: 0 var(--radius-md, 8px) var(--radius-md, 8px) 0;
    background: var(--surface-muted, #f5f5f5);
    color: var(--text-secondary);
    font-size: .82rem;
    font-weight: 650;
  }

  .add-item-toggle {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 12px 14px;
    border: 1px solid var(--border-color);
    border-radius: 10px;
    background: var(--surface-raised);
    cursor: pointer;
  }

  .add-item-toggle input {
    margin-top: 3px;
    accent-color: var(--primary-color);
  }

  .add-item-toggle strong,
  .add-item-toggle small {
    display: block;
  }

  .add-item-toggle strong {
    font-size: .84rem;
  }

  .add-item-toggle small {
    margin-top: 3px;
    color: var(--text-muted);
    font-size: .75rem;
  }

  .add-item-batches {
    margin-top: 15px;
  }

  .opening-batches-list {
    display: grid;
    gap: 9px;
  }

  .opening-batch-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) 40px;
    align-items: end;
    gap: 10px;
    padding: 12px;
    border: 1px solid var(--border-color);
    border-radius: 10px;
    background: var(--surface-color);
  }

  .opening-batch-row .form-group {
    margin-bottom: 0;
  }

  .opening-batch-remove {
    min-height: 40px;
  }

  .add-opening-batch {
    margin-top: 10px;
  }

  .add-item-batch-hint {
    display: block;
    margin-top: 8px;
    line-height: 1.45;
  }

  .add-item-stock-bottom {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0 14px;
    margin-top: 15px;
  }

  .add-item-stock-preview {
    display: flex;
    align-items: center;
    min-height: 42px;
    background: var(--surface-muted, #f5f5f5);
    font-weight: 700;
  }

  .add-item-addon-section {
    padding-bottom: 4px;
  }

  .add-addon-fields {
    display: none;
    margin-top: 13px;
    padding: 14px;
    border: 1px solid var(--border-color);
    border-radius: 10px;
    background: var(--surface-color);
  }

  .add-addon-hint {
    margin: 0 0 12px;
    font-size: .78rem;
    line-height: 1.45;
  }

  #add-item-modal .add-item-modal-footer {
    justify-content: space-between;
    gap: 10px;
    border-top: 1px solid var(--border-color);
  }

  #edit-item-modal .add-item-modal-footer {
    justify-content: space-between;
    gap: 10px;
    border-top: 1px solid var(--border-color);
  }

  @media(max-width:640px) {
    #add-item-modal {
      padding: 8px;
    }

    #edit-item-modal {
      padding: 8px;
      overscroll-behavior: contain;
    }

    #add-item-modal .add-item-modal {
      width: 100%;
      max-height: 96vh;
    }

    #edit-item-modal .add-item-modal {
      width: 100%;
      max-height: 96vh;
    }

    #add-item-modal .add-item-modal-body {
      padding: 14px;
    }

    #edit-item-modal .add-item-modal-body {
      padding: 14px;
    }

    .add-item-fields,
    .add-item-stock-bottom {
      grid-template-columns: 1fr;
    }

    .add-item-factor-field {
      grid-column: auto;
    }

    .opening-batch-row {
      grid-template-columns: minmax(0, 1fr) 40px;
    }

    .opening-batch-row>div {
      grid-column: 1;
    }

    .opening-batch-row>div:nth-child(2) {
      grid-row: 2;
    }

    .opening-batch-remove {
      grid-column: 2;
      grid-row: 1 / span 2;
    }

    #add-item-modal .add-item-modal-footer {
      flex-direction: column-reverse;
    }

    #add-item-modal .add-item-modal-footer .btn {
      width: 100%;
      justify-content: center;
    }

    #edit-item-modal .add-item-modal-footer {
      flex-direction: column-reverse;
    }

    #edit-item-modal .add-item-modal-footer .btn {
      width: 100%;
      justify-content: center;
    }
  }
</style>

<div class="page-header">
  <div>
    <div class="page-header-title">Inventory</div>
    <div class="page-header-sub"><?= count($items) ?> item<?= count($items) !== 1 ? 's' : '' ?> tracked</div>
  </div>
  <div class="page-header-actions">
    <a href="<?= APP_URL ?>/admin/inventory-report.php" class="btn btn-ghost"><i class="fa-solid fa-file-invoice"></i> Inventory Report</a>
    <a href="<?= APP_URL ?>/admin/inventory-categories.php" class="btn btn-ghost"><i class="fa-solid fa-tags"></i> Manage Categories</a>
    <button class="btn btn-primary" onclick="openAddItemModal()"><i class="fa-solid fa-plus"></i> Add Item</button>
  </div>
</div>
<?php showFlash('global'); ?>

<div class="inventory-summary-grid">
  <div class="card">
    <div class="card-body">
      <div class="text-muted"><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i> Total Items</div><strong style="font-size:22px"><?= count($items) ?></strong>
    </div>
  </div>
  <button type="button" class="card low-stock-summary stock-alert-summary stock-alert-low <?= $lowStockCount > 0 ? 'has-alert' : '' ?>" onclick="openStockAlertModal('low')" aria-label="View <?= $lowStockCount ?> low-stock items"><span class="card-body" style="display:block"><span class="stock-alert-label"><?php if ($lowStockCount > 0): ?><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><?php endif; ?>Low Stock</span><strong style="display:block;font-size:22px"><?= $lowStockCount ?></strong><span class="stock-alert-state"><?= $lowStockCount > 0 ? 'Needs attention · View items' : 'All clear' ?></span></span></button>
  <button type="button" class="card low-stock-summary stock-alert-summary stock-alert-out <?= $outOfStockCount > 0 ? 'has-alert' : '' ?>" onclick="openStockAlertModal('out')" aria-label="View <?= $outOfStockCount ?> out-of-stock items"><span class="card-body" style="display:block"><span class="stock-alert-label"><?php if ($outOfStockCount > 0): ?><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><?php endif; ?>Out of Stock</span><strong style="display:block;font-size:22px"><?= $outOfStockCount ?></strong><span class="stock-alert-state"><?= $outOfStockCount > 0 ? 'Needs attention · View items' : 'All clear' ?></span></span></button>
  <div class="card">
    <div class="card-body">
      <div class="text-muted"><i class="fa-solid fa-calendar-xmark" aria-hidden="true"></i> Expired Batches</div><strong style="font-size:22px"><?= $expiredBatchCount ?></strong>
    </div>
  </div>
  <div class="card">
    <div class="card-body">
      <div class="text-muted"><i class="fa-solid fa-peso-sign" aria-hidden="true"></i> On-hand Value</div><strong style="font-size:22px"><?= e(peso($inventoryValue)) ?></strong>
    </div>
  </div>
</div>

<div class="inv-grid">
  <div class="inventory-main-column">
    <div class="card inventory-list-card">
      <div class="inventory-list-toolbar">
        <div style="flex:1;min-width:min(100%,240px)">
          <label class="form-label" for="inventory-search">Search stock items</label>
          <div style="position:relative">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true" style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--text-muted)"></i>
            <input class="form-control" id="inventory-search" type="search" placeholder="Search name, category, or unit…" style="padding-left:36px" autocomplete="off">
          </div>
        </div>
        <div style="min-width:190px">
          <label class="form-label" for="inventory-category-filter">Category</label>
          <select class="form-control" id="inventory-category-filter">
            <option value="">All categories</option>
            <?php foreach ($inventoryCategories as $category): ?>
              <option value="<?= e(mb_strtolower($category['name'])) ?>"><?= e($category['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div style="min-width:180px"><label class="form-label" for="inventory-active-filter">Add-on status</label><select class="form-control" id="inventory-active-filter">
            <option value="">All items</option>
            <option value="active">Active add-ons</option>
            <option value="inactive">Inactive add-ons</option>
            <option value="regular">Regular stock items</option>
          </select></div>
        <div style="min-width:220px"><label class="form-label" for="inventory-sort">Sort by</label><select class="form-control" id="inventory-sort">
            <option value="name-asc">Product/name A–Z</option>
            <option value="name-desc">Product/name Z–A</option>
            <option value="stock-asc">Stock lowest first</option>
            <option value="stock-desc">Stock highest first</option>
            <option value="expiration-asc">Nearest expiration</option>
            <option value="added-desc">Recently added</option>
            <option value="updated-desc">Recently updated</option>
            <option value="sold-desc">Best-selling add-ons</option>
          </select></div>
        <span id="inventory-result-count" class="text-muted" aria-live="polite" style="font-size:.82rem;padding-bottom:9px"><?= count($items) ?> item<?= count($items) === 1 ? '' : 's' ?></span>
      </div>
      <div style="overflow-x:auto">
        <table class="data-table inventory-table">
          <thead>
            <tr>
              <th>Item</th>
              <th>On Hand</th>
              <th>Reorder Level</th>
              <th>Cost/Unit</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($items)): ?>
              <tr>
                <td colspan="5" style="text-align:center;padding:30px;color:var(--text-muted)">No inventory items yet.</td>
              </tr>
              <?php else: foreach ($items as $it):
                $isOutOfStock = (float)$it['available_quantity'] <= 0;
                $low = !$isOutOfStock && (float)$it['available_quantity'] <= (float)$it['reorder_level'];
                $needsAttention = $low || $isOutOfStock;
              ?>
                <tr data-inventory-row class="<?= $needsAttention ? 'inventory-row-attention' : '' ?>" data-inventory-low="<?= $low ? '1' : '0' ?>" data-inventory-stock="<?= $isOutOfStock ? 'out' : ($low ? 'low' : 'healthy') ?>" data-inventory-addon-status="<?= e($it['addon']['addon_status'] ?? 'regular') ?>" data-inventory-name="<?= e(mb_strtolower($it['name'] . ' ' . ($it['category'] ?? 'Other') . ' ' . $it['unit'])) ?>" data-inventory-category="<?= e(mb_strtolower($it['category'] ?? 'Other')) ?>" data-inventory-quantity="<?= (float)$it['available_quantity'] ?>" data-inventory-added="<?= (int)$it['id'] ?>" data-inventory-updated="<?= (int)strtotime((string)($it['updated_at'] ?? '')) ?>" data-inventory-expiration="<?= !empty($nearestExpirationRows[$it['id']]) ? (int)strtotime((string)$nearestExpirationRows[$it['id']]) : 9999999999 ?>" data-inventory-sold="<?= (float)($it['addon']['addon_units_sold'] ?? 0) ?>">
                  <td data-label="Item">
                    <button type="button" class="inv-item-link inventory-item-name" onclick='openDetailsModal(<?= json_encode($it, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>, <?= json_encode($historyByItem[$it['id']] ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
                      <?= e($it['name']) ?>
                    </button>
                    <span class="badge badge-ready inventory-item-category"><?= e($it['category'] ?? 'Other') ?></span>
                    <?php if (!empty($it['addon'])): $addonActive = $it['addon']['addon_status'] === 'active'; ?><div class="inventory-item-meta <?= $addonActive ? '' : 'is-paused' ?>"><span class="inventory-addon-label"><i class="fa-solid <?= $addonActive ? 'fa-circle-plus' : 'fa-circle-pause' ?>" aria-hidden="true"></i><?= $addonActive ? 'Active add-on' : 'Paused add-on' ?></span><span class="inventory-addon-details"><strong class="inventory-addon-name"><?= e($it['addon']['addon_name']) ?></strong><span class="inventory-addon-amount">Default: <?= e(inventoryQuantityDisplay($it['addon']['default_quantity'])) ?> <?= e($it['addon']['measurement_unit']) ?></span></span></div><?php endif; ?>
                  </td>
                  <td data-label="On Hand">
                    <div class="inventory-stock-value"><?= inventoryQuantityDisplay($it['quantity_on_hand']) ?> <?= e($it['unit']) ?> on hand</div>
                    <div class="inventory-stock-meta">
                      <?= inventoryQuantityDisplay(max(0, (float) $it['available_quantity'])) ?> <?= e($it['unit']) ?> available<?php if ((float) $it['reserved_quantity'] > 0): ?> · <?= inventoryQuantityDisplay($it['reserved_quantity']) ?> <?= e($it['unit']) ?> reserved<?php endif; ?>
                    </div>
                    <?php if ($isOutOfStock): ?><span class="inventory-stock-state is-out"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> Out of stock</span><?php elseif ($low): ?><span class="inventory-stock-state is-low"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> Low stock</span><?php else: ?><span class="inventory-stock-state is-healthy"><i class="fa-solid fa-check" aria-hidden="true"></i> In stock</span><?php endif; ?>
                  </td>
                  <td class="inventory-numeric" data-label="Reorder Level"><?= inventoryQuantityDisplay($it['reorder_level']) ?> <?= e($it['unit']) ?></td>
                  <td class="inventory-numeric" data-label="Cost / Unit"><?= peso($it['cost_per_unit']) ?></td>
                  <td data-label="Actions">
                    <div class="inventory-row-actions">
                      <button type="button" class="btn btn-sm btn-outline" title="View details" aria-label="View details for <?= e($it['name']) ?>" onclick='openDetailsModal(<?= json_encode($it, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>, <?= json_encode($historyByItem[$it['id']] ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                      <button type="button" class="btn btn-sm btn-outline" title="Adjust stock" aria-label="Adjust stock for <?= e($it['name']) ?>" onclick='openAdjustModal(<?= json_encode($it, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i></button>
                      <button type="button" class="btn btn-sm btn-outline" title="Edit Item" aria-label="Edit <?= e($it['name']) ?>" data-edit-item="<?= base64_encode(json_encode($it, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>
                      <form method="POST" style="display:inline" data-confirm-message="Archive this inventory item? Products using it and its add-ons will be hidden to protect stock accuracy. You can restore them later." data-confirm-title="Archive inventory item?" data-confirm-button="Archive item" data-confirm-icon="fa-box-archive" data-confirm-icon-color="warning" data-confirm-danger="true">
                        <?= csrfField() ?>
                        <input type="hidden" name="archive_item" value="1">
                        <input type="hidden" name="item_id" value="<?= $it['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-danger" title="Archive item" aria-label="Archive <?= e($it['name']) ?>"><i class="fa-solid fa-box-archive" aria-hidden="true"></i></button>
                      </form>
                    </div>
                  </td>
                </tr>
            <?php endforeach;
            endif; ?>
            <?php if (!empty($items)): ?>
              <tr id="inventory-search-empty" hidden>
                <td colspan="5" style="text-align:center;padding:24px;color:var(--text-muted)">No stock items match your search and category filters.</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <aside class="inventory-side-column">
    <?php if ($expirationAlerts): ?><div class="card">
        <div class="card-header">
          <div class="card-title">Expiration Alerts</div><span class="badge badge-cancelled"><?= count($expirationAlerts) ?></span>
        </div>
        <div class="card-body expiration-alert-list" style="padding-top:0">
          <div style="display:grid;gap:8px"><?php foreach ($expirationAlerts as $batch): ?><div style="display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-bottom:1px solid var(--border-color)">
                <div><strong><?= e($batch['name']) ?></strong>
                  <div class="text-muted" style="font-size:12px">Batch <?= (int)$batch['batch_number'] ?> · <?= inventoryQuantityDisplay($batch['remaining_quantity']) ?> <?= e($batch['unit']) ?></div>
                </div>
                <div style="text-align:right;white-space:nowrap;color:var(--text-secondary)"><?= (int)$batch['days_left'] ?>d · <?= e(date('M j', strtotime($batch['expires_at']))) ?></div>
              </div><?php endforeach; ?></div>
        </div>
      </div><?php endif; ?>

    <!-- Recent Activity -->
    <div class="card activity-card" id="recent-activity">
      <div class="card-header">
        <div class="card-title">Stock Activity</div>
        <form method="GET" class="activity-date-filter" aria-label="Choose activity date">
          <div class="form-group"><label class="form-label" for="activity-date" style="font-size:12px">Activity date</label><input class="form-control" type="date" name="activity_date" id="activity-date" value="<?= e($activityDate) ?>" onchange="this.form.submit()" aria-label="Show stock activity for date"></div>
          <?php if ($activityDate !== date('Y-m-d')): ?><a class="btn btn-sm btn-ghost" href="?activity_date=<?= e(date('Y-m-d')) ?>#recent-activity">Today</a><?php endif; ?>
        </form>
      </div>

      <div class="activity-filters" role="group" aria-label="Filter activity">
        <button type="button" class="activity-chip active" data-log-filter="all">All</button>
        <button type="button" class="activity-chip" data-log-filter="restock">Restock</button>
        <button type="button" class="activity-chip" data-log-filter="waste">Waste</button>
        <button type="button" class="activity-chip" data-log-filter="correction">Correction</button>
        <button type="button" class="activity-chip" data-log-filter="cost_update">Cost changes</button>
        <button type="button" class="activity-chip" data-log-filter="order">Orders</button>
      </div>

      <div class="card-body">
        <?php if (empty($recentLog)): ?>
          <div class="activity-empty">No stock activity on <?= e($activityDate === date('Y-m-d') ? 'today' : date('M j, Y', strtotime($activityDate))) ?>.</div>
        <?php else: ?>
          <div class="activity-scroll">
            <?php foreach ($logGroups as $dayLabel => $entries): ?>
              <div data-log-day>
                <div class="activity-day"><?= e($dayLabel) ?></div>
                <?php foreach ($entries as $entry): ?>
                  <?php if ($entry['kind'] === 'order'):
                    $lines = $entry['lines'];
                    $count = count($lines);
                  ?>
                    <details class="log-order log-type-order" data-log-entry data-log-type="order"
                      title="<?= e(date('M j, Y g:i A', strtotime($entry['time']))) ?>">
                      <summary>
                        <div class="log-icon"><i class="fa-solid fa-receipt"></i></div>
                        <div class="log-main">
                          <div class="log-name">Order <?= e($entry['order_number']) ?></div>
                          <?php if (!empty($entry['products'])): ?>
                            <div class="log-product-list" aria-label="Products in order">
                              <span class="log-product-label">Sold</span>
                              <?php foreach ($entry['products'] as $orderedProduct): ?>
                                <span class="log-product-chip"><strong><?= inventoryQuantityDisplay($orderedProduct['product_quantity']) ?>×</strong><span class="log-product-name"><?= e($orderedProduct['product_name']) ?></span></span>
                              <?php endforeach; ?>
                            </div>
                          <?php else: ?>
                            <div class="log-meta log-product-meta">Product details unavailable</div>
                          <?php endif; ?>
                          <div class="log-meta log-order-summary-meta"><?= $count ?> ingredient deduction<?= $count !== 1 ? ' entries' : ' entry' ?> · <?= date('g:i A', strtotime($entry['time'])) ?></div>
                        </div>
                        <i class="fa-solid fa-chevron-right log-chevron" aria-hidden="true"></i>
                      </summary>
                      <div class="log-order-lines">
                        <?php foreach ($lines as $line): ?>
                          <div class="log-line">
                            <span class="log-line-name"><?= e($line['item_name']) ?></span>
                            <?= logQtyHtml($line) ?>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    </details>

                  <?php else:
                    $log = $entry['log'];
                    $type = in_array($log['reason'], ['restock', 'waste', 'correction', 'cost_update'], true) ? $log['reason'] : 'order';
                    $meta = $activityMeta[$type];
                    $detail = $meta['label'];
                    if ($type === 'order') $detail = ['order_deduction' => 'Order deduction', 'order_reversal' => 'Order reversal', 'sale' => 'Order deduction'][(string) $log['reason']] ?? ucfirst(str_replace('_', ' ', (string) $log['reason']));
                  ?>
                    <div class="log-row log-type-<?= $type ?>" data-log-entry data-log-type="<?= $type ?>"
                      title="<?= e(date('M j, Y g:i A', strtotime($log['created_at']))) ?>">
                      <div class="log-icon"><i class="fa-solid <?= $meta['icon'] ?>"></i></div>
                      <div class="log-main">
                        <div class="log-name"><?= e($log['item_name']) ?></div>
                        <div class="log-meta"><?= e($detail) ?> · <?= date('g:i A', strtotime($log['created_at'])) ?></div>
                      </div>
                      <?php if ($type === 'cost_update'): ?>
                        <div class="log-qty" style="white-space:nowrap">₱<?= number_format((float) ($log['unit_cost_snapshot'] ?? 0), 2) ?> / unit</div>
                      <?php else: ?>
                        <?= logQtyHtml($log) ?>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                <?php endforeach; ?>
              </div>
            <?php endforeach; ?>
            <div class="activity-empty" id="activity-filter-empty" hidden>No activity of this type yet.</div>
          </div>
          <div class="activity-more" id="activity-more-wrap" hidden>
            <button type="button" class="btn btn-sm btn-ghost" id="activity-more-btn"></button>
          </div>
        <?php endif; ?>
      </div>
    </div>
    <?php if ($recentWasteItems): ?>
      <div class="card recent-waste-card">
        <div class="card-header">
          <div>
            <div class="card-title">Recent Disposal Activity · 7 Days</div>
            <div class="text-muted" style="font-size:12px;margin-top:4px">Latest recorded waste and expiration entries</div>
          </div>
        </div>
        <div class="card-body recent-waste-list">
          <?php foreach ($recentWasteItems as $waste): $reasonLabel = $recentWasteReasonLabels[$waste['waste_reason']] ?? ucfirst(str_replace('_', ' ', $waste['waste_reason'])); ?>
            <div class="recent-waste-row">
              <div class="recent-waste-meta"><strong><?= e($waste['name']) ?></strong><small><?= $waste['batch_number'] ? 'Batch ' . (int)$waste['batch_number'] : 'Batch not recorded' ?> · <?= e($reasonLabel) ?> · <?= e(date('M j, g:i A', strtotime($waste['created_at']))) ?></small></div><span><?= inventoryQuantityDisplay($waste['quantity']) ?> <?= e($waste['unit_snapshot']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </aside>
</div>

<div class="modal-overlay hidden" id="low-stock-modal" role="presentation" onclick="if(event.target===this)closeLowStockModal()">
  <section class="modal" role="dialog" aria-modal="true" aria-labelledby="low-stock-modal-title" style="width:min(760px,96vw)">
    <div class="modal-header">
      <div class="modal-title" id="low-stock-modal-title"><i class="fa-solid fa-triangle-exclamation" style="color:var(--status-cancelled)"></i> Low Stock Items</div>
      <button type="button" class="modal-close" onclick="closeLowStockModal()" aria-label="Close low-stock items"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="modal-body">
      <p class="text-muted" id="stock-alert-description" style="margin:0 0 14px"><?= $lowStockCount ?> item<?= $lowStockCount === 1 ? '' : 's' ?> <?= $lowStockCount === 1 ? 'is' : 'are' ?> at or below the reorder level.</p>
      <div style="overflow-x:auto">
        <table class="data-table">
          <thead>
            <tr>
              <th>Item</th>
              <th class="num">Available</th>
              <th class="num">Reorder Level</th>
              <th>Status</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr id="stock-alert-empty" hidden>
              <td colspan="5" style="text-align:center;padding:24px;color:var(--text-muted)">No items to show.</td>
            </tr>
            <?php foreach ($stockAlertItems as $lowItem): $isOut = (float)$lowItem['available_quantity'] <= 0; ?>
              <tr data-stock-alert-row data-stock-alert-out="<?= $isOut ? '1' : '0' ?>">
                <td><strong><?= e($lowItem['name']) ?></strong>
                  <div class="text-muted" style="font-size:12px"><?= e($lowItem['category'] ?? 'Other') ?></div>
                </td>
                <td class="num"><?= inventoryQuantityDisplay(max(0, (float)$lowItem['available_quantity'])) ?> <?= e($lowItem['unit']) ?></td>
                <td class="num"><?= inventoryQuantityDisplay($lowItem['reorder_level']) ?> <?= e($lowItem['unit']) ?></td>
                <td><span class="badge badge-<?= $isOut ? 'cancelled' : 'pending' ?>"><?= $isOut ? 'Out of stock' : 'Low stock' ?></span></td>
                <td><button type="button" class="btn btn-sm btn-outline" onclick="closeLowStockModal();openAdjustModal(<?= e(json_encode($lowItem, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>)">Restock</button></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-primary" onclick="closeLowStockModal()">Done</button></div>
  </section>
</div>

<!-- Add Item modal -->
<div class="modal-overlay hidden" id="add-item-modal">
  <section class="modal add-item-modal" role="dialog" aria-modal="true" aria-labelledby="add-item-modal-title">
    <div class="modal-header add-item-modal-header">
      <div>
        <div class="modal-title" id="add-item-modal-title">Add Inventory Item</div>
        <div class="add-item-modal-subtitle">Set up the item, stock units, and starting batches.</div>
      </div>
      <button type="button" class="modal-close" onclick="closeAddItemModal()" aria-label="Close add inventory item"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="modal-body add-item-modal-body">
      <div class="add-item-guidance"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Adding several ingredients? Save each item, then click <strong>Done</strong> when finished.</span></div>
      <section class="add-item-section" aria-labelledby="add-item-details-heading">
        <div class="add-item-section-heading"><span class="add-item-step">1</span>
          <div>
            <h3 id="add-item-details-heading">Item details</h3>
            <p>Choose a name, category, and stock units.</p>
          </div>
        </div>
        <div class="add-item-fields">
          <div class="form-group"><label class="form-label" for="new-item-name">Item name *</label><input type="text" id="new-item-name" class="form-control" required placeholder="e.g. Fresh Milk"></div>
          <div class="form-group"><label class="form-label" for="new-item-category">Category</label><select id="new-item-category" class="form-control"><?php foreach ($inventoryCategories as $categoryOption): ?><option value="<?= e($categoryOption['name']) ?>"><?= e($categoryOption['name']) ?></option><?php endforeach; ?></select></div>
          <div class="form-group"><label class="form-label" for="new-item-unit">Stock unit *</label><input type="text" id="new-item-unit" class="form-control" required placeholder="g, kg, ml, L, pcs" oninput="updateStartingStockPreview()"><small class="text-muted">How you count stock and recipe usage.</small></div>
          <div class="form-group"><label class="form-label" for="new-item-purchase-unit">Purchase unit (optional)</label><input type="text" id="new-item-purchase-unit" class="form-control" placeholder="bottle, carton, bag, or L" oninput="updateStartingStockPreview()"><small class="text-muted">What you buy it as. Leave blank if it is the same as the stock unit.</small></div>
          <div class="form-group add-item-factor-field"><label class="form-label" for="new-item-purchase-factor">Stock units in one purchase unit</label>
            <div class="add-item-unit-input"><input type="number" min="0.001" step="0.001" id="new-item-purchase-factor" class="form-control" value="1" oninput="limitInventoryDecimalPlaces(this, 3);updateStartingStockPreview()" onblur="normalizeThreeDecimalInput(this);updateStartingStockPreview()"><span id="new-item-stock-unit-suffix" aria-hidden="true">unit</span></div><small class="text-muted">Example: one bottle contains 1 L, so enter 1. Up to 3 decimal places.</small>
          </div>
        </div>
      </section>
      <section class="add-item-section" aria-labelledby="add-item-stock-heading">
        <div class="add-item-section-heading"><span class="add-item-step">2</span>
          <div>
            <h3 id="add-item-stock-heading">Starting stock</h3>
            <p>Enter each batch separately when expiration dates differ.</p>
          </div>
        </div>
        <label class="add-item-toggle"><input type="checkbox" id="new-item-track-batches"><span><strong>Track expiration by batch</strong><small>Use this for stock that can expire.</small></span></label>
        <div class="form-group add-item-batches"><label class="form-label">Starting batches</label>
          <div id="opening-batches-list" class="opening-batches-list">
            <div class="opening-batch-row">
              <div><label class="form-label">Quantity (<span class="purchase-unit-plural">packages</span>)</label><input type="number" min="0" step="0.001" class="form-control opening-batch-quantity" value="0" oninput="limitInventoryDecimalPlaces(this,3);updateStartingStockPreview()" onblur="normalizeThreeDecimalInput(this);updateStartingStockPreview()"></div>
              <div><label class="form-label">Expiration date</label><input type="date" class="form-control opening-batch-expiry" onchange="updateStartingStockPreview()"></div><button type="button" class="btn btn-ghost opening-batch-remove" aria-label="Remove batch" title="Remove batch" onclick="removeOpeningBatchRow(this)" disabled><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </div>
          </div>
          <button type="button" class="btn btn-sm btn-ghost add-opening-batch" onclick="addOpeningBatchRow()"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add another expiration date</button>
          <small class="text-muted add-item-batch-hint">Add a row for each expiration date. Rows with the same date are combined. Enter a date for each positive quantity when expiration tracking is enabled.</small>
        </div>
        <div class="add-item-stock-bottom">
          <div class="form-group"><label class="form-label" for="new-item-stock-preview">Total starting stock</label>
            <div id="new-item-stock-preview" class="form-control add-item-stock-preview" aria-live="polite">0 stock units</div><small class="text-muted">Calculated after package conversion.</small>
          </div>
          <div class="form-group"><label class="form-label" for="new-item-reorder">Low-stock alert level</label><input type="number" min="0" step="0.001" id="new-item-reorder" class="form-control" value="0"></div>
          <div class="form-group"><label class="form-label" for="new-item-cost">Cost per stock unit (₱)</label><input type="number" min="0" step="0.01" id="new-item-cost" class="form-control" value="0" onkeydown="if(event.key==='Enter'){event.preventDefault();saveNewInventoryItem();}"></div>
        </div>
      </section>
      <section class="add-item-section add-item-addon-section" aria-labelledby="add-item-addon-heading">
        <label class="add-item-toggle"><input type="checkbox" id="new-item-is-addon" onchange="toggleAddonFields('new')"><span><strong id="add-item-addon-heading">Also offer as a customer add-on</strong><small>Configure the customer option and the stock it consumes.</small></span></label>
        <div id="new-addon-fields" class="add-addon-fields">
          <p class="text-muted add-addon-hint">Stock usage is per customer unit (for example, per pump). The default amount and customer unit are configured separately.</p>
          <div class="add-item-fields">
            <div class="form-group"><label class="form-label" for="new-addon-name">Add-on name</label><input type="text" id="new-addon-name" class="form-control" placeholder="e.g. Extra shot"></div>
            <div class="form-group"><label class="form-label" for="new-addon-price">Customer price (₱)</label><input type="number" min="0" step="0.50" id="new-addon-price" class="form-control" value="0"></div>
            <div class="form-group"><label class="form-label" for="new-addon-measure">Customer measurement unit</label><input type="text" id="new-addon-measure" class="form-control" placeholder="pump, shot, scoop, piece" maxlength="40"></div>
            <div class="form-group"><label class="form-label" for="new-addon-default-qty">Default amount</label><input type="number" min="0.001" step="0.001" id="new-addon-default-qty" class="form-control" value="1"></div>
            <div class="form-group"><label class="form-label" for="new-addon-description">Description</label><input type="text" id="new-addon-description" class="form-control" maxlength="500"></div>
            <div class="form-group"><label class="form-label" for="new-addon-qty">Stock used per customer unit</label><input type="number" min="0.001" step="0.001" id="new-addon-qty" class="form-control" value="0.010"><small class="text-muted">Measured in the recipe unit below, then converted into stock units.</small></div>
            <div class="form-group"><label class="form-label" for="new-addon-recipe-unit">Add-on recipe unit</label><input type="text" id="new-addon-recipe-unit" class="form-control" placeholder="Defaults to stock unit"></div>
          </div>
        </div>
      </section>
    </div>
    <div class="modal-footer add-item-modal-footer"><button type="button" class="btn btn-ghost" onclick="closeAddItemModal()">Done</button><button type="button" class="btn btn-primary" onclick="saveNewInventoryItem()"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save &amp; Add Another</button></div>
  </section>
</div>

<!-- Adjust Stock modal -->
<div class="modal-overlay hidden" id="adjust-modal">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title" id="adjust-modal-title">Adjust Stock</div>
      <button class="modal-close" onclick="closeAdjustModal()"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="adjust_item" value="1">
      <input type="hidden" name="item_id" id="adjust-item-id">
      <div class="modal-body">
        <div class="form-group">
          <label class="form-label">Reason</label>
          <select name="reason" id="adjust-reason" class="form-control" onchange="updateAdjustReasonFields()">
            <option value="restock">Restock (add)</option>
            <option value="correction">Correction (+/-)</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label" for="adjust-amount" id="adjust-amount-label">Quantity to add</label>
          <input type="number" step="0.001" name="amount" id="adjust-amount" class="form-control" required oninput="limitInventoryDecimalPlaces(this, 3)" onblur="normalizeThreeDecimalInput(this)">
          <small class="form-hint" id="adjust-amount-hint">Enter the quantity using this item's stock unit.</small>
        </div>
        <div class="form-group" id="adjust-cost-wrap">
          <label class="form-label" for="adjust-restock-cost" id="adjust-restock-cost-label">Purchase cost per stock unit (₱)</label>
          <input type="number" min="0" step="0.01" name="restock_cost_per_unit" id="adjust-restock-cost" class="form-control" required>
          <small class="form-hint" id="adjust-restock-cost-hint">Enter the cost for one stock unit. This restock’s cost is saved in history and becomes the item’s current unit cost.</small>
        </div>
        <div class="form-group"><label class="form-label">Batch expiration <span style="font-weight:400;color:var(--text-muted)">(required for tracked stock-in)</span></label><input type="date" name="expires_at" id="adjust-expires-at" class="form-control"></div>
        <p style="font-size:12.5px;color:var(--text-muted)">Restock adds stock, and Correction respects the sign you enter. Use Waste &amp; Spoilage to record stock losses with a reason and batch history.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeAdjustModal()">Cancel</button>
        <button type="submit" class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit Item modal -->
<div class="modal-overlay hidden" id="edit-item-modal">
  <section class="modal add-item-modal" role="dialog" aria-modal="true" aria-labelledby="edit-item-modal-title">
    <div class="modal-header add-item-modal-header">
      <div>
        <div class="modal-title" id="edit-item-modal-title">Edit Inventory Item</div>
        <div class="add-item-modal-subtitle">Update item setup and stock usage. Use Adjust Stock to change quantities or add batches.</div>
      </div>
      <button type="button" class="modal-close" onclick="closeEditItemModal()" aria-label="Close edit inventory item"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <form method="POST" class="edit-item-form">
      <?= csrfField() ?>
      <input type="hidden" name="edit_item" value="1">
      <input type="hidden" name="item_id" id="edit-item-id">
      <div class="modal-body add-item-modal-body">
        <div class="add-item-guidance"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Changing the stock unit is restricted once the item is used in recipes or has stock history, because that could change how deductions are interpreted.</span></div>
        <section class="add-item-section" aria-labelledby="edit-item-details-heading">
          <div class="add-item-section-heading"><span class="add-item-step">1</span>
            <div>
              <h3 id="edit-item-details-heading">Item details</h3>
              <p>Keep the same stock units used in recipes and stock counts.</p>
            </div>
          </div>
          <div class="add-item-fields">
            <div class="form-group"><label class="form-label" for="edit-item-name">Item name *</label><input type="text" name="name" id="edit-item-name" class="form-control" maxlength="120" required></div>
            <div class="form-group"><label class="form-label" for="edit-item-category">Category</label><select name="category" id="edit-item-category" class="form-control"><?php foreach ($inventoryCategories as $categoryOption): ?><option value="<?= e($categoryOption['name']) ?>"><?= e($categoryOption['name']) ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label class="form-label" for="edit-item-unit">Stock unit *</label><input type="text" name="unit" id="edit-item-unit" class="form-control" maxlength="20" required><small class="text-muted">How you count stock and recipe usage. Changing it may be blocked if this item is already in use.</small></div>
            <div class="form-group"><label class="form-label" for="edit-item-purchase-unit">Purchase unit (optional)</label><input type="text" name="purchase_unit" id="edit-item-purchase-unit" class="form-control" maxlength="20" placeholder="bottle, carton, bag, or L"><small class="text-muted">What you buy it as. Leave blank if it is the same as the stock unit.</small></div>
            <div class="form-group add-item-factor-field"><label class="form-label" for="edit-item-purchase-factor">Stock units in one purchase unit</label>
              <div class="add-item-unit-input"><input type="number" name="purchase_to_stock_factor" id="edit-item-purchase-factor" class="form-control" min="0.001" max="1000000000" step="0.001" required oninput="limitInventoryDecimalPlaces(this, 3)" onblur="normalizeThreeDecimalInput(this)"><span id="edit-item-stock-unit-suffix" aria-hidden="true">unit</span></div><small class="text-muted">Example: one bottle contains 1 L, so enter 1. Up to 3 decimal places.</small>
            </div>
          </div>
        </section>
        <section class="add-item-section" aria-labelledby="edit-item-stock-heading">
          <div class="add-item-section-heading"><span class="add-item-step">2</span>
            <div>
              <h3 id="edit-item-stock-heading">Stock settings</h3>
              <p>Set the warning level and current cost used for stock valuation.</p>
            </div>
          </div>
          <label class="add-item-toggle"><input type="checkbox" name="batch_tracking_enabled" id="edit-item-track-batches" value="1"><span><strong>Track expiration by batch</strong><small>Use this for stock that can expire. New stock receipts need their own expiration date.</small></span></label>
          <div class="add-item-stock-bottom">
            <div class="form-group"><label class="form-label" for="edit-item-reorder">Low-stock alert level</label><input type="number" min="0" step="0.001" name="reorder_level" id="edit-item-reorder" class="form-control" oninput="limitInventoryDecimalPlaces(this, 3)" onblur="normalizeThreeDecimalInput(this)"></div>
            <div class="form-group"><label class="form-label" for="edit-item-cost">Cost per stock unit (₱)</label><input type="number" min="0" step="0.01" name="cost_per_unit" id="edit-item-cost" class="form-control"></div>
          </div>
        </section>
        <section class="add-item-section add-item-addon-section" aria-labelledby="edit-item-addon-heading">
          <label class="add-item-toggle"><input type="checkbox" name="is_addon" id="edit-item-is-addon" value="1" onchange="toggleAddonFields('edit')"><span><strong id="edit-item-addon-heading">Also offer as a customer add-on</strong><small>Configure the customer option and the inventory it consumes.</small></span></label>
          <div id="edit-addon-fields" class="add-addon-fields">
            <p class="text-muted add-addon-hint">Stock usage is recorded per customer unit (for example, per pump). The customer measurement and the stock amount are set separately.</p>
            <div class="add-item-fields">
              <div class="form-group"><label class="form-label" for="edit-addon-name">Add-on name</label><input type="text" name="addon_name" id="edit-addon-name" class="form-control" placeholder="e.g. Extra shot"></div>
              <div class="form-group"><label class="form-label" for="edit-addon-price">Customer price (₱)</label><input type="number" min="0" step="0.50" name="addon_price" id="edit-addon-price" class="form-control" value="0"></div>
              <div class="form-group"><label class="form-label" for="edit-addon-measure">Customer measurement unit</label><input type="text" name="addon_measurement_unit" id="edit-addon-measure" class="form-control" placeholder="pump, shot, scoop, piece" maxlength="40"></div>
              <div class="form-group"><label class="form-label" for="edit-addon-default-qty">Default amount</label><input type="number" min="0.001" step="0.001" name="addon_default_quantity" id="edit-addon-default-qty" class="form-control" value="1" oninput="limitInventoryDecimalPlaces(this, 3)" onblur="normalizeThreeDecimalInput(this)"></div>
              <div class="form-group"><label class="form-label" for="edit-addon-description">Add-on description</label><input type="text" name="addon_description" id="edit-addon-description" class="form-control" maxlength="500"></div>
              <div class="form-group"><label class="form-label" for="edit-addon-qty">Stock used per customer unit</label><input type="number" min="0.001" step="0.001" name="addon_quantity_per_unit" id="edit-addon-qty" class="form-control" value="0.010" oninput="limitInventoryDecimalPlaces(this, 3)" onblur="normalizeThreeDecimalInput(this)"><small class="text-muted">Measured in the recipe unit below, then converted into stock units.</small></div>
              <div class="form-group"><label class="form-label" for="edit-addon-recipe-unit">Add-on recipe unit</label><input type="text" name="addon_recipe_unit" id="edit-addon-recipe-unit" class="form-control" placeholder="Defaults to stock unit" maxlength="20"></div>
            </div>
          </div>
        </section>
      </div>
      <div class="modal-footer add-item-modal-footer"><button type="button" class="btn btn-ghost" onclick="closeEditItemModal()">Cancel</button><button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save Changes</button></div>
    </form>
  </section>
</div>

<!-- Item Details modal (item 4) -->
<div class="modal-overlay hidden" id="details-modal">
  <div class="modal" style="width:760px">
    <div class="modal-header">
      <div class="modal-title" id="details-modal-title">Item Details</div>
      <button class="modal-close" onclick="closeDetailsModal()"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="modal-body">
      <div class="details-summary">
        <div class="details-summary-item">
          <div class="details-summary-label">Current Stock</div>
          <div class="details-summary-value" id="details-stock">—</div>
        </div>
        <div class="details-summary-item">
          <div class="details-summary-label">Reorder Level</div>
          <div class="details-summary-value" id="details-reorder">—</div>
        </div>
        <div class="details-summary-item">
          <div class="details-summary-label">Cost / Unit</div>
          <div class="details-summary-value" id="details-cost">—</div>
        </div>
      </div>
      <div style="font-weight:700;margin:12px 0 4px">Batch Expiration</div>
      <div class="text-muted" style="font-size:12px;margin-bottom:10px">Remaining stock is grouped by expiration date. Matching dates appear together with their total quantity.</div>
      <div style="overflow-x:auto;margin-bottom:16px">
        <table class="data-table">
          <thead>
            <tr>
              <th>Expiration Date</th>
              <th class="num">Remaining Quantity</th>
            </tr>
          </thead>
          <tbody id="details-batches-body"></tbody>
        </table>
      </div>
      <div style="font-weight:700;margin-bottom:4px">Stock and Cost History</div>
      <div class="text-muted" style="font-size:12px;margin-bottom:10px">Sales deductions are totaled by date. Their unit cost is a quantity-weighted daily average.</div>
      <div style="overflow-x:auto">
        <table class="data-table" id="details-history-table">
          <thead>
            <tr>
              <th>Date</th>
              <th>Activity</th>
              <th class="num">Quantity Change</th>
              <th class="num">Cost / Unit</th>
            </tr>
          </thead>
          <tbody id="details-history-body"></tbody>
        </table>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-ghost" onclick="closeDetailsModal()">Close</button>
    </div>
  </div>
</div>

<script>
  let inventoryItemsAddedThisSession = false;

  document.addEventListener('click', function(event) {
    const editButton = event.target.closest('[data-edit-item]');
    if (!editButton) return;
    try {
      const payloadBytes = Uint8Array.from(atob(editButton.dataset.editItem), character => character.charCodeAt(0));
      const item = JSON.parse(new TextDecoder().decode(payloadBytes));
      openEditItemModal(item);
    } catch (error) {
      console.error('Could not open the inventory item editor:', error);
      showToast('Could not open item editor: ' + (error?.message || 'unexpected error'), 'error');
    }
  });

  const inventorySearch = document.getElementById('inventory-search');
  const inventoryCategoryFilter = document.getElementById('inventory-category-filter');
  const inventoryActiveFilter = document.getElementById('inventory-active-filter');
  const inventorySort = document.getElementById('inventory-sort');
  const inventoryRows = Array.from(document.querySelectorAll('[data-inventory-row]'));
  const inventorySearchEmpty = document.getElementById('inventory-search-empty');
  const inventoryResultCount = document.getElementById('inventory-result-count');
  let onlyLowStock = false;

  function filterInventoryRows() {
    const query = inventorySearch.value.trim().toLocaleLowerCase();
    const category = inventoryCategoryFilter.value;
    const stockStatus = '';
    const addonStatus = inventoryActiveFilter.value;
    const sortMode = inventorySort.value;
    const parent = inventoryRows[0]?.parentElement;
    inventoryRows.sort((a, b) => {
      if (sortMode === 'name-desc') return b.dataset.inventoryName.localeCompare(a.dataset.inventoryName);
      if (sortMode === 'stock-asc') return Number(a.dataset.inventoryQuantity) - Number(b.dataset.inventoryQuantity);
      if (sortMode === 'stock-desc') return Number(b.dataset.inventoryQuantity) - Number(a.dataset.inventoryQuantity);
      if (sortMode === 'expiration-asc') return Number(a.dataset.inventoryExpiration) - Number(b.dataset.inventoryExpiration);
      if (sortMode === 'added-desc') return Number(b.dataset.inventoryAdded) - Number(a.dataset.inventoryAdded);
      if (sortMode === 'updated-desc') return Number(b.dataset.inventoryUpdated) - Number(a.dataset.inventoryUpdated);
      if (sortMode === 'sold-desc') return Number(b.dataset.inventorySold) - Number(a.dataset.inventorySold);
      return a.dataset.inventoryName.localeCompare(b.dataset.inventoryName);
    });
    inventoryRows.forEach(row => parent?.appendChild(row));
    let visible = 0;
    inventoryRows.forEach(row => {
      const matches = row.dataset.inventoryName.includes(query) &&
        (!category || row.dataset.inventoryCategory === category) &&
        (!addonStatus || row.dataset.inventoryAddonStatus === addonStatus) &&
        (!onlyLowStock || row.dataset.inventoryLow === '1');
      row.hidden = !matches;
      if (matches) visible++;
    });
    if (inventorySearchEmpty) inventorySearchEmpty.hidden = !(query || category || stockStatus || addonStatus || onlyLowStock) || visible > 0;
    if (inventoryResultCount) inventoryResultCount.textContent = query || category || stockStatus || addonStatus || onlyLowStock ?
      `${visible} of ${inventoryRows.length} items match` :
      `${inventoryRows.length} item${inventoryRows.length === 1 ? '' : 's'}`;
  }

  inventorySearch.addEventListener('input', filterInventoryRows);
  inventoryCategoryFilter.addEventListener('change', filterInventoryRows);
  inventoryActiveFilter.addEventListener('change', filterInventoryRows);
  inventorySort.addEventListener('change', filterInventoryRows);

  // ---- Recent Activity: type filter + "Show more" paging ----
  const logRows = Array.from(document.querySelectorAll('[data-log-entry]'));
  const logDays = Array.from(document.querySelectorAll('[data-log-day]'));
  const logMoreWrap = document.getElementById('activity-more-wrap');
  const logMoreBtn = document.getElementById('activity-more-btn');
  const logFilterEmpty = document.getElementById('activity-filter-empty');
  const LOG_PAGE_SIZE = 12;
  let logType = 'all';
  let logLimit = LOG_PAGE_SIZE;

  function renderActivity() {
    let matched = 0,
      shown = 0;
    logRows.forEach(row => {
      const ok = logType === 'all' || row.dataset.logType === logType;
      if (ok) matched++;
      const visible = ok && shown < logLimit;
      if (visible) shown++;
      row.hidden = !visible;
    });
    logDays.forEach(day => {
      day.hidden = !day.querySelector('[data-log-entry]:not([hidden])');
    });
    if (logFilterEmpty) logFilterEmpty.hidden = matched > 0;
    if (logMoreWrap) {
      logMoreWrap.hidden = matched <= shown;
      logMoreBtn.textContent = `Show more (${matched - shown})`;
    }
  }

  document.querySelectorAll('[data-log-filter]').forEach(btn => {
    btn.addEventListener('click', () => {
      logType = btn.dataset.logFilter;
      logLimit = LOG_PAGE_SIZE;
      document.querySelectorAll('[data-log-filter]').forEach(b => b.classList.toggle('active', b === btn));
      renderActivity();
    });
  });
  if (logMoreBtn) logMoreBtn.addEventListener('click', () => {
    logLimit += LOG_PAGE_SIZE;
    renderActivity();
  });
  if (logRows.length) renderActivity();

  // ---- Modals ----
  function openStockAlertModal(mode) {
    const modal = document.getElementById('low-stock-modal');
    const rows = [...modal.querySelectorAll('[data-stock-alert-row]')];
    let visibleCount = 0;
    rows.forEach(row => {
      row.hidden = mode === 'out' ?
        row.dataset.stockAlertOut !== '1' :
        row.dataset.stockAlertOut === '1';
      if (!row.hidden) visibleCount++;
    });
    document.getElementById('low-stock-modal-title').textContent = mode === 'out' ? 'Out of Stock Items' : 'Low Stock Items';
    document.getElementById('stock-alert-description').textContent = mode === 'out' ?
      visibleCount + (visibleCount === 1 ? ' item has no available stock.' : ' items have no available stock.') :
      visibleCount + (visibleCount === 1 ? ' item is' : ' items are') + ' at or below the reorder level.';
    document.getElementById('stock-alert-empty').hidden = visibleCount > 0;
    modal.classList.remove('hidden');
    modal.querySelector('.modal-close').focus();
  }

  function closeLowStockModal() {
    document.getElementById('low-stock-modal').classList.add('hidden');
  }

  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !document.getElementById('low-stock-modal').classList.contains('hidden')) closeLowStockModal();
  });

  function formatInventoryQuantity(value) {
    const quantity = Number(value);
    if (!Number.isFinite(quantity)) return '0';
    return new Intl.NumberFormat(undefined, {
      maximumFractionDigits: 3
    }).format(quantity);
  }

  function normalizeThreeDecimalInput(input) {
    const value = Number(input.value);
    if (input.value !== '' && Number.isFinite(value)) input.value = String(Math.round(value * 1000) / 1000);
  }

  function limitInventoryDecimalPlaces(input, places) {
    const value = input.value;
    if (!value) return;
    if (/[eE]/.test(value)) {
      const numericValue = Number(value);
      if (Number.isFinite(numericValue)) input.value = String(Math.round(numericValue * 1000) / 1000);
      return;
    }
    const decimalIndex = value.indexOf('.');
    if (decimalIndex < 0) return;
    const whole = value.slice(0, decimalIndex) || '0';
    const enteredFraction = value.slice(decimalIndex + 1).replace(/\D/g, '');
    if (enteredFraction.length <= places) return;
    const fraction = enteredFraction.slice(0, places);
    input.value = `${whole}.${fraction}`;
  }

  function updateStartingStockPreview() {
    const stockUnit = document.getElementById('new-item-unit').value.trim() || 'stock unit';
    const packageUnit = document.getElementById('new-item-purchase-unit').value.trim();
    const packageSingular = packageUnit || 'package';
    const packagePlural = /(?:ch|sh|s|x|z)$/i.test(packageSingular) ? `${packageSingular}es` : `${packageSingular}s`;
    document.getElementById('new-item-stock-unit-suffix').textContent = stockUnit === 'stock unit' ? 'unit' : stockUnit;
    document.querySelectorAll('.purchase-unit-singular').forEach(label => label.textContent = packageSingular);
    document.querySelectorAll('.purchase-unit-plural').forEach(label => label.textContent = packagePlural);
    const stockUnitsPerPackage = Math.round(Number(document.getElementById('new-item-purchase-factor').value || 0) * 1000) / 1000;
    const rows = [...document.querySelectorAll('#opening-batches-list .opening-batch-row')];
    const batchesByExpiration = new Map();
    let total = 0;
    rows.forEach(row => {
      const packageCount = Math.round(Number(row.querySelector('.opening-batch-quantity').value || 0) * 1000) / 1000;
      if (packageCount <= 0) return;
      const quantity = Math.round(packageCount * stockUnitsPerPackage * 1000) / 1000;
      const expiration = row.querySelector('.opening-batch-expiry').value || 'no-expiration';
      batchesByExpiration.set(expiration, (batchesByExpiration.get(expiration) || 0) + quantity);
      total += quantity;
    });
    total = Math.round(total * 1000) / 1000;
    const format = value => Number.isFinite(value) ? formatInventoryQuantity(value) : '—';
    const batchCount = batchesByExpiration.size;
    document.getElementById('new-item-stock-preview').textContent = `${format(total)} ${stockUnit} in ${batchCount} batch${batchCount === 1 ? '' : 'es'}`;
    syncOpeningBatchRemoveButtons();
  }

  function addOpeningBatchRow() {
    const list = document.getElementById('opening-batches-list');
    const row = list.querySelector('.opening-batch-row').cloneNode(true);
    row.querySelector('.opening-batch-quantity').value = '0';
    row.querySelector('.opening-batch-expiry').value = '';
    row.querySelector('.opening-batch-remove').disabled = false;
    list.appendChild(row);
    updateStartingStockPreview();
  }

  function removeOpeningBatchRow(button) {
    const list = document.getElementById('opening-batches-list');
    const rows = list.querySelectorAll('.opening-batch-row');
    if (rows.length <= 1) {
      rows[0].querySelector('.opening-batch-quantity').value = '0';
      rows[0].querySelector('.opening-batch-expiry').value = '';
    } else {
      button.closest('.opening-batch-row').remove();
    }
    updateStartingStockPreview();
  }

  function syncOpeningBatchRemoveButtons() {
    const rows = [...document.querySelectorAll('#opening-batches-list .opening-batch-row')];
    rows.forEach(row => {
      row.querySelector('.opening-batch-remove').disabled = rows.length === 1;
    });
  }

  function resetOpeningBatchRows() {
    const list = document.getElementById('opening-batches-list');
    const rows = [...list.querySelectorAll('.opening-batch-row')];
    rows.slice(1).forEach(row => row.remove());
    const first = list.querySelector('.opening-batch-row');
    first.querySelector('.opening-batch-quantity').value = '0';
    first.querySelector('.opening-batch-expiry').value = '';
    syncOpeningBatchRemoveButtons();
  }

  function collectOpeningBatches() {
    return [...document.querySelectorAll('#opening-batches-list .opening-batch-row')].map(row => ({
      purchase_quantity: Math.round(Number(row.querySelector('.opening-batch-quantity').value || 0) * 1000) / 1000,
      expires_at: row.querySelector('.opening-batch-expiry').value
    }));
  }

  function openAddItemModal() {
    inventoryItemsAddedThisSession = false;
    ['new-item-name', 'new-item-unit', 'new-item-purchase-unit'].forEach(id => document.getElementById(id).value = '');
    document.getElementById('new-item-purchase-factor').value = '1';
    document.getElementById('new-item-track-batches').checked = false;
    document.getElementById('new-item-category').value = <?= json_encode((string)($inventoryCategories[0]['name'] ?? '')) ?>;
    ['new-item-reorder', 'new-item-cost'].forEach(id => document.getElementById(id).value = '0');
    resetOpeningBatchRows();
    updateStartingStockPreview();
    document.getElementById('new-item-is-addon').checked = false;
    document.getElementById('new-addon-name').value = '';
    document.getElementById('new-addon-price').value = '0';
    document.getElementById('new-addon-qty').value = '0.010';
    document.getElementById('new-addon-recipe-unit').value = '';
    document.getElementById('new-addon-measure').value = '';
    document.getElementById('new-addon-default-qty').value = '1';
    document.getElementById('new-addon-description').value = '';
    toggleAddonFields('new');
    document.getElementById('add-item-modal').classList.remove('hidden');
  }

  function closeAddItemModal() {
    document.getElementById('add-item-modal').classList.add('hidden');
    // At least one item was saved while this was open — reload so the
    // table (and the Adjust/Edit/Archive buttons' embedded item data)
    // reflects what was just added.
    if (inventoryItemsAddedThisSession) location.reload();
  }

  function saveNewInventoryItem() {
    const name = document.getElementById('new-item-name').value.trim();
    const unit = document.getElementById('new-item-unit').value.trim();
    const purchaseFactor = Math.round(Number(document.getElementById('new-item-purchase-factor').value || 0) * 1000) / 1000;
    const openingBatches = collectOpeningBatches();
    const trackBatches = document.getElementById('new-item-track-batches').checked;

    if (!name || !unit) {
      showToast('Name and unit are required', 'warning');
      return;
    }
    if (!Number.isFinite(purchaseFactor) || purchaseFactor <= 0) {
      showToast('Enter a positive stock-unit conversion.', 'warning');
      return;
    }
    if (trackBatches && openingBatches.some(batch => batch.purchase_quantity > 0 && !batch.expires_at)) {
      showToast('Enter an expiration date for every starting stock batch.', 'warning');
      return;
    }

    const formData = new FormData();
    formData.append('name', name);
    formData.append('category', document.getElementById('new-item-category').value);
    formData.append('unit', unit);
    formData.append('purchase_unit', document.getElementById('new-item-purchase-unit').value.trim() || unit);
    formData.append('purchase_to_stock_factor', document.getElementById('new-item-purchase-factor').value || 1);
    formData.append('batch_tracking_enabled', document.getElementById('new-item-track-batches').checked ? '1' : '0');
    formData.append('opening_batches', JSON.stringify(openingBatches));
    formData.append('reorder_level', document.getElementById('new-item-reorder').value || 0);
    formData.append('cost_per_unit', document.getElementById('new-item-cost').value || 0);
    formData.append('is_addon', document.getElementById('new-item-is-addon').checked ? '1' : '0');
    formData.append('addon_name', document.getElementById('new-addon-name').value.trim());
    formData.append('addon_price', document.getElementById('new-addon-price').value || 0);
    formData.append('addon_quantity_per_unit', document.getElementById('new-addon-qty').value || 0);
    formData.append('addon_recipe_unit', document.getElementById('new-addon-recipe-unit').value.trim() || unit);
    formData.append('addon_measurement_unit', document.getElementById('new-addon-measure').value.trim());
    formData.append('addon_default_quantity', document.getElementById('new-addon-default-qty').value || 0);
    formData.append('addon_description', document.getElementById('new-addon-description').value.trim());
    formData.append('csrf_token', '<?= csrfToken() ?>');

    fetch('<?= APP_URL ?>/api/save_inventory_item.php', {
        method: 'POST',
        body: formData
      })
      .then(r => r.json())
      .then(data => {
        if (data.success) {
          inventoryItemsAddedThisSession = true;
          showToast('"' + name + '" added — add another or click Done');
          ['new-item-name', 'new-item-unit', 'new-item-purchase-unit'].forEach(id => document.getElementById(id).value = '');
          document.getElementById('new-item-purchase-factor').value = '1';
          document.getElementById('new-item-track-batches').checked = false;
          document.getElementById('new-item-category').value = <?= json_encode((string)($inventoryCategories[0]['name'] ?? '')) ?>;
          ['new-item-reorder', 'new-item-cost'].forEach(id => document.getElementById(id).value = '0');
          resetOpeningBatchRows();
          updateStartingStockPreview();
          document.getElementById('new-item-is-addon').checked = false;
          document.getElementById('new-addon-name').value = '';
          document.getElementById('new-addon-price').value = '0';
          document.getElementById('new-addon-qty').value = '0.010';
          document.getElementById('new-addon-recipe-unit').value = '';
          toggleAddonFields('new');
          document.getElementById('new-item-name').focus();
        } else {
          showToast('Failed to save: ' + (data.error || 'Unknown error'), 'error');
        }
      })
      .catch(err => {
        console.error('Save failed:', err);
        showToast('Failed to save item', 'error');
      });
  }

  function openDetailsModal(item, itemHistory) {
    document.getElementById('details-modal-title').textContent = item.name;
    document.getElementById('details-stock').textContent = formatInventoryQuantity(item.quantity_on_hand) + ' ' + item.unit;
    document.getElementById('details-reorder').textContent = formatInventoryQuantity(item.reorder_level) + ' ' + item.unit;
    document.getElementById('details-cost').textContent = '₱' + parseFloat(item.cost_per_unit).toFixed(2);

    const batchBody = document.getElementById('details-batches-body');
    batchBody.replaceChildren();
    const batches = Array.isArray(item.batches) ? item.batches : [];
    if (!batches.length) {
      const tr = document.createElement('tr');
      const td = document.createElement('td');
      td.colSpan = 2;
      td.className = 'text-muted';
      td.style.textAlign = 'center';
      td.style.padding = '16px';
      td.textContent = 'No stock batches currently have a remaining quantity.';
      tr.appendChild(td);
      batchBody.appendChild(tr);
    } else {
      batches.forEach(batch => {
        const tr = document.createElement('tr');
        const expirationCell = document.createElement('td');
        expirationCell.textContent = batch.expires_at ?
          new Date(`${batch.expires_at}T00:00:00`).toLocaleDateString(undefined, {
            year: 'numeric',
            month: 'short',
            day: 'numeric'
          }) :
          'No expiration date';
        const quantityCell = document.createElement('td');
        quantityCell.className = 'num';
        quantityCell.textContent = `${formatInventoryQuantity(batch.remaining_quantity)} ${item.unit}`;
        tr.append(expirationCell, quantityCell);
        batchBody.appendChild(tr);
      });
    }

    const body = document.getElementById('details-history-body');
    body.innerHTML = '';
    if (!itemHistory || itemHistory.length === 0) {
      body.innerHTML = '<tr><td colspan="4" style="text-align:center;padding:20px;color:var(--text-muted)">No stock or cost history yet.</td></tr>';
    } else {
      itemHistory.forEach(entry => {
        const tr = document.createElement('tr');
        const labels = {
          restock: 'Restock',
          waste: 'Waste',
          correction: 'Correction',
          sale_daily: 'Total deductions',
          sale: 'Order deduction',
          order_deduction: 'Order deduction',
          order_reversal: 'Order reversal',
          cost_update: 'Cost updated'
        };
        const activity = labels[entry.reason] || entry.reason;
        const qty = Number(entry.change);
        const change = entry.reason === 'cost_update' ? '—' : `${qty > 0 ? '+' : ''}${formatInventoryQuantity(qty)} ${item.unit}`;
        const cost = entry.cost === null ? 'Not recorded' : `₱${Number(entry.cost).toFixed(2)}`;
        const balance = entry.previous_stock === null || entry.new_stock === null ? '' : ` · ${formatInventoryQuantity(entry.previous_stock)} → ${formatInventoryQuantity(entry.new_stock)} ${item.unit}`;
        tr.innerHTML = `<td>${escapeHtml(entry.date)}</td><td>${escapeHtml(activity + balance)}</td><td class="num">${escapeHtml(change)}</td><td class="num">${escapeHtml(cost)}</td>`;
        body.appendChild(tr);
      });
    }
    document.getElementById('details-modal').classList.remove('hidden');
  }

  function closeDetailsModal() {
    document.getElementById('details-modal').classList.add('hidden');
  }

  function openAdjustModal(item) {
    document.getElementById('adjust-modal-title').textContent = 'Adjust: ' + item.name;
    document.getElementById('adjust-item-id').value = item.id;
    const stockUnit = String(item.unit || 'stock unit');
    window.adjustStockUnit = stockUnit;
    document.getElementById('adjust-amount-label').textContent = `Quantity to add (${stockUnit})`;
    document.getElementById('adjust-amount-hint').textContent = `Enter the amount in ${stockUnit}, the same unit used for recipes and on-hand stock. Example: enter 2 for 2 ${stockUnit}.`;
    document.getElementById('adjust-restock-cost-label').textContent = `Purchase cost per ${stockUnit} (₱)`;
    document.getElementById('adjust-restock-cost-hint').textContent = `Enter the cost for one ${stockUnit}. The restock history saves this cost and updates the item's current unit cost.`;
    document.getElementById('adjust-reason').value = 'restock';
    document.getElementById('adjust-expires-at').value = '';
    document.getElementById('adjust-restock-cost').value = Number(item.cost_per_unit || 0).toFixed(2);
    document.getElementById('adjust-amount').value = '';
    updateAdjustReasonFields();
    document.getElementById('adjust-modal').classList.remove('hidden');
  }

  function updateAdjustReasonFields() {
    const isRestock = document.getElementById('adjust-reason').value === 'restock';
    const amount = document.getElementById('adjust-amount');
    const unit = window.adjustStockUnit || 'stock unit';
    amount.min = isRestock ? '0.001' : '';
    amount.placeholder = isRestock ? `Amount to add in ${unit}` : `Positive or negative amount in ${unit}`;
    document.getElementById('adjust-amount-label').textContent = isRestock ? `Quantity to add (${unit})` : `Stock change (+/- ${unit})`;
    document.getElementById('adjust-amount-hint').textContent = isRestock ?
      `Enter the amount in ${unit}, the same unit used for recipes and on-hand stock.` :
      `Enter a positive amount to increase stock or a negative amount to decrease it, in ${unit}.`;
    document.getElementById('adjust-cost-wrap').style.display = isRestock ? 'block' : 'none';
    document.getElementById('adjust-restock-cost').required = isRestock;
  }

  function closeAdjustModal() {
    document.getElementById('adjust-modal').classList.add('hidden');
  }

  function openEditItemModal(item) {
    document.getElementById('edit-item-id').value = item.id;
    document.getElementById('edit-item-name').value = item.name;
    document.getElementById('edit-item-category').value = item.category || <?= json_encode((string)($inventoryCategories[0]['name'] ?? '')) ?>;
    document.getElementById('edit-item-unit').value = item.unit;
    const purchaseUnit = (item.purchase_unit || '').trim();
    document.getElementById('edit-item-purchase-unit').value = purchaseUnit.toLocaleLowerCase() === String(item.unit).trim().toLocaleLowerCase() ? '' : purchaseUnit;
    document.getElementById('edit-item-purchase-factor').value = item.purchase_to_stock_factor || 1;
    document.getElementById('edit-item-stock-unit-suffix').textContent = item.unit || 'unit';
    document.getElementById('edit-item-track-batches').checked = Number(item.batch_tracking_enabled) === 1;
    document.getElementById('edit-item-reorder').value = item.reorder_level;
    document.getElementById('edit-item-cost').value = item.cost_per_unit;
    const addon = item.addon || null;
    document.getElementById('edit-item-is-addon').checked = !!addon && addon.addon_status === 'active';
    document.getElementById('edit-addon-name').value = addon ? addon.addon_name : item.name;
    document.getElementById('edit-addon-price').value = addon ? addon.addon_price : '0';
    document.getElementById('edit-addon-qty').value = addon ? addon.qty_per_unit : '0.010';
    document.getElementById('edit-addon-recipe-unit').value = addon ? (addon.recipe_unit || item.unit) : item.unit;
    document.getElementById('edit-addon-measure').value = addon ? addon.measurement_unit : 'serving';
    document.getElementById('edit-addon-default-qty').value = addon ? addon.default_quantity : '1';
    document.getElementById('edit-addon-description').value = addon ? (addon.addon_description || '') : '';
    ['edit-item-purchase-factor', 'edit-item-reorder', 'edit-addon-qty', 'edit-addon-default-qty'].forEach(id => {
      normalizeThreeDecimalInput(document.getElementById(id));
    });
    toggleAddonFields('edit');
    document.getElementById('edit-item-modal').classList.remove('hidden');
  }

  function toggleAddonFields(prefix) {
    const checked = document.getElementById(prefix + '-item-is-addon').checked;
    document.getElementById(prefix + '-addon-fields').style.display = checked ? 'block' : 'none';
  }

  function closeEditItemModal() {
    document.getElementById('edit-item-modal').classList.add('hidden');
  }

  ['add-item-modal', 'adjust-modal', 'edit-item-modal', 'details-modal'].forEach(id => {
    document.getElementById(id).addEventListener('click', function(e) {
      if (e.target === this) this.classList.add('hidden');
    });
  });
</script>

<?php layoutFooter(); ?>