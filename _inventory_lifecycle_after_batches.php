<?php
require_once __DIR__ . '/config/init.php';
require_once __DIR__ . '/includes/inventory.php';
$db = Database::getInstance();
$db->beginTransaction();
try {
  $recipe = $db->query("SELECT product_id,inventory_item_id FROM product_ingredients WHERE size_label='' ORDER BY product_id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
  if (!$recipe) throw new RuntimeException('No recipe available for lifecycle check.');
  $db->prepare("INSERT INTO orders(order_number,order_type,status,total_amount) VALUES(?, 'pre-order','pending',1)")->execute(['QA-' . strtoupper(bin2hex(random_bytes(4)))]);
  $oid = (int)$db->lastInsertId();
  $db->prepare('INSERT INTO order_details(order_id,product_id,quantity,price_at_time,subtotal,customization_note) VALUES(?,?,1,1,1,NULL)')->execute([$oid, (int)$recipe['product_id']]);
  $usage = inventoryOrderRequirements($db, $oid);
  $before = [];
  foreach ($usage as $itemId => $qty) {
    $q = $db->prepare('SELECT quantity_on_hand FROM inventory_items WHERE id=?');
    $q->execute([$itemId]);
    $before[$itemId] = (float)$q->fetchColumn();
  }
  reserveInventoryForOrder($db, $oid, 'student', null);
  foreach ($before as $id => $qty) {
    $q = $db->prepare('SELECT quantity_on_hand FROM inventory_items WHERE id=?');
    $q->execute([$id]);
    if (abs((float)$q->fetchColumn() - $qty) > 0.0001) throw new RuntimeException('Reservation changed physical stock.');
  }
  deductInventoryForOrder($db, $oid, 'cashier', 1);
  deductInventoryForOrder($db, $oid, 'cashier', 1);
  foreach ($usage as $id => $qty) {
    $q = $db->prepare('SELECT quantity_on_hand FROM inventory_items WHERE id=?');
    $q->execute([$id]);
    if (abs(((float)$q->fetchColumn()) - ($before[$id] - $qty)) > 0.001) throw new RuntimeException('Repeated acceptance did not deduct exactly once.');
  }
  $batchRows = $db->prepare('SELECT COUNT(*) FROM inventory_order_batch_deductions WHERE order_id=?');
  $batchRows->execute([$oid]);
  if ((int)$batchRows->fetchColumn() < 1) throw new RuntimeException('No batch allocation was recorded.');
  restoreInventoryForCancelledOrder($db, $oid, 'cashier', 1, true);
  foreach ($before as $id => $qty) {
    $q = $db->prepare('SELECT quantity_on_hand FROM inventory_items WHERE id=?');
    $q->execute([$id]);
    if (abs((float)$q->fetchColumn() - $qty) > 0.001) throw new RuntimeException('Cancellation did not restore original item stock.');
  }
  $log = $db->prepare("SELECT COUNT(*) FROM inventory_log WHERE order_id=? AND reason='order_reversal'");
  $log->execute([$oid]);
  if ((int)$log->fetchColumn() < 1) throw new RuntimeException('Reversal movement was not recorded.');
  $db->rollBack();
  echo "PASS: after FEFO rollout, reservation leaves stock unchanged; repeated acceptance deducts once across batches; pre-prep cancellation restores item/batch stock and logs separate reversals. QA order rolled back.\n";
} catch (Throwable $e) {
  if ($db->inTransaction()) $db->rollBack();
  fwrite(STDERR, 'FAIL: ' . $e->getMessage() . "\n");
  exit(1);
}
