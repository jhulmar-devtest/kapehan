<?php
require_once __DIR__ . '/../../config/init.php';
require_once __DIR__ . '/../../includes/inventory.php';
requireRole(ROLE_ADMIN, ROLE_CASHIER);
$db = Database::getInstance();
try {
  inventoryProcessExpiredBatches($db);
} catch (Throwable $e) {
  error_log('Waste page could not process expired batches: ' . $e->getMessage());
}
$reasons = ['damaged' => 'Damaged', 'spilled' => 'Spilled', 'preparation_error' => 'Preparation Error', 'spoiled' => 'Spoiled', 'other' => 'Other'];
$legacyReasonLabels = ['expired' => 'Expired', 'quality_issue' => 'Quality Issue'];
function wasteQuantityDisplay(float|int|string $value): string
{
  $quantity = round((float)$value, 3);
  if ($quantity == 0.0) $quantity = 0.0;
  return rtrim(rtrim(number_format($quantity, 3, '.', ','), '0'), '.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['record_waste'])) {
  verifyCsrf();
  $itemId = (int)($_POST['inventory_item_id'] ?? 0);
  $batchId = (int)($_POST['batch_id'] ?? 0);
  $quantityMode = (string)($_POST['quantity_mode'] ?? 'remove');
  $quantityRaw = $_POST['quantity'] ?? null;
  $reason = (string)($_POST['waste_reason'] ?? '');
  $description = sanitizeString($_POST['description'] ?? '', 500);
  $requestKey = trim((string)($_POST['request_key'] ?? ''));
  if (!preg_match('/^[a-f0-9-]{36}$/i', $requestKey) || $itemId < 1 || $batchId < 1 || !in_array($quantityMode, ['remove', 'remaining'], true) || !is_scalar($quantityRaw) || !preg_match('/^-?\d+(?:\.\d{1,3})?$/', (string)$quantityRaw) || !is_numeric($quantityRaw) || !is_finite((float)$quantityRaw) || !isset($reasons[$reason])) {
    flash('global', 'Choose an item and batch, enter a valid quantity with up to three decimal places, and select a waste reason.', 'error');
    redirect(APP_URL . '/admin/inventory-waste.php');
  }
  $enteredQuantity = round((float)$quantityRaw, 3);
  $quantity = 0.0;
  try {
    $db->beginTransaction();
    $duplicate = $db->prepare('SELECT id FROM inventory_waste_records WHERE request_key=? FOR UPDATE');
    $duplicate->execute([$requestKey]);
    if ($duplicate->fetchColumn()) {
      $db->commit();
      flash('global', 'This waste submission was already saved; stock was not deducted twice.', 'warning');
      redirect(APP_URL . '/admin/inventory-waste.php');
    }
    $itemStmt = $db->prepare('SELECT id,name,unit,quantity_on_hand,cost_per_unit FROM inventory_items WHERE id=? AND archived_at IS NULL FOR UPDATE');
    $itemStmt->execute([$itemId]);
    $item = $itemStmt->fetch(PDO::FETCH_ASSOC);
    if (!$item) throw new RuntimeException('Choose an active inventory item.');
    $stock = inventoryStockSnapshot($db, [$itemId], true)[$itemId] ?? null;
    if (!$stock) throw new RuntimeException('Could not read this inventory item stock.');
    $chosenBatch = $batchId;
    $batchCheck = $db->prepare('SELECT id,remaining_quantity,purchase_cost_per_stock_unit FROM inventory_batches WHERE id=? AND inventory_item_id=? AND remaining_quantity>0 FOR UPDATE');
    $batchCheck->execute([$chosenBatch, $itemId]);
    $batch = $batchCheck->fetch(PDO::FETCH_ASSOC);
    if (!$batch) throw new RuntimeException('Choose a batch with remaining stock for this item.');
    $batchRemaining = (float)$batch['remaining_quantity'];
    if ($quantityMode === 'remaining') {
      if ($enteredQuantity < 0 || $enteredQuantity > $batchRemaining + 0.000001) throw new RuntimeException('Remaining quantity must be between 0 and ' . wasteQuantityDisplay($batchRemaining) . ' ' . $item['unit'] . '.');
      $quantity = round($batchRemaining - $enteredQuantity, 3);
    } else {
      if ($enteredQuantity <= 0) throw new RuntimeException('Waste quantity must be greater than zero.');
      $quantity = $enteredQuantity;
    }
    if ($quantity <= 0) throw new RuntimeException('The remaining quantity matches the batch stock, so there is no waste to record.');
    if ($quantity > (float)$item['quantity_on_hand'] - (float)$stock['reserved'] + 0.000001) throw new RuntimeException('Waste quantity exceeds stock not reserved for active orders.');
    if ($quantity > $batchRemaining + 0.000001) throw new RuntimeException('Waste quantity cannot exceed the selected batch stock of ' . wasteQuantityDisplay($batchRemaining) . ' ' . $item['unit'] . '.');
    $unitCost = (float)($batch['purchase_cost_per_stock_unit'] ?? $item['cost_per_unit']);
    $db->prepare('INSERT INTO inventory_waste_records (request_key,inventory_item_id,selected_batch_id,quantity,unit_snapshot,waste_reason,description,unit_cost_snapshot,estimated_loss,recorded_by_role,recorded_by_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
      ->execute([$requestKey, $itemId, $chosenBatch, $quantity, $item['unit'], $reason, $description ?: null, $unitCost, round($quantity * $unitCost, 2), ROLE_ADMIN, currentUserId()]);
    $wasteId = (int)$db->lastInsertId();
    inventoryConsumeBatches($db, $itemId, $quantity, 'waste', currentRole(), currentUserId(), null, (float)$item['quantity_on_hand'], $wasteId, $reason === 'expired', $chosenBatch);
    $db->commit();
    auditLog(currentRole(), currentUserId(), 'record_inventory_waste', 'inventory_waste_records', $wasteId);
    flash('global', 'Waste recorded. Stock and batch quantities were reduced and a movement was logged.', 'success');
  } catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('Record inventory waste failed: ' . $e->getMessage());
    flash('global', $e instanceof RuntimeException ? $e->getMessage() : 'Could not record waste. No stock was changed.', 'error');
  }
  redirect(APP_URL . '/admin/inventory-waste.php');
}

$items = $db->query('SELECT id,name,unit,quantity_on_hand FROM inventory_items WHERE archived_at IS NULL ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
$batches = $db->query("SELECT b.id,b.inventory_item_id,b.batch_code,(SELECT COUNT(*) FROM inventory_batches b2 WHERE b2.inventory_item_id=b.inventory_item_id AND b2.id<=b.id) AS batch_number,b.remaining_quantity,b.expires_at,i.unit FROM inventory_batches b JOIN inventory_items i ON i.id=b.inventory_item_id WHERE b.remaining_quantity>0 AND b.status IN ('active','expired') ORDER BY i.name,b.expires_at IS NULL,b.expires_at,b.id")->fetchAll(PDO::FETCH_ASSOC);
$from = trim((string)($_GET['from'] ?? ''));
$to = trim((string)($_GET['to'] ?? ''));
$reasonFilter = (string)($_GET['reason'] ?? '');
$where = [];
$params = [];
if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
  $where[] = 'w.created_at>=?';
  $params[] = $from . ' 00:00:00';
}
if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
  $where[] = 'w.created_at<=?';
  $params[] = $to . ' 23:59:59';
}
if (isset($reasons[$reasonFilter])) {
  $where[] = 'w.waste_reason=?';
  $params[] = $reasonFilter;
} elseif ($reasonFilter === 'expired') {
  $where[] = "w.waste_reason='expired'";
}
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$expiredWhere = ['b.remaining_quantity>0', 'b.expires_at<=CURDATE()', 'i.archived_at IS NULL'];
$expiredParams = [];
if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
  $expiredWhere[] = 'b.expires_at>=?';
  $expiredParams[] = $from;
}
if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
  $expiredWhere[] = 'b.expires_at<=?';
  $expiredParams[] = $to;
}
if ($reasonFilter !== '' && $reasonFilter !== 'expired') $expiredWhere[] = '1=0';
$expiredTrackedStmt = $db->prepare('SELECT b.id,b.batch_code,(SELECT COUNT(*) FROM inventory_batches b2 WHERE b2.inventory_item_id=b.inventory_item_id AND b2.id<=b.id) AS batch_number,b.remaining_quantity,b.expires_at,b.purchase_cost_per_stock_unit,i.name AS item_name,i.unit FROM inventory_batches b JOIN inventory_items i ON i.id=b.inventory_item_id WHERE ' . implode(' AND ', $expiredWhere) . ' ORDER BY b.expires_at,i.name,b.id');
$expiredTrackedStmt->execute($expiredParams);
$expiredTrackedBatches = $expiredTrackedStmt->fetchAll(PDO::FETCH_ASSOC);
$stmt = $db->prepare("SELECT w.*,i.name AS item_name,(SELECT COUNT(*) FROM inventory_batches b2 WHERE b2.inventory_item_id=b.inventory_item_id AND b2.id<=b.id) AS batch_number,COALESCE(NULLIF(a.full_name,''),NULLIF(c.full_name,''),NULLIF(s.full_name,''),NULLIF(f.full_name,'')) AS recorded_by_name FROM inventory_waste_records w JOIN inventory_items i ON i.id=w.inventory_item_id LEFT JOIN inventory_batches b ON b.id=w.selected_batch_id LEFT JOIN admins a ON w.recorded_by_role='admin' AND a.id=w.recorded_by_id LEFT JOIN cashiers c ON w.recorded_by_role='cashier' AND c.id=w.recorded_by_id LEFT JOIN students s ON w.recorded_by_role='student' AND s.id=w.recorded_by_id LEFT JOIN faculty f ON w.recorded_by_role='faculty' AND f.id=w.recorded_by_id {$sqlWhere} ORDER BY w.created_at DESC,w.id DESC LIMIT 500");
$stmt->execute($params);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);
$sumSql = "SELECT COUNT(*) AS record_count,COALESCE(SUM(estimated_loss),0) AS loss_total FROM inventory_waste_records w {$sqlWhere}";
$sum = $db->prepare($sumSql);
$sum->execute($params);
$summary = $sum->fetch(PDO::FETCH_ASSOC);
$quantityTotalsStmt = $db->prepare("SELECT unit_snapshot,COALESCE(SUM(quantity),0) AS quantity_total FROM inventory_waste_records w {$sqlWhere} GROUP BY unit_snapshot ORDER BY unit_snapshot");
$quantityTotalsStmt->execute($params);
$quantityTotals = $quantityTotalsStmt->fetchAll(PDO::FETCH_ASSOC);
$historyRows = [];
foreach ($records as $record) {
  $autoExpired = $record['waste_reason'] === 'expired' && $record['recorded_by_role'] === 'system';
  $systemRecord = $record['recorded_by_role'] === 'system';
  $historyRows[] = ['sort_at' => strtotime($record['created_at']), 'date' => date('M j, Y g:i A', strtotime($record['created_at'])), 'item' => $record['item_name'], 'batch' => $record['batch_number'] ? 'Batch ' . (int)$record['batch_number'] : 'FEFO allocation', 'reason' => $reasons[$record['waste_reason']] ?? $legacyReasonLabels[$record['waste_reason']] ?? $record['waste_reason'], 'details' => $autoExpired ? 'Expired' : ($record['description'] ?: '—'), 'quantity' => (float)$record['quantity'], 'unit' => $record['unit_snapshot'], 'loss' => (float)($record['estimated_loss'] ?? 0), 'actor' => $systemRecord ? 'System' : ($record['recorded_by_name'] ?: ucfirst((string)$record['recorded_by_role'])), 'tracked' => false];
}
foreach ($expiredTrackedBatches as $expiredBatch) {
  $expiredOn = strtotime($expiredBatch['expires_at']);
  $historyRows[] = ['sort_at' => $expiredOn, 'date' => date('M j, Y', $expiredOn), 'item' => $expiredBatch['item_name'], 'batch' => 'Batch ' . (int)$expiredBatch['batch_number'], 'reason' => 'Expired · Inventory tracked', 'details' => 'Expired', 'quantity' => (float)$expiredBatch['remaining_quantity'], 'unit' => $expiredBatch['unit'], 'loss' => round((float)$expiredBatch['remaining_quantity'] * (float)($expiredBatch['purchase_cost_per_stock_unit'] ?? 0), 2), 'actor' => 'System', 'tracked' => true];
}
usort($historyRows, static fn($a, $b) => $b['sort_at'] <=> $a['sort_at']);
$newKey = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex(random_bytes(16)), 4));
layoutHeader('Waste & Spoilage');
?>
<style>
  .waste-page {
    display: grid;
    gap: 20px;
  }

  .waste-summary {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
  }

  .waste-summary-card {
    display: flex;
    align-items: center;
    gap: 14px;
    min-height: 90px;
  }

  .waste-summary-icon {
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    border-radius: 14px;
    background: var(--surface-raised);
    color: var(--color-primary, var(--primary));
  }

  .waste-summary-label {
    color: var(--text-muted);
    font-size: .78rem;
  }

  .waste-summary-value {
    display: block;
    margin-top: 3px;
    font-size: 1.35rem;
    line-height: 1.2;
  }

  .waste-quantity-totals {
    display: flex;
    flex-wrap: wrap;
    gap: 5px 10px;
    margin-top: 6px;
  }

  .waste-quantity-totals strong {
    font-size: 1rem;
    line-height: 1.3;
  }

  .waste-quantity-totals span {
    color: var(--text-secondary);
    font-size: .85em;
    font-weight: 650;
  }

  .waste-card-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
  }

  .waste-card-heading p {
    margin: 4px 0 0;
    color: var(--text-muted);
    font-size: .84rem;
  }

  .waste-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 4px 18px;
  }

  .waste-form-grid .form-group {
    min-width: 0;
  }

  .waste-form-grid .form-control {
    width: 100%;
  }

  .waste-form-actions {
    display: flex;
    justify-content: flex-end;
    margin-top: 8px;
  }

  .waste-quantity-wrap {
    display: flex;
    align-items: stretch;
  }

  .waste-quantity-wrap .form-control {
    min-width: 0;
    flex: 1;
    border-radius: var(--radius-md, 8px) 0 0 var(--radius-md, 8px);
  }

  .waste-quantity-unit {
    display: flex;
    align-items: center;
    justify-content: center;
    min-width: 58px;
    padding: 0 12px;
    border: 1px solid var(--border-color);
    border-left: 0;
    border-radius: 0 var(--radius-md, 8px) var(--radius-md, 8px) 0;
    background: var(--surface-raised);
    color: var(--text-secondary);
    font-size: .82rem;
    font-weight: 700;
  }

  .waste-calc-preview {
    display: block;
    margin-top: 6px;
    color: var(--primary-color);
    font-size: .82rem;
    font-weight: 750;
  }

  .tracked-expiration-row td {
    background: #fffbf2;
  }

  .tracked-expiration-label {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 8px;
    border-radius: 999px;
    background: #fff0cc;
    color: #805d25;
    font-size: .7rem;
    font-weight: 700;
    white-space: nowrap;
  }

  .waste-history-filters {
    display: flex;
    flex-wrap: wrap;
    align-items: end;
    gap: 10px;
    padding: 16px;
    border-bottom: 1px solid var(--border-color);
  }

  .waste-history-card>.card-header {
    display: block;
  }

  .waste-history-filters {
    padding: 14px 0 0;
    border: 0;
  }

  .waste-history-filters>div {
    min-width: 145px;
    flex: 1 1 150px;
  }

  .waste-history-filters .form-control {
    width: 100%;
  }

  .waste-history-note {
    padding: 12px 16px;
    color: var(--text-muted);
    font-size: .78rem;
    line-height: 1.45;
  }

  .waste-table-wrap {
    overflow: auto;
  }

  .waste-table-wrap .data-table {
    min-width: 1020px;
  }

  .waste-table-wrap .data-table th,
  .waste-table-wrap .data-table td {
    padding: 12px 14px;
    vertical-align: middle;
  }

  .waste-table-wrap .data-table td:first-child {
    white-space: nowrap;
  }

  .waste-table-wrap .data-table td:nth-child(2) {
    font-weight: 650;
  }

  @media(max-width:760px) {
    .waste-summary {
      grid-template-columns: 1fr;
      gap: 10px;
    }

    .waste-summary-card {
      min-height: 76px;
    }

    .waste-form-grid {
      grid-template-columns: 1fr;
      gap: 0;
    }

    .waste-form-actions .btn {
      width: 100%;
      justify-content: center;
    }

    .waste-history-filters {
      align-items: stretch;
    }

    .waste-history-filters>div {
      flex: 1 1 145px;
    }

    .waste-history-filters .btn {
      flex: 1 1 100%;
    }
  }
</style>
<div class="page-header">
  <div>
    <div class="page-header-title">Waste &amp; Spoilage</div>
    <div class="page-header-sub">Record damaged, spilled, spoiled, or otherwise unusable stock. Batch expiration is tracked in Inventory.</div>
  </div>
</div>
<?php showFlash('global'); ?>
<div class="waste-page">
  <div class="waste-summary">
    <div class="card">
      <div class="card-body waste-summary-card"><span class="waste-summary-icon"><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i></span>
        <div>
          <div class="waste-summary-label">Recorded disposals</div><strong class="waste-summary-value"><?= (int)$summary['record_count'] ?></strong>
        </div>
      </div>
    </div>
    <div class="card">
      <div class="card-body waste-summary-card"><span class="waste-summary-icon"><i class="fa-solid fa-scale-balanced" aria-hidden="true"></i></span>
        <div>
          <div class="waste-summary-label">Waste quantity by unit</div>
          <div class="waste-quantity-totals" aria-label="Waste quantities grouped by unit"><?php if (!$quantityTotals): ?><strong>0</strong><?php else: foreach ($quantityTotals as $quantityTotal): ?><strong><?= e(wasteQuantityDisplay($quantityTotal['quantity_total'])) ?> <span><?= e($quantityTotal['unit_snapshot'] ?: 'unit') ?></span></strong><?php endforeach;
                                                                                                                                                                                                                                                                                                                                                    endif; ?></div>
        </div>
      </div>
    </div>
    <div class="card">
      <div class="card-body waste-summary-card"><span class="waste-summary-icon"><i class="fa-solid fa-peso-sign" aria-hidden="true"></i></span>
        <div>
          <div class="waste-summary-label">Estimated loss</div><strong class="waste-summary-value"><?= e(peso($summary['loss_total'])) ?></strong>
        </div>
      </div>
    </div>
  </div>
  <div class="card waste-form-card" style="margin-bottom:18px">
    <div class="card-header">
      <div>
        <div class="card-title">Record Waste</div>
        <div class="text-muted" style="font-size:.84rem;margin-top:4px">Choose the item and batch, then enter the waste quantity or remaining stock.</div>
      </div>
    </div>
    <div class="card-body">
      <form method="POST"><?= csrfField() ?><input type="hidden" name="record_waste" value="1"><input type="hidden" name="request_key" value="<?= e($newKey) ?>">
        <div class="waste-form-grid">
          <div class="form-group"><label class="form-label" for="waste-item">Inventory item *</label><select class="form-control" name="inventory_item_id" id="waste-item" required>
              <option value="" data-unit="unit">Choose item</option><?php foreach ($items as $item): ?><option value="<?= (int)$item['id'] ?>" data-unit="<?= e($item['unit']) ?>"><?= e($item['name']) ?> · <?= e($item['unit']) ?></option><?php endforeach; ?>
            </select></div>
          <div class="form-group"><label class="form-label" for="waste-batch">Batch *</label><select class="form-control" name="batch_id" id="waste-batch" required>
              <option value="">Select a batch</option><?php foreach ($batches as $batch): ?><option data-item="<?= (int)$batch['inventory_item_id'] ?>" data-remaining="<?= e((string)$batch['remaining_quantity']) ?>" value="<?= (int)$batch['id'] ?>" hidden>Batch <?= (int)$batch['batch_number'] ?> · <?= e(wasteQuantityDisplay($batch['remaining_quantity'])) ?> <?= e($batch['unit']) ?><?= $batch['expires_at'] ? ' · exp ' . e(date('M j, Y', strtotime($batch['expires_at']))) : '' ?></option><?php endforeach; ?>
            </select><small class="text-muted">Only batches for the selected item are shown.</small></div>
          <div class="form-group"><label class="form-label" for="waste-quantity-mode">Quantity entry *</label><select class="form-control" name="quantity_mode" id="waste-quantity-mode" required>
              <option value="remove">Enter waste quantity</option>
              <option value="remaining">Enter remaining stock</option>
            </select><small class="text-muted">Choose whichever amount is easier to measure.</small></div>
          <div class="form-group"><label class="form-label" for="waste-quantity" id="waste-quantity-label">Quantity to remove *</label>
            <div class="waste-quantity-wrap"><input class="form-control" name="quantity" id="waste-quantity" type="number" min="0.001" step="0.001" required disabled><span class="waste-quantity-unit" id="waste-quantity-unit" aria-live="polite">unit</span></div><small class="text-muted" id="waste-quantity-help">Select an item and batch first.</small><span class="waste-calc-preview" id="waste-calc-preview" aria-live="polite"></span>
          </div>
          <div class="form-group"><label class="form-label" for="waste-reason">Reason *</label><select class="form-control" name="waste_reason" id="waste-reason" required><?php foreach ($reasons as $value => $label): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="form-group"><label class="form-label" for="waste-description">Description</label><textarea class="form-control" name="description" id="waste-description" rows="2" maxlength="500" placeholder="Optional details for the stock record"></textarea></div>
        <div class="waste-form-actions"><button class="btn btn-primary"><i class="fa-solid fa-trash-can"></i> Record Waste</button></div>
      </form>
    </div>
  </div>
  <div class="card waste-history-card">
    <div class="card-header">
      <div class="card-title">Waste History</div>
      <form method="GET" class="waste-history-filters">
        <div><label class="form-label">From</label><input class="form-control" type="date" name="from" value="<?= e($from) ?>"></div>
        <div><label class="form-label">To</label><input class="form-control" type="date" name="to" value="<?= e($to) ?>"></div>
        <div><label class="form-label">Reason</label><select class="form-control" name="reason">
            <option value="">All reasons</option>
            <option value="expired" <?= $reasonFilter === 'expired' ? 'selected' : '' ?>>Expired · inventory tracked</option><?php foreach ($reasons as $v => $label): ?><option value="<?= e($v) ?>" <?= $reasonFilter === $v ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
          </select></div><button class="btn btn-ghost">Filter</button>
      </form>
    </div>
    <div class="waste-history-note">On the expiration date, the system automatically records each batch’s remaining stock as expired waste and deducts it from on-hand inventory. The summary cards include these automatic disposal records.</div>
    <div class="waste-table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Date</th>
            <th>Item</th>
            <th>Batch</th>
            <th>Reason / status</th>
            <th>Details</th>
            <th class="num">Quantity</th>
            <th>Unit</th>
            <th class="num">Estimated loss</th>
            <th>Recorded by / source</th>
          </tr>
        </thead>
        <tbody><?php if (!$historyRows): ?><tr>
              <td colspan="9" style="text-align:center;padding:25px;color:var(--text-muted)">No waste or tracked expiration entries match these filters.</td>
            </tr><?php endif; ?><?php foreach ($historyRows as $historyRow): ?><tr class="<?= $historyRow['tracked'] ? 'tracked-expiration-row' : '' ?>">
              <td><?= e($historyRow['date']) ?></td>
              <td><?= e($historyRow['item']) ?></td>
              <td><?= e($historyRow['batch']) ?></td>
              <td><?php if ($historyRow['tracked']): ?><span class="tracked-expiration-label"><i class="fa-solid fa-calendar-xmark" aria-hidden="true"></i><?= e($historyRow['reason']) ?></span><?php else: ?><?= e($historyRow['reason']) ?><?php endif; ?></td>
              <td><?= e($historyRow['details']) ?></td>
              <td class="num"><?= e(wasteQuantityDisplay($historyRow['quantity'])) ?></td>
              <td><?= e($historyRow['unit']) ?></td>
              <td class="num"><?= e(peso($historyRow['loss'])) ?></td>
              <td><?= e($historyRow['actor']) ?></td>
            </tr><?php endforeach; ?></tbody>
      </table>
    </div>
  </div>
</div>
<script>
  (() => {
    const item = document.getElementById('waste-item'),
      batch = document.getElementById('waste-batch'),
      mode = document.getElementById('waste-quantity-mode'),
      quantity = document.getElementById('waste-quantity'),
      label = document.getElementById('waste-quantity-label'),
      unit = document.getElementById('waste-quantity-unit'),
      help = document.getElementById('waste-quantity-help'),
      preview = document.getElementById('waste-calc-preview');
    const format = value => Number(value).toLocaleString(undefined, {
      maximumFractionDigits: 3
    });

    function updatePreview() {
      const selected = batch.selectedOptions[0],
        maximum = Number(selected?.dataset.remaining),
        entered = Number(quantity.value);
      if (selected?.dataset.item !== item.value || quantity.value === '' || !Number.isFinite(entered)) {
        preview.textContent = '';
        return;
      }
      const waste = mode.value === 'remaining' ? maximum - entered : entered;
      preview.textContent = waste > 0 ? `Waste quantity: ${format(waste)} ${unit.textContent}` : 'No waste to record';
    }

    function update() {
      for (const option of batch.options) {
        if (!option.dataset.item) continue;
        option.hidden = option.dataset.item !== item.value;
        if (option.selected && option.hidden) batch.value = '';
      }
      unit.textContent = item.selectedOptions[0]?.dataset.unit || 'unit';
      const selected = batch.selectedOptions[0],
        maximum = selected?.dataset.remaining;
      const hasBatch = selected?.dataset.item === item.value && maximum !== undefined;
      if (hasBatch) {
        quantity.disabled = false;
        quantity.max = maximum;
        quantity.min = mode.value === 'remaining' ? '0' : '0.001';
        label.textContent = mode.value === 'remaining' ? 'Remaining stock *' : 'Quantity to remove *';
        help.textContent = mode.value === 'remaining' ? `Enter what is left in this batch (up to ${format(maximum)} ${unit.textContent}); waste is calculated automatically.` : `Maximum to remove from this batch: ${format(maximum)} ${unit.textContent}.`;
      } else {
        quantity.disabled = true;
        quantity.removeAttribute('max');
        quantity.min = mode.value === 'remaining' ? '0' : '0.001';
        label.textContent = mode.value === 'remaining' ? 'Remaining stock *' : 'Quantity to remove *';
        help.textContent = 'Select an item and batch first.';
      }
      updatePreview();
    }
    item.addEventListener('change', () => {
      batch.value = '';
      quantity.value = '';
      update();
    });
    batch.addEventListener('change', () => {
      quantity.value = '';
      update();
    });
    mode.addEventListener('change', () => {
      quantity.value = '';
      update();
    });
    quantity.addEventListener('input', updatePreview);
    update();
  })();
</script>
<?php layoutFooter(); ?>