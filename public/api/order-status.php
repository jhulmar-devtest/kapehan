<?php
// api/order-status.php
// Polled by orders.php every 20s so a customer's order status
// (pending → preparing → ready → claimed) updates live without a
// manual page refresh. Mirrors the XHR-gated pattern used by
// api/preorder-badge.php for the cashier sidebar.
//
// Returns live order, payment, proof-review, and feedback statuses.

require_once __DIR__ . '/../../config/init.php';

header('Content-Type: application/json');

if (
  !isset($_SERVER['HTTP_X_REQUESTED_WITH']) ||
  !in_array(currentRole(), [ROLE_STUDENT, ROLE_FACULTY], true)
) {
  echo json_encode(['orders' => []]);
  exit;
}

$role     = currentRole();
$userId   = currentUserId();
$fkColumn = $role === ROLE_STUDENT ? 'student_id' : 'faculty_id';

$ids = array_filter(array_map('intval', explode(',', $_GET['ids'] ?? '')));
if (empty($ids)) {
  echo json_encode(['orders' => []]);
  exit;
}

$db = Database::getInstance();
$placeholders = implode(',', array_fill(0, count($ids), '?'));
$sql = "SELECT o.id, o.status, p.payment_status,
               (SELECT pp.review_status FROM payment_proofs pp WHERE pp.payment_id = p.id ORDER BY pp.id DESC LIMIT 1) AS proof_review_status,
               EXISTS(SELECT 1 FROM inventory_order_deductions iod WHERE iod.order_id = o.id) AS inventory_deducted,
               (f.id IS NOT NULL) AS has_feedback
          FROM orders o LEFT JOIN payments p ON p.order_id = o.id
          LEFT JOIN order_feedback f ON f.order_id = o.id
         WHERE o.{$fkColumn} = ? AND o.id IN ({$placeholders})";
$stmt = $db->prepare($sql);
$stmt->execute(array_merge([$userId], $ids));
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($rows as &$row) {
  $row['has_feedback'] = (int) $row['has_feedback'] === 1;
  $row['inventory_deducted'] = (int) $row['inventory_deducted'] === 1;
}
unset($row);

echo json_encode(['orders' => $rows]);
