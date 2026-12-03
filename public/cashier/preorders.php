<?php
require_once __DIR__ . '/../../config/init.php';
require_once __DIR__ . '/../../includes/inventory.php';
require_once __DIR__ . '/../../includes/loyalty.php';
require_once __DIR__ . '/../../includes/paymongo.php';
require_once __DIR__ . '/../../includes/order-pricing.php';
require_once __DIR__ . '/../../includes/manual-gcash.php';
requireRole(ROLE_CASHIER);
$db = Database::getInstance();
$currentUser = currentUserId();

// Cancel online orders that were never paid, so they stop holding stock/slots.
try {
  paymongoExpireStaleOrders($db);
} catch (Throwable $e) {
  error_log('PayMongo cleanup failed: ' . $e->getMessage());
}

// Clear expired locks on page load (but not for orders in "preparing" status)
$db->query(
  "UPDATE orders
   SET locked_by = NULL, locked_at = NULL, lock_expire_at = NULL
   WHERE lock_expire_at IS NOT NULL AND lock_expire_at < NOW() AND status NOT IN ('preparing', 'ready')"
);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accept_order'])) {
  verifyCsrf();
  $oid = (int) ($_POST['order_id'] ?? 0);
  try {
    $db->beginTransaction();
    $stmt = $db->prepare("SELECT id, status, locked_by, lock_expire_at FROM orders WHERE id = ? AND order_type = 'pre-order' FOR UPDATE");
    $stmt->execute([$oid]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$order || $order['status'] !== STATUS_PENDING) throw new RuntimeException('Only pending pre-orders can be accepted.');
    if ($order['locked_by'] && (int) $order['locked_by'] !== (int) $currentUser && (!$order['lock_expire_at'] || strtotime($order['lock_expire_at']) >= time())) {
      throw new RuntimeException('Another cashier is handling this order. Refresh the queue and try again.');
    }
    $payment = $db->prepare('SELECT payment_status FROM payments WHERE order_id = ? FOR UPDATE');
    $payment->execute([$oid]);
    if ($payment->fetchColumn() !== PAY_STATUS_PAID) throw new RuntimeException('Verify or receive payment before accepting this order.');
    $cancel = $db->prepare("SELECT status FROM order_cancellation_requests WHERE order_id = ? FOR UPDATE");
    $cancel->execute([$oid]);
    if (in_array($cancel->fetchColumn(), ['pending', 'refund_required'], true)) throw new RuntimeException('Resolve the cancellation request before accepting this order.');
    deductInventoryForOrder($db, $oid, ROLE_CASHIER, $currentUser);
    $db->prepare('UPDATE orders SET cashier_id = ? WHERE id = ?')->execute([$currentUser, $oid]);
    $db->commit();
    auditLog(ROLE_CASHIER, $currentUser, 'accept_order_inventory_deducted', 'orders', $oid);
    flash('global', 'Order accepted and inventory deducted. Start preparation when ready.', 'success');
  } catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    flash('global', $e instanceof RuntimeException ? $e->getMessage() : 'Could not accept this order. Please try again.', 'error');
  }
  redirect(APP_URL . '/cashier/preorders.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'], $_POST['new_status'])) {
  verifyCsrf();
  $oid    = (int)$_POST['order_id'];
  $status = $_POST['new_status'] ?? '';
  $allowed = [STATUS_PREPARING, STATUS_READY, STATUS_CANCELLED];

  // Check if order is locked by another cashier (unless cancelling)
  $gatewayPaidAtCancel = false;
  if ($status !== STATUS_CANCELLED) {
    $lock = $db->prepare(
      "SELECT locked_by, lock_expire_at, status, c.full_name AS locked_by_name
       FROM orders o
       LEFT JOIN cashiers c ON o.locked_by = c.id
       WHERE o.id = ?"
    );
    $lock->execute([$oid]);
    $lockInfo = $lock->fetch(PDO::FETCH_ASSOC);

    // For "preparing" and "ready" statuses, the lock persists regardless of expiry
    $isExpired = $lockInfo && $lockInfo['lock_expire_at'] && strtotime($lockInfo['lock_expire_at']) < time();
    $isLockedStatus = $lockInfo && in_array($lockInfo['status'], [STATUS_PREPARING, STATUS_READY], true);

    // Block if locked by someone else (and either not expired or in a locked status)
    if ($lockInfo && $lockInfo['locked_by'] && $lockInfo['locked_by'] != $currentUser) {
      if ($isLockedStatus || !$isExpired) {
        flash('global', "Order is being prepared by {$lockInfo['locked_by_name']}.", 'warning');
        redirect(APP_URL . '/cashier/preorders.php');
      }
    }
  }

  if (in_array($status, $allowed, true)) {
    // Cancelling an order that is still waiting on an online payment: close
    // the customer's PayMongo page first, otherwise they could still pay for
    // an order that no longer exists. (A network call, so it happens before
    // the transaction below, never while a row is locked.)
    if ($status === STATUS_CANCELLED) {
      $cancelEligibility = $db->prepare("SELECT o.status,
          EXISTS(SELECT 1 FROM inventory_order_deductions iod WHERE iod.order_id = o.id) AS inventory_deducted
        FROM orders o WHERE o.id = ? AND o.order_type = 'pre-order'");
      $cancelEligibility->execute([$oid]);
      $eligibility = $cancelEligibility->fetch(PDO::FETCH_ASSOC);
      if (!$eligibility || $eligibility['status'] !== STATUS_PENDING || !empty($eligibility['inventory_deducted'])) {
        flash('global', 'This order can no longer be cancelled because preparation has started or its ingredients have already been deducted.', 'warning');
        redirect(APP_URL . '/cashier/preorders.php');
      }
      $closed = paymongoCloseOrderPaymentPage($db, $oid);
      if ($closed === 'error') {
        flash('global', "Could not close the customer's online payment page right now. Please try again in a moment.", 'error');
        redirect(APP_URL . '/cashier/preorders.php');
      }
      if ($closed === 'paid') {
        $gatewayPaidAtCancel = true;
      }
    }

    try {
      $db->beginTransaction();
      lockAsapPreparationWorkload($db, date('Y-m-d'));
      $orderStmt = $db->prepare("SELECT id, status FROM orders WHERE id = ? AND order_type = 'pre-order' FOR UPDATE");
      $orderStmt->execute([$oid]);
      $orderRow = $orderStmt->fetch(PDO::FETCH_ASSOC);
      if (!$orderRow) throw new RuntimeException('This pre-order could not be found.');

      // The buttons only offer the next step, but the server decides what is
      // allowed: a hand-made request must not skip a step (and with it the
      // payment check and the ingredient deduction).
      $currentStatus = (string) $orderRow['status'];
      $allowedFrom = [
        STATUS_PREPARING => [STATUS_PENDING],
        STATUS_READY     => [STATUS_PREPARING],
        // Once preparation is complete and the order is Ready, it must remain
        // available for pickup; cancel/refund issues are handled separately.
        STATUS_CANCELLED => [STATUS_PENDING],
      ];
      if ($currentStatus === $status) {
        throw new RuntimeException("This order is already {$status}.");
      }
      if (!in_array($currentStatus, $allowedFrom[$status], true)) {
        throw new RuntimeException("This order is {$currentStatus}, so it can't be moved to {$status}.");
      }

      $paymentStmt = $db->prepare('SELECT gateway, payment_status, amount_paid FROM payments WHERE order_id = ? FOR UPDATE');
      $paymentStmt->execute([$oid]);
      $paymentRow = $paymentStmt->fetch(PDO::FETCH_ASSOC);
      $cancelRequestStmt = $db->prepare('SELECT id, status FROM order_cancellation_requests WHERE order_id = ? FOR UPDATE');
      $cancelRequestStmt->execute([$oid]);
      $cancelRequest = $cancelRequestStmt->fetch(PDO::FETCH_ASSOC);

      if ($status === STATUS_PREPARING && $cancelRequest && in_array($cancelRequest['status'], ['pending', 'refund_required'], true)) {
        throw new RuntimeException('Resolve the customer cancellation request before preparing this order.');
      }

      if ($status === STATUS_PREPARING) {
        $deducted = $db->prepare('SELECT 1 FROM inventory_order_deductions WHERE order_id = ?');
        $deducted->execute([$oid]);
        if (!$deducted->fetchColumn()) throw new RuntimeException('Accept this order first so inventory is deducted before preparation starts.');
      }

      if ($status === STATUS_CANCELLED) {
        $deducted = $db->prepare('SELECT 1 FROM inventory_order_deductions WHERE order_id = ? LIMIT 1');
        $deducted->execute([$oid]);
        if ($deducted->fetchColumn()) {
          throw new RuntimeException('This order can no longer be cancelled because its ingredients have already been deducted for preparation.');
        }
      }

      // Online (PayMongo) orders must be paid before they can move forward.
      if ($status !== STATUS_CANCELLED) {
        if ($paymentRow && $paymentRow['payment_status'] !== PAY_STATUS_PAID) {
          throw new RuntimeException('This order is still waiting for the customer to finish paying online.');
        }
      }

      // Update status - keep lock if status is "preparing" OR "ready", clear otherwise.
      if ($status === STATUS_PREPARING || $status === STATUS_READY) {
        $db->prepare("UPDATE orders SET status=?,cashier_id=?,lock_expire_at=DATE_ADD(NOW(),INTERVAL 15 MINUTE) WHERE id=?")
          ->execute([$status, $currentUser, $oid]);
      } else {
        $db->prepare("UPDATE orders SET status=?,cashier_id=?,locked_by=NULL,locked_at=NULL,lock_expire_at=NULL WHERE id=?")
          ->execute([$status, $currentUser, $oid]);
      }

      if ($status === STATUS_CANCELLED) {
        if ($paymentRow && $paymentRow['payment_status'] === PAY_STATUS_PENDING) {
          // Cashier cancellation closes a pending payment record for either
          // manual GCash or PayMongo. Failed references can then be reused.
          $db->prepare('UPDATE payments SET payment_status = ? WHERE order_id = ? AND payment_status = ?')
            ->execute([PAY_STATUS_FAILED, $oid, PAY_STATUS_PENDING]);
        }
        if ($paymentRow && (float) $paymentRow['amount_paid'] > 0 && ($paymentRow['payment_status'] === PAY_STATUS_PAID || $gatewayPaidAtCancel)) {
          $db->prepare(
            "INSERT INTO order_cancellation_requests (order_id, requester_role, requester_id, reason, status, handled_by_cashier_id, handled_at)
             VALUES (?, 'cashier', ?, 'Cashier cancelled a paid order; refund review required.', 'refund_required', ?, NOW())
             ON DUPLICATE KEY UPDATE status = 'refund_required', handled_by_cashier_id = VALUES(handled_by_cashier_id), handled_at = NOW()"
          )->execute([$oid, $currentUser, $currentUser]);
        } elseif ($cancelRequest && $cancelRequest['status'] === 'pending') {
          $db->prepare("UPDATE order_cancellation_requests SET status = 'cancelled_unpaid', handled_by_cashier_id = ?, handled_at = NOW() WHERE id = ?")
            ->execute([$currentUser, $cancelRequest['id']]);
        }
        loyaltyReverseOrder($db, $oid, ROLE_CASHIER, $currentUser);
        restoreInventoryForCancelledOrder($db, $oid, ROLE_CASHIER, $currentUser, $currentStatus === STATUS_PENDING);
      }

      $db->commit();
      auditLog(ROLE_CASHIER, $currentUser, "status_{$status}", 'orders', $oid);
      flash('global', "Order updated to: {$status}.", 'success');
    } catch (Throwable $e) {
      if ($db->inTransaction()) $db->rollBack();
      error_log('Pre-order status update failed: ' . $e->getMessage());
      flash('global', $e instanceof RuntimeException ? $e->getMessage() : 'Could not update this order. Please try again.', 'error');
    }
  }
  redirect(APP_URL . '/cashier/preorders.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reject_manual_payment_proof'])) {
  verifyCsrf();
  $oid = (int) ($_POST['order_id'] ?? 0);
  $reason = sanitizeString($_POST['proof_rejection_reason'] ?? '', 255);
  try {
    if ($reason === '') throw new RuntimeException('Enter a short reason so the customer knows what to fix.');
    $db->beginTransaction();
    $stmt = $db->prepare("SELECT o.status,p.gateway,p.payment_status,p.id AS payment_id FROM orders o JOIN payments p ON p.order_id=o.id WHERE o.id=? AND o.order_type='pre-order' FOR UPDATE");
    $stmt->execute([$oid]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || $row['status'] !== STATUS_PENDING || $row['payment_status'] !== PAY_STATUS_PENDING || $row['gateway'] === 'paymongo') throw new RuntimeException('Only a pending manual GCash order can have its proof returned.');
    $proof = $db->prepare("SELECT id FROM payment_proofs WHERE payment_id=? AND review_status='submitted' ORDER BY id DESC LIMIT 1 FOR UPDATE");
    $proof->execute([(int)$row['payment_id']]);
    $proofId = (int)$proof->fetchColumn();
    if (!$proofId) throw new RuntimeException('There is no submitted payment screenshot to return.');
    $db->prepare("UPDATE payment_proofs SET review_status='rejected',review_note=?,reviewed_by_role=?,reviewed_by_id=?,reviewed_at=NOW() WHERE id=?")
      ->execute([$reason, ROLE_CASHIER, $currentUser, $proofId]);
    $db->commit();
    auditLog(ROLE_CASHIER, $currentUser, 'reject_manual_gcash_proof', 'orders', $oid);
    flash('global', 'Receipt returned to the customer for a clearer or corrected upload.', 'success');
  } catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    flash('global', $e instanceof RuntimeException ? $e->getMessage() : 'Could not return this receipt. Please try again.', 'error');
  }
  redirect(APP_URL . '/cashier/preorders.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_manual_payment'])) {
  verifyCsrf();
  $oid = (int) ($_POST['order_id'] ?? 0);
  try {
    $db->beginTransaction();
    $stmt = $db->prepare("SELECT id, status FROM orders WHERE id = ? AND order_type = 'pre-order' FOR UPDATE");
    $stmt->execute([$oid]);
    $orderRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$orderRow || $orderRow['status'] !== STATUS_PENDING) throw new RuntimeException('Only pending orders can have payment verified.');
    $cancelStmt = $db->prepare("SELECT status FROM order_cancellation_requests WHERE order_id = ? FOR UPDATE");
    $cancelStmt->execute([$oid]);
    $cancelRequest = $cancelStmt->fetchColumn();
    if ($cancelRequest === 'pending' || $cancelRequest === 'refund_required') throw new RuntimeException('Resolve the cancellation request before verifying payment.');
    $payment = $db->prepare('SELECT gateway, payment_status, reference_number, id AS payment_id FROM payments WHERE order_id = ? FOR UPDATE');
    $payment->execute([$oid]);
    $paymentRow = $payment->fetch(PDO::FETCH_ASSOC);
    if (!$paymentRow || $paymentRow['gateway'] === 'paymongo') throw new RuntimeException('This action is only for manual GCash payments.');
    if ($paymentRow['payment_status'] !== PAY_STATUS_PENDING) throw new RuntimeException('This payment is not awaiting manual verification.');
    $proofStmt = $db->prepare('SELECT id, extracted_reference, review_status FROM payment_proofs WHERE payment_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE');
    $proofStmt->execute([(int) $paymentRow['payment_id']]);
    $proof = $proofStmt->fetch(PDO::FETCH_ASSOC);
    if (!$proof || $proof['review_status'] !== 'submitted') throw new RuntimeException('A newly submitted payment screenshot is required before verification.');
    $verifiedReference = (string) ($proof['extracted_reference'] ?? '');
    if ($refError = gcashRefInputError($verifiedReference)) throw new RuntimeException('The screenshot has no readable reference number. Reject it and ask the customer for a clearer receipt.');
    $verifiedReference = normalizeGcashRef($verifiedReference);
    $duplicate = $db->prepare("SELECT COUNT(*) FROM payments WHERE order_id <> ? AND payment_method = 'GCash' AND payment_status IN (?, ?) AND REPLACE(REPLACE(REPLACE(reference_number, ' ', ''), '-', ''), '.', '') = ?");
    $duplicate->execute([$oid, PAY_STATUS_PENDING, PAY_STATUS_PAID, $verifiedReference]);
    if ((int) $duplicate->fetchColumn() > 0) throw new RuntimeException('That GCash reference is already attached to another order.');
    $db->prepare('UPDATE payments SET reference_number=? WHERE order_id=?')->execute([$verifiedReference, $oid]);
    $db->prepare("UPDATE payment_proofs SET review_status='verified',reviewed_by_role=?,reviewed_by_id=?,reviewed_at=NOW(),review_note=NULL WHERE id=? AND review_status='submitted'")
      ->execute([ROLE_CASHIER, $currentUser, (int) $proof['id']]);
    $db->prepare('UPDATE payments SET payment_status = ?, paid_at = NOW() WHERE order_id = ? AND payment_status = ?')
      ->execute([PAY_STATUS_PAID, $oid, PAY_STATUS_PENDING]);
    $db->commit();
    auditLog(ROLE_CASHIER, $currentUser, 'verify_manual_gcash_payment', 'orders', $oid);
    flash('global', 'Payment verified. You can now start preparing the order.', 'success');
  } catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    flash('global', $e instanceof RuntimeException ? $e->getMessage() : 'Could not verify this payment. Please try again.', 'error');
  }
  redirect(APP_URL . '/cashier/preorders.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resolve_cancellation'])) {
  verifyCsrf();
  $oid = (int) ($_POST['order_id'] ?? 0);
  $decision = (string) ($_POST['decision'] ?? '');
  if (!in_array($decision, ['reject', 'unpaid', 'refund'], true)) {
    flash('global', 'Choose a valid cancellation decision.', 'error');
    redirect(APP_URL . '/cashier/preorders.php');
  }

  // For a PayMongo order, close its hosted page before cancelling it. If the
  // gateway reports a completed payment, send it through the refund queue.
  $gatewayPaid = false;
  if ($decision === 'unpaid') {
    $gw = $db->prepare('SELECT gateway, payment_status FROM payments WHERE order_id = ? LIMIT 1');
    $gw->execute([$oid]);
    $gwRow = $gw->fetch(PDO::FETCH_ASSOC);
    if ($gwRow && $gwRow['gateway'] === 'paymongo' && $gwRow['payment_status'] === PAY_STATUS_PENDING) {
      $closed = paymongoCloseOrderPaymentPage($db, $oid);
      if ($closed === 'error') {
        flash('global', 'Could not close the customer payment page. Please try again.', 'error');
        redirect(APP_URL . '/cashier/preorders.php');
      }
      if ($closed === 'paid') $gatewayPaid = true;
    }
  }
  if ($gatewayPaid) $decision = 'refund';

  try {
    $db->beginTransaction();
    $orderStmt = $db->prepare("SELECT id, status FROM orders WHERE id = ? AND order_type = 'pre-order' FOR UPDATE");
    $orderStmt->execute([$oid]);
    $orderRow = $orderStmt->fetch(PDO::FETCH_ASSOC);
    $requestStmt = $db->prepare("SELECT id, status FROM order_cancellation_requests WHERE order_id = ? FOR UPDATE");
    $requestStmt->execute([$oid]);
    $requestRow = $requestStmt->fetch(PDO::FETCH_ASSOC);
    if (!$orderRow || $orderRow['status'] !== STATUS_PENDING || !$requestRow || $requestRow['status'] !== 'pending') {
      throw new RuntimeException('This cancellation request is no longer waiting for review. Refresh the queue.');
    }
    if ($decision !== 'reject') {
      $deducted = $db->prepare('SELECT 1 FROM inventory_order_deductions WHERE order_id = ? LIMIT 1');
      $deducted->execute([$oid]);
      if ($deducted->fetchColumn()) {
        throw new RuntimeException('This order has already had ingredients deducted. Decline the cancellation request and contact the customer; it cannot be cancelled or refunded through this workflow.');
      }
    }
    $paymentStmt = $db->prepare('SELECT gateway, payment_status, amount_paid FROM payments WHERE order_id = ? FOR UPDATE');
    $paymentStmt->execute([$oid]);
    $paymentRow = $paymentStmt->fetch(PDO::FETCH_ASSOC);
    if ($decision === 'refund' && $paymentRow && (float) $paymentRow['amount_paid'] <= 0) {
      throw new RuntimeException('This order has no cash payment to refund. Choose the no-refund cancellation option instead.');
    }

    if ($decision === 'reject') {
      $db->prepare("UPDATE order_cancellation_requests SET status = 'rejected', handled_by_cashier_id = ?, handled_at = NOW() WHERE id = ?")
        ->execute([$currentUser, $requestRow['id']]);
      $db->commit();
      auditLog(ROLE_CASHIER, $currentUser, 'reject_order_cancellation', 'orders', $oid);
      flash('global', 'Cancellation request declined. The order remains in the queue.', 'success');
    } elseif ($decision === 'unpaid' && (!$paymentRow || (float) $paymentRow['amount_paid'] <= 0 || $paymentRow['payment_status'] !== PAY_STATUS_PAID)) {
      $db->prepare("UPDATE orders SET status = ?, cashier_id = ?, locked_by = NULL, locked_at = NULL, lock_expire_at = NULL WHERE id = ?")
        ->execute([STATUS_CANCELLED, $currentUser, $oid]);
      if ($paymentRow && $paymentRow['payment_status'] === PAY_STATUS_PENDING) {
        $db->prepare('UPDATE payments SET payment_status = ? WHERE order_id = ? AND payment_status = ?')
          ->execute([PAY_STATUS_FAILED, $oid, PAY_STATUS_PENDING]);
      }
      $db->prepare("UPDATE order_cancellation_requests SET status = 'cancelled_unpaid', handled_by_cashier_id = ?, handled_at = NOW() WHERE id = ?")
        ->execute([$currentUser, $requestRow['id']]);
      loyaltyReverseOrder($db, $oid, ROLE_CASHIER, $currentUser);
      restoreInventoryForCancelledOrder($db, $oid, ROLE_CASHIER, $currentUser, true);
      $db->commit();
      auditLog(ROLE_CASHIER, $currentUser, 'cancel_unpaid_order', 'orders', $oid);
      flash('global', 'Order cancelled after confirming no payment was received. Reserved stock and pickup capacity were released.', 'success');
    } else {
      if (!$paymentRow) throw new RuntimeException('No payment record exists for this order. Ask an admin to review it.');
      if ($paymentRow['gateway'] === 'paymongo' && $paymentRow['payment_status'] !== PAY_STATUS_PAID) {
        throw new RuntimeException('PayMongo has not confirmed this payment. Do not mark it received manually.');
      }
      if (!$paymentRow || $paymentRow['payment_status'] !== PAY_STATUS_PAID) {
        // The cashier has confirmed money arrived (or PayMongo reconciliation
        // found it), so record that before routing the refund to an admin.
        $db->prepare('UPDATE payments SET payment_status = ?, paid_at = COALESCE(paid_at, NOW()) WHERE order_id = ?')
          ->execute([PAY_STATUS_PAID, $oid]);
      }
      $db->prepare("UPDATE order_cancellation_requests SET status = 'refund_required', handled_by_cashier_id = ?, handled_at = NOW() WHERE id = ?")
        ->execute([$currentUser, $requestRow['id']]);
      $db->commit();
      auditLog(ROLE_CASHIER, $currentUser, 'route_order_cancellation_for_refund', 'orders', $oid);
      flash('global', 'Payment recorded as received. The admin must complete and record the refund before the order is cancelled.', 'warning');
    }
  } catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    flash('global', $e instanceof RuntimeException ? $e->getMessage() : 'Could not resolve this cancellation request. Please try again.', 'error');
  }
  redirect(APP_URL . '/cashier/preorders.php');
}

// Unlock orders locked by this cashier when they leave the page
// This is handled via beforeunload event in JS

$orders = $db->query(
  "SELECT o.id, o.order_number, o.status, o.total_amount, o.created_at, o.notes, o.delivery_location,
          o.locked_by, o.locked_at, o.lock_expire_at, o.pickup_time,
          COALESCE(s.full_name, f.full_name) AS customer_name,
          COALESCE(s.student_id_no, f.faculty_id_no) AS customer_id,
          p.payment_method, p.reference_number, p.recipient_name, p.recipient_number,
          p.gateway, p.payment_status AS pay_status, p.amount_paid,
          pp.id AS proof_id, pp.extracted_reference AS proof_extracted_reference,
          pp.ocr_available AS proof_ocr_available, pp.review_status AS proof_review_status, pp.review_note AS proof_review_note,
          EXISTS(SELECT 1 FROM inventory_order_deductions iod WHERE iod.order_id = o.id) AS inventory_accepted,
          cr.status AS cancellation_request_status, cr.reason AS cancellation_reason,
          c.full_name AS locked_by_name
   FROM orders o
   LEFT JOIN students s ON o.student_id = s.id
   LEFT JOIN faculty f ON o.faculty_id = f.id
   LEFT JOIN payments p ON o.id = p.order_id
   LEFT JOIN payment_proofs pp ON pp.id = (SELECT MAX(pp2.id) FROM payment_proofs pp2 WHERE pp2.payment_id = p.id)
   LEFT JOIN order_cancellation_requests cr ON cr.order_id = o.id
   LEFT JOIN cashiers c ON o.locked_by = c.id
   WHERE o.order_type = 'pre-order'
     AND o.status IN ('pending','preparing','ready')
   ORDER BY
     CASE
       WHEN o.pickup_time = 'ASAP' THEN 0
       WHEN o.pickup_time IS NULL OR o.pickup_time = '' THEN 2
       ELSE 1
     END ASC,
     CASE WHEN o.pickup_time IS NULL OR o.pickup_time = 'ASAP' OR o.pickup_time = '' THEN NULL ELSE STR_TO_DATE(o.pickup_time, '%H:%i') END ASC,
     FIELD(o.status,'ready','preparing','pending'),
     o.created_at ASC"
)->fetchAll();

$orderIds = array_values(array_unique(array_map(static fn($order) => (int) $order['id'], $orders)));
$itemLinesByOrder = array_fill_keys($orderIds, []);
if ($orderIds) {
  $itemsStmt = $db->prepare(
    'SELECT od.id AS detail_id, od.order_id, od.quantity, od.customization_note, od.sweetness_measure_snapshot, pr.name
       FROM order_details od
       JOIN products pr ON pr.id = od.product_id
      WHERE od.order_id IN (' . implode(',', array_fill(0, count($orderIds), '?')) . ')
      ORDER BY od.order_id, od.id'
  );
  $itemsStmt->execute($orderIds);
  $itemDetails = attachOrderLineAddonSnapshots($db, $itemsStmt->fetchAll(PDO::FETCH_ASSOC));
  foreach ($itemDetails as $item) {
    $addons = array_map(static fn($addon) => [
      'name' => (string) $addon['addon_name_snapshot'],
      'unit' => (string) $addon['measurement_unit_snapshot'],
      'measurement_amount' => (float) $addon['measurement_amount_snapshot'],
      'quantity_per_product' => (int) $addon['quantity_per_product'],
    ], $item['addons'] ?? []);
    $customization = trim((string) ($item['customization_note'] ?? ''));
    if ($addons) {
      $parts = array_filter(array_map('trim', explode(' · ', $customization)), static fn($part) => $part !== '' && !str_starts_with($part, '+'));
      $customization = implode(' · ', $parts);
    }
    $itemLinesByOrder[(int) $item['order_id']][] = [
      'name' => (string) $item['name'],
      'quantity' => (int) $item['quantity'],
      'customization' => $customization,
      'sweetness_measure' => (string) ($item['sweetness_measure_snapshot'] ?? ''),
      'addons' => $addons,
    ];
  }
}
foreach ($orders as &$order) $order['item_lines'] = $itemLinesByOrder[(int) $order['id']] ?? [];
unset($order);


$counts = ['pending' => 0, 'preparing' => 0, 'ready' => 0];
foreach ($orders as $o) $counts[$o['status']] = ($counts[$o['status']] ?? 0) + 1;

// Payment method icon + color map
$payIcons = [
  'GCash'          => ['icon' => 'fa-mobile-screen-button', 'label' => 'GCash'],
  'PayMaya'        => ['icon' => 'fa-wallet',               'label' => 'PayMaya'],
  'Online Banking' => ['icon' => 'fa-building-columns',     'label' => 'Bank Transfer'],
  'online'         => ['icon' => 'fa-credit-card',          'label' => 'Online'],
  'cash'           => ['icon' => 'fa-money-bill-wave',       'label' => 'Cash'],
];

layoutHeader('Pre-orders', '');
?>
<style>
  /* ── Pre-order queue ───────────────────────────────────────── */
  .queue-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(310px, 1fr));
    gap: var(--space-4);
  }

  .queue-qr-row {
    display: grid;
    grid-template-columns: 86px minmax(0, 1fr);
    gap: 10px;
    padding: 9px 0;
    border-bottom: 1px solid var(--border-color);
    font-size: 0.84rem;
  }

  .queue-qr-row:last-of-type {
    border-bottom: 0;
  }

  .queue-qr-label {
    color: var(--text-muted);
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .05em;
  }

  .queue-qr-value {
    min-width: 0;
    text-align: right;
    font-weight: 700;
    overflow-wrap: anywhere;
  }

  /* Status accent left-border */
  .order-card {
    background: var(--surface-color);
    border: 1.5px solid var(--border-color);
    border-radius: var(--radius-md);
    box-shadow: var(--shadow-sm);
    overflow: hidden;
    display: flex;
    flex-direction: column;
  }

  .order-card.status-ready {
    border-color: var(--status-ready-border);
  }

  .order-card.status-preparing {
    border-color: var(--status-preparing-border);
  }

  .order-card.status-pending {
    border-color: var(--status-pending-border);
  }

  /* Card header */
  .order-card-head {
    padding: var(--space-3) var(--space-4);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-3);
    border-bottom: 1px solid var(--border-color);
  }

  .order-card-head.status-ready {
    background: var(--status-ready-bg);
  }

  .order-card-head.status-preparing {
    background: var(--status-preparing-bg);
  }

  .order-card-head.status-pending {
    background: var(--status-pending-bg);
  }

  .order-number {
    font-size: 0.86rem;
    font-weight: 800;
    letter-spacing: -0.01em;
  }

  .order-time {
    font-size: 0.72rem;
    color: var(--text-muted);
  }

  /* Card body */
  .order-card-body {
    padding: var(--space-4);
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: var(--space-3);
  }

  /* Student row */
  .student-row {
    display: flex;
    align-items: center;
    gap: var(--space-3);
  }

  .student-avatar {
    width: 34px;
    height: 34px;
    border-radius: var(--radius-full);
    background: var(--surface-sunken);
    border: 1.5px solid var(--border-color);
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--text-muted);
    font-size: 13px;
    flex-shrink: 0;
  }

  .student-name {
    font-size: 0.88rem;
    font-weight: 700;
    color: var(--text-color);
  }

  .student-id {
    font-size: 0.72rem;
    color: var(--text-muted);
    margin-top: 1px;
    font-family: monospace;
    letter-spacing: 0.04em;
  }

  /* Items summary */
  .items-box {
    background: var(--surface-raised);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-xs);
    padding: var(--space-2) var(--space-3);
    font-size: 0.78rem;
    color: var(--text-secondary);
    line-height: 1.6;
  }

  .order-item-line+.order-item-line {
    margin-top: 8px;
    padding-top: 8px;
    border-top: 1px solid var(--border-color);
  }

  .order-item-name {
    color: var(--text-color);
    font-weight: 800;
    line-height: 1.4;
  }

  .order-item-options {
    margin-left: 14px;
    color: var(--text-muted);
    font-size: .72rem;
    line-height: 1.4;
  }

  .order-item-sweetness-measure {
    display: inline-flex;
    align-items: flex-start;
    gap: 6px;
    margin: 5px 0 0 14px;
    padding: 5px 9px;
    max-width: calc(100% - 14px);
    color: var(--primary-color);
    background: var(--primary-subtle);
    border: 1px solid color-mix(in srgb, var(--primary-color) 18%, transparent);
    border-radius: 8px;
    font-size: .75rem;
    font-weight: 700;
    line-height: 1.4;
    overflow-wrap: anywhere;
  }

  .order-item-sweetness-measure i {
    margin-top: 2px;
    flex: 0 0 auto;
  }

  .order-item-addons {
    display: grid;
    gap: 2px;
    margin: 3px 0 0 14px;
  }

  .order-item-addon {
    color: var(--primary-color);
    font-size: .72rem;
    font-weight: 700;
    line-height: 1.4;
  }

  /* Payment verification box — the KEY section */
  .payment-verify {
    border: 1.5px solid var(--border-color);
    border-radius: var(--radius-sm);
    overflow: hidden;
  }

  .payment-verify-header {
    background: var(--surface-raised);
    border-bottom: 1px solid var(--border-color);
    padding: 6px 12px;
    display: flex;
    align-items: center;
    gap: var(--space-2);
    font-size: 0.68rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.09em;
    color: var(--text-muted);
  }

  .payment-verify-header i {
    font-size: 11px;
    color: var(--primary-color);
  }

  .payment-verify-body {
    padding: var(--space-3) var(--space-3);
    display: grid;
    grid-template-columns: max-content minmax(0, 1fr);
    align-items: start;
    gap: 12px 16px;
  }

  .payment-method-badge {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    background: var(--surface-sunken);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-xs);
    padding: 4px 10px;
    font-size: 0.76rem;
    font-weight: 700;
    color: var(--text-secondary);
    white-space: nowrap;
    flex-shrink: 0;
  }

  .payment-method-badge i {
    font-size: 12px;
    color: var(--primary-color);
  }

  .ref-number-wrap {
    min-width: 0;
  }

  .payment-proof-panel {
    grid-column: 1 / -1;
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: 10px 14px;
    padding-top: 12px;
    border-top: 1px solid var(--border-color);
  }

  .payment-proof-copy {
    min-width: 0;
  }

  .payment-proof-copy .ref-label {
    margin-bottom: 4px;
  }

  .payment-proof-help {
    color: var(--text-muted);
    font-size: .72rem;
    line-height: 1.4;
  }

  .proof-review-form {
    grid-column: 1 / -1;
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: end;
    gap: 8px;
    width: 100%;
  }

  .proof-review-form label {
    grid-column: 1 / -1;
  }

  .proof-review-form .form-control {
    min-width: 0;
  }

  .proof-returned {
    grid-column: 1 / -1;
    margin: 0;
  }

  @media (max-width: 540px) {
    .payment-verify-body {
      grid-template-columns: minmax(0, 1fr);
    }

    .payment-proof-panel {
      grid-template-columns: minmax(0, 1fr);
    }

    .proof-review-form {
      grid-template-columns: minmax(0, 1fr);
    }

    .proof-review-form label {
      grid-column: auto;
    }

    .proof-review-form button,
    .payment-proof-panel>.btn {
      width: 100%;
      justify-content: center;
    }
  }

  .ref-label {
    font-size: 0.62rem;
    font-weight: 600;
    color: var(--text-muted);
    text-transform: uppercase;
    letter-spacing: 0.08em;
    margin-bottom: 2px;
  }

  .ref-number {
    font-family: 'Courier New', monospace;
    font-size: 0.92rem;
    font-weight: 700;
    color: var(--text-color);
    letter-spacing: 0.04em;
    word-break: break-all;
  }

  .ref-missing {
    font-size: 0.80rem;
    color: var(--status-cancelled);
    font-style: italic;
    font-weight: 500;
  }

  /* Total row */
  .order-total-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
  }

  .order-total-amount {
    font-size: 1.15rem;
    font-weight: 800;
    color: var(--primary-color);
    letter-spacing: -0.01em;
  }

  /* Notes */
  .order-notes {
    font-size: 0.76rem;
    color: var(--text-secondary);
    font-style: italic;
    padding: var(--space-2) var(--space-3);
    background: var(--accent-subtle);
    border: 1px solid rgba(240, 180, 41, 0.20);
    border-radius: var(--radius-xs);
  }

  .order-notes i {
    color: var(--accent-dark);
    margin-right: 4px;
  }

  /* Action footer */
  .order-card-foot {
    padding: var(--space-3) var(--space-4);
    border-top: 1px solid var(--border-color);
    background: var(--surface-raised);
    display: flex;
    gap: var(--space-2);
    align-items: center;
    flex-wrap: wrap;
  }

  .order-card-foot form {
    min-width: 0;
  }

  .cancellation-review-form {
    display: grid !important;
    grid-template-columns: minmax(0, 1fr);
    gap: var(--space-2);
    width: 100%;
  }

  .cancellation-review-form .btn {
    box-sizing: border-box;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    min-width: 0;
    min-height: 44px;
    padding: 10px 12px;
    line-height: 1.35;
    text-align: center;
    white-space: normal;
  }

  .cancellation-review-form .btn i {
    flex: 0 0 auto;
  }

  .cancellation-request-panel {
    margin-bottom: var(--space-3);
    padding: var(--space-3);
    color: #713b08;
    background: #fff7e8;
    border: 1px solid #edc780;
    border-left: 4px solid #d58b17;
    border-radius: var(--radius-xs);
  }

  .cancellation-request-heading {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.8rem;
    font-weight: 700;
  }

  .cancellation-request-heading i {
    flex: 0 0 auto;
  }

  .cancellation-reason-label {
    margin-top: 10px;
    color: #80521b;
    font-size: 0.68rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
  }

  .cancellation-reason {
    margin-top: 3px;
    color: #392710;
    font-size: 0.88rem;
    font-weight: 600;
    line-height: 1.5;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
  }

  .cancellation-request-help {
    margin-top: 8px;
    color: #80521b;
    font-size: 0.72rem;
    line-height: 1.45;
  }

  /* Verify warning on pending */
  .verify-notice {
    display: flex;
    align-items: flex-start;
    gap: var(--space-2);
    font-size: 0.74rem;
    color: var(--status-pending);
    padding: var(--space-2) var(--space-3);
    background: var(--status-pending-bg);
    border: 1px solid var(--status-pending-border);
    border-radius: var(--radius-xs);
    margin-bottom: var(--space-3);
    line-height: 1.5;
  }

  .verify-notice i {
    font-size: 12px;
    flex-shrink: 0;
    margin-top: 1px;
  }

  .verify-notice strong {
    font-weight: 700;
  }

  /* Locked order indicator */
  .locked-banner {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    padding: var(--space-2) var(--space-3);
    background: var(--status-pending-bg);
    border: 1px solid var(--status-pending-border);
    border-radius: var(--radius-xs);
    margin-bottom: var(--space-3);
    font-size: 0.74rem;
    color: var(--status-pending);
  }

  .locked-banner i {
    font-size: 12px;
  }

  .locked-banner strong {
    font-weight: 600;
  }

  /* Urgency states — same semantic colors as toasts/badges elsewhere,
     not a separate ad-hoc palette, so "danger" always means the same
     red across the whole app. */
  .order-card.urgency-warning {
    border-color: var(--color-warning-border);
    box-shadow: 0 0 0 2px var(--color-warning-bg);
  }

  .order-card.urgency-danger {
    border-color: var(--color-error-border);
    box-shadow: 0 0 0 3px var(--color-error-bg);
    animation: pulse-card 1.5s ease-in-out infinite;
  }

  @keyframes pulse-card {

    0%,
    100% {
      box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.15);
    }

    50% {
      box-shadow: 0 0 0 6px rgba(220, 38, 38, 0.25);
    }
  }

  /* Pickup time pill on card */
  .pickup-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 10px;
    border-radius: var(--radius-full);
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.02em;
    white-space: nowrap;
  }

  .pickup-pill.normal {
    background: var(--surface-raised);
    color: var(--text-secondary);
    border: 1px solid var(--border-color);
  }

  .pickup-pill.warning {
    background: var(--color-warning-bg);
    color: var(--color-warning);
    border: 1px solid var(--color-warning-border);
  }

  .pickup-pill.danger {
    background: var(--color-error-bg);
    color: var(--color-error);
    border: 1px solid var(--color-error-border);
  }

  .pickup-pill.asap {
    background: var(--color-success-bg);
    color: var(--color-success);
    border: 1px solid var(--color-success-border);
  }

  .countdown {
    font-variant-numeric: tabular-nums;
  }

  .page-header-actions {
    flex-wrap: wrap;
  }

  /* Locked card state */
  .order-card.is-locked {
    opacity: 0.72;
    pointer-events: none;
  }

  .order-card.is-locked .order-card-foot {
    background: var(--surface-sunken);
  }

  .order-card.is-locked .btn {
    opacity: 0.5;
    cursor: not-allowed;
  }

  /* Locked by me indicator */
  .locked-by-me {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 8px;
    background: var(--status-preparing-bg);
    border: 1px solid var(--status-preparing-border);
    border-radius: var(--radius-xs);
    font-size: 0.68rem;
    font-weight: 600;
    color: var(--status-preparing);
    margin-left: var(--space-2);
  }

  .locked-by-me i {
    font-size: 10px;
  }
</style>

<script>
  // Order locking system
  const currentCashierId = <?= $currentUser ?>;
  let lockedOrders = {}; // Track which orders are locked by whom

  // Poll for lock updates every 10 seconds
  function pollLockStatus() {
    fetch('<?= APP_URL ?>/api/order-lock.php?action=list', {
        headers: {
          'X-Requested-With': 'XMLHttpRequest'
        }
      })
      .then(r => r.json())
      .then(data => {
        if (data.success && data.locks) {
          lockedOrders = {};
          data.locks.forEach(lock => {
            lockedOrders[lock.id] = {
              locked_by: parseInt(lock.locked_by),
              locked_by_name: lock.locked_by_name,
              order_number: lock.order_number,
              status: lock.status
            };
          });
          console.log('Locked orders:', lockedOrders); // Debug
          updateLockIndicators();
        }
      })
      .catch(err => console.error('Failed to poll lock status:', err));
  }

  // Update visual indicators for locked orders
  function updateLockIndicators() {
    document.querySelectorAll('.order-card[data-order-id]').forEach(card => {
      const orderId = parseInt(card.dataset.orderId);
      const lockInfo = lockedOrders[orderId];
      const lockBanner = card.querySelector('.locked-banner:not([data-manual])');

      if (lockInfo && lockInfo.locked_by !== currentCashierId) {
        // Locked by someone else - show locked state
        card.classList.add('is-locked');
        if (!lockBanner) {
          const banner = document.createElement('div');
          banner.className = 'locked-banner';
          banner.innerHTML = `<i class="fa-solid fa-lock"></i><span>Being prepared by <strong>${escapeHtml(lockInfo.locked_by_name)}</strong></span>`;
          card.querySelector('.order-card-body').prepend(banner);
        } else {
          lockBanner.querySelector('strong').textContent = lockInfo.locked_by_name;
        }
      } else {
        // Not locked or locked by current cashier - allow interaction
        card.classList.remove('is-locked');
        if (lockBanner) {
          lockBanner.remove();
        }
      }
    });
  }

  // Lock order before action
  async function lockOrder(orderId) {
    try {
      const res = await fetch('<?= APP_URL ?>/api/order-lock.php?action=lock', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: `order_id=${orderId}`
      });
      const text = await res.text();
      try {
        return JSON.parse(text);
      } catch (e) {
        console.error('Invalid JSON response:', text);
        return {
          success: false,
          error: 'server_error',
          message: 'Server returned invalid response'
        };
      }
    } catch (err) {
      console.error('Lock request failed:', err);
      return {
        success: false,
        error: 'network_error',
        message: 'Network request failed'
      };
    }
  }

  // Unlock order
  async function unlockOrder(orderId) {
    navigator.sendBeacon(
      '<?= APP_URL ?>/api/order-lock.php?action=unlock',
      new URLSearchParams({
        order_id: orderId,
        csrf_token: document.querySelector('meta[name="csrf-token"]')?.content || ''
      })
    );
  }

  // Unlock all orders locked by this cashier when page closes
  window.addEventListener('beforeunload', () => {
    if (isSubmitting) return;

    Object.keys(lockedOrders).forEach(orderId => {
      if (
        lockedOrders[orderId].locked_by === currentCashierId &&
        !['preparing', 'ready'].includes(lockedOrders[orderId].status)
      ) {
        unlockOrder(orderId);
      }
    });
  });

  // Start polling
  setInterval(pollLockStatus, 10000);
  pollLockStatus(); // Initial load
</script>

<div class="page-header">
  <div>
    <div class="page-header-title">Pre-order Queue</div>
    <div class="page-header-sub"><?= count($orders) ?> active · <?= $counts['ready'] ?> ready to claim</div>
  </div>
  <div class="page-header-actions">
    <span id="queue-refresh-status" role="status" aria-live="polite" style="font-size:12px;color:var(--text-muted)">Auto refresh in 45s</span>
    <button type="button" class="btn btn-outline" id="queue-refresh-button" onclick="refreshPreordersNow()" aria-label="Refresh pre-orders now">
      <i class="fa-solid fa-rotate-right"></i> Refresh
    </button>
    <button type="button" class="btn btn-outline" onclick="openQueueQrModal()">
      <i class="fa-solid fa-qrcode"></i> Scan QR to hand over
    </button>
    <?php if ($counts['ready'] > 0): ?>
      <span class="badge badge-ready"><?= $counts['ready'] ?> ready</span>
    <?php endif; ?>
    <?php if ($counts['preparing'] > 0): ?>
      <span class="badge badge-preparing"><?= $counts['preparing'] ?> preparing</span>
    <?php endif; ?>
    <?php if ($counts['pending'] > 0): ?>
      <span class="badge badge-pending"><?= $counts['pending'] ?> pending</span>
    <?php endif; ?>
  </div>
</div>
<?php showFlash('global'); ?>

<div class="alert alert-info mb-5" style="margin-bottom:var(--space-5)">
  <i class="fa-solid fa-circle-info"></i>
  <div>
    <strong>How to verify payment:</strong> Orders marked <em>Paid online</em> were confirmed automatically by PayMongo. For manual GCash payments, check the reference and amount in the shop's <strong>GCash transaction history</strong>, then use <em>Verify Payment</em> before starting preparation. A customer screenshot alone is not confirmation. If a cancellation is requested, check the account first; if money arrived, send the request to the admin refund queue.
    At pickup, scan the customer's order QR, review the matched order, then confirm the handover.
  </div>
</div>

<?php if (empty($orders)): ?>
  <div class="card">
    <div class="empty-state">
      <i class="fa-solid fa-circle-check"></i>
      <h3>Queue is clear!</h3>
      <p>No active pre-orders right now.</p>
    </div>
  </div>
<?php else: ?>
  <div class="queue-grid">
    <?php foreach ($orders as $o):
      $pay = $payIcons[$o['payment_method']] ?? $payIcons['online'];
      $isLockedByOther = !empty($o['locked_by']) && $o['locked_by'] != $currentUser && strtotime($o['lock_expire_at'] ?? '') > time();
      $isLockedByMe = !empty($o['locked_by']) && $o['locked_by'] == $currentUser;

      // Per-card urgency
      date_default_timezone_set('Asia/Manila');
      $pt          = $o['pickup_time'] ?? '';
      $cardUrgency = '';
      $pillClass   = 'normal';
      $pillLabel   = '';
      $pillIcon    = 'fa-clock';
      if ($pt === 'ASAP') {
        $cardUrgency = ($o['status'] === 'pending') ? 'urgency-danger' : '';
        $pillClass   = 'asap';
        $pillLabel   = 'ASAP';
        $pillIcon    = 'fa-bolt';
      } elseif ($pt) {
        $pickupTs  = strtotime($pt);
        $diff      = $pickupTs - time();
        $pillLabel = date('g:i A', $pickupTs);
        if ($diff <= 0) {
          $cardUrgency = 'urgency-danger';
          $pillClass   = 'danger';
          $pillIcon    = 'fa-triangle-exclamation';
        } elseif ($diff <= 30 * 60) {
          $cardUrgency = 'urgency-warning';
          $pillClass   = 'warning';
          $pillIcon    = 'fa-hourglass-half';
        }
      }
    ?>
      <div class="order-card status-<?= e($o['status']) ?><?= $isLockedByOther ? ' is-locked' : '' ?> <?= $cardUrgency ?>"
        data-order-id="<?= $o['id'] ?>"
        data-status="<?= e($o['status']) ?>"
        data-pickup="<?= e($pt) ?>">

        <!-- Header -->
        <div class="order-card-head status-<?= e($o['status']) ?>">
          <div>
            <div class="order-number">
              <?= e($o['order_number']) ?>
              <?php if ($isLockedByMe): ?>
                <span class="locked-by-me"><i class="fa-solid fa-user-check"></i> You</span>
              <?php endif; ?>
            </div>
            <div class="order-time"><?= date('g:i A · M j', strtotime($o['created_at'])) ?></div>
          </div>
          <div style="display:flex;flex-direction:column;align-items:flex-end;gap:4px">
            <span class="badge badge-<?= e($o['status']) ?>"><?= ucfirst(e($o['status'])) ?></span>
            <?php if ($pillLabel): ?>
              <span class="pickup-pill <?= $pillClass ?>" data-countdown="<?= $pt !== 'ASAP' ? e($pt) : '' ?>">
                <i class="fa-solid <?= $pillIcon ?>"></i>
                <span class="countdown"><?= $pillLabel ?></span>
              </span>
            <?php endif; ?>
          </div>
        </div>

        <!-- Body -->
        <div class="order-card-body">

          <?php if ($isLockedByOther): ?>
            <!-- Locked by another cashier (server-side) -->
            <div class="locked-banner" data-manual="true">
              <i class="fa-solid fa-lock"></i>
              <span>Being prepared by <strong><?= e($o['locked_by_name']) ?></strong></span>
            </div>
          <?php endif; ?>

          <!-- Customer -->
          <div class="customer-row">
            <div class="customer-avatar"><i class="fa-solid fa-id-card"></i></div>
            <div>
              <div class="customer-name"><?= e($o['customer_name']) ?></div>
              <div class="customer-id"><?= e($o['customer_id']) ?></div>
            </div>
          </div>

          <!-- Items -->
          <div class="items-box">
            <?php foreach (($o['item_lines'] ?? []) as $itemLine): ?>
              <div class="order-item-line">
                <div class="order-item-name"><?= (int) $itemLine['quantity'] ?>× <?= e($itemLine['name']) ?></div>
                <?php if (!empty($itemLine['customization'])): ?>
                  <div class="order-item-options"><?= e($itemLine['customization']) ?></div>
                <?php endif; ?>
                <?php if (!empty($itemLine['sweetness_measure'])): ?>
                  <div class="order-item-sweetness-measure"><i class="fa-solid fa-droplet" aria-hidden="true"></i><span>Sweetness: <?= e($itemLine['sweetness_measure']) ?></span></div>
                <?php endif; ?>
                <?php if (!empty($itemLine['addons'])): ?>
                  <div class="order-item-addons">
                    <?php foreach ($itemLine['addons'] as $addon):
                      $perDrink = (float) $addon['measurement_amount'] * (int) $addon['quantity_per_product'];
                      $lineAmount = $perDrink * (int) $itemLine['quantity'];
                      $formatMeasure = static fn(float $amount): string => rtrim(rtrim(number_format($amount, 3, '.', ''), '0'), '.');
                    ?>
                      <div class="order-item-addon">+ <?= e($addon['name']) ?> · <?= e($formatMeasure($perDrink)) ?> <?= e($addon['unit']) ?> per drink<?php if ((int) $itemLine['quantity'] > 1): ?> (<?= e($formatMeasure($lineAmount)) ?> <?= e($addon['unit']) ?> total)<?php endif; ?></div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
            <?php if (empty($o['item_lines'])): ?><div>Items unavailable</div><?php endif; ?>
          </div>

          <!-- ★ Payment Verification Block ★ -->
          <div class="payment-verify">
            <div class="payment-verify-header">
              <i class="fa-solid fa-shield-check"></i> Payment Verification
            </div>
            <div class="payment-verify-body">
              <div class="payment-method-badge">
                <i class="fa-solid <?= $pay['icon'] ?>"></i>
                <?= $pay['label'] ?>
              </div>
              <div class="ref-number-wrap">
                <div class="ref-label">GCash reference number</div>
                <?php if (!empty($o['reference_number'])): ?>
                  <div class="ref-number"><?= e($o['reference_number']) ?></div>
                <?php else: ?>
                  <div class="ref-missing"><?= ($o['gateway'] ?? '') === 'paymongo' ? 'Awaiting online payment&hellip;' : 'No reference number' ?></div>
                <?php endif; ?>
                <?php if (!empty($o['recipient_number'])): ?>
                  <div class="ref-label" style="margin-top:8px">Paid to</div>
                  <div style="font-size:13px;font-weight:600"><?= e($o['recipient_name'] ?? '') ?> &middot; <?= e($o['recipient_number']) ?></div>
                <?php endif; ?>
              </div>
              <?php if (!empty($o['proof_id'])): ?>
                <div class="payment-proof-panel">
                  <div class="payment-proof-copy">
                    <div class="ref-label">Customer payment screenshot</div>
                    <div class="payment-proof-help"><?= !empty($o['proof_extracted_reference']) ? 'Reference detected · verify the amount and transaction in the GCash merchant account.' : 'Reference not detected · request a clearer screenshot before verifying.' ?></div>
                  </div>
                  <button type="button" class="btn btn-sm btn-outline" onclick="openPaymentProof(<?= (int) $o['proof_id'] ?>, '<?= e($o['order_number']) ?>')"><i class="fa-solid fa-image"></i> View receipt</button>
                  <?php if (($o['proof_review_status'] ?? '') === 'submitted' && ($o['pay_status'] ?? '') !== PAY_STATUS_PAID): ?>
                    <form method="POST" class="proof-review-form" data-confirm-message="Return this payment screenshot to the customer for correction? The payment will remain pending.">
                      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="reject_manual_payment_proof" value="1"><input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                      <label class="ref-label" for="proof-reason-<?= (int)$o['id'] ?>"><?= empty($o['proof_extracted_reference']) ? 'Reason · reference could not be read' : 'Reason to customer' ?></label>
                      <input id="proof-reason-<?= (int)$o['id'] ?>" class="form-control" name="proof_rejection_reason" maxlength="255" placeholder="e.g. Screenshot is unclear" required>
                      <button type="submit" class="btn btn-sm btn-outline"><i class="fa-solid fa-rotate"></i> Request clearer proof</button>
                    </form>
                  <?php elseif (($o['proof_review_status'] ?? '') === 'rejected'): ?>
                    <div class="verify-notice proof-returned"><strong>Returned to customer:</strong> <?= e($o['proof_review_note'] ?? 'Replacement screenshot requested.') ?></div>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </div>
          </div>

          <!-- Verify notice (only on pending) -->
          <?php if ($o['status'] === STATUS_PENDING): ?>
            <?php $isGateway = ($o['gateway'] ?? '') === 'paymongo';
            $gwPaid = $isGateway && ($o['pay_status'] ?? '') === PAY_STATUS_PAID; ?>
            <?php if ($gwPaid): ?>
              <div class="verify-notice" style="background:#e8f5e9;color:#1b5e20;border-color:#a5d6a7">
                <i class="fa-solid fa-circle-check"></i>
                <div><strong>Paid online:</strong> GCash payment was confirmed automatically. No need to check a reference number.</div>
              </div>
            <?php elseif ($isGateway): ?>
              <div class="verify-notice">
                <i class="fa-solid fa-hourglass-half"></i>
                <div><strong>Waiting for payment:</strong> The customer has not finished paying online yet. You can start this order once it shows as paid.</div>
              </div>
            <?php else: ?>
              <div class="verify-notice">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <div><strong>Verify payment first:</strong> Check this reference number and exact amount in the shop's <?= $pay['label'] ?> transaction history, then mark it verified before preparation.</div>
              </div>
              <?php if (time() - strtotime((string) $o['created_at']) >= MANUAL_GCASH_REVIEW_MINUTES * 60): ?>
                <div class="verify-notice" style="margin-top:8px;background:#fff4e5;color:#7a3e00;border-color:#f0c36d"><i class="fa-solid fa-clock"></i>
                  <div><strong>Needs review:</strong> This order has been pending more than <?= (int) MANUAL_GCASH_REVIEW_MINUTES ?> minutes. Check the account before cancelling; the system will not assume whether the money arrived.</div>
                </div>
              <?php endif; ?>
            <?php endif; ?>
          <?php endif; ?>

          <?php if (($o['cancellation_request_status'] ?? '') === 'pending' && !empty($o['inventory_accepted'])): ?>
            <button type="button" class="btn btn-warning btn-sm flex-1" disabled><i class="fa-solid fa-lock"></i> Stock deducted — cancellation unavailable</button>
            <button class="btn btn-ghost btn-sm" name="decision" value="reject" type="submit">Decline request</button>
          <?php elseif (($o['cancellation_request_status'] ?? '') === 'pending'): ?>
            <div class="cancellation-request-panel" role="note" aria-label="Customer cancellation request">
              <div class="cancellation-request-heading"><i class="fa-solid fa-circle-exclamation"></i><span>Customer requested cancellation</span></div>
              <div class="cancellation-reason-label">Reason from customer</div>
              <div class="cancellation-reason"><?= e(trim((string) ($o['cancellation_reason'] ?? '')) ?: 'No reason provided.') ?></div>
              <div class="cancellation-request-help">Check the payment transaction history before choosing an outcome.</div>
            </div>
          <?php elseif (($o['cancellation_request_status'] ?? '') === 'refund_required'): ?>
            <div class="verify-notice" style="background:#fff4e5;color:#7a3e00;border-color:#f0c36d">
              <i class="fa-solid fa-rotate-left"></i>
              <div><strong>Refund review required:</strong> This order is blocked from preparation until an admin records the completed refund.</div>
            </div>
          <?php endif; ?>

          <!-- Notes -->
          <?php if (!empty($o['notes'])): ?>
            <div class="order-notes">
              <i class="fa-solid fa-note-sticky"></i><?= e($o['notes']) ?>
            </div>
          <?php endif; ?>
          <?php if (!empty($o['delivery_location'])): ?>
            <div class="order-notes" style="border-color:#b87936;background:#fff8ed">
              <i class="fa-solid fa-location-dot"></i><strong>Deliver to:</strong> <?= e($o['delivery_location']) ?>
            </div>
          <?php endif; ?>

          <!-- Total -->
          <div class="order-total-row">
            <span style="font-size:0.74rem;font-weight:600;color:var(--text-muted);text-transform:uppercase;letter-spacing:0.06em">Order Total</span>
            <span class="order-total-amount"><?= peso($o['total_amount']) ?></span>
          </div>

        </div><!-- /body -->

        <!-- Actions footer -->
        <div class="order-card-foot">
          <form method="POST" class="<?= ($o['status'] === STATUS_PENDING && ($o['cancellation_request_status'] ?? '') === 'pending') ? 'cancellation-review-form' : '' ?>" style="display:flex;gap:var(--space-2);flex:1;flex-wrap:wrap" id="order-form-<?= $o['id'] ?>">
            <?= csrfField() ?>
            <input type="hidden" name="update_status" value="1">
            <input type="hidden" name="order_id" value="<?= $o['id'] ?>">

            <?php if ($o['status'] === STATUS_PENDING): ?>
              <?php $gwUnpaid = ($o['gateway'] ?? '') === 'paymongo' && ($o['pay_status'] ?? '') !== PAY_STATUS_PAID; ?>
              <?php if (($o['cancellation_request_status'] ?? '') === 'pending'): ?>
                <input type="hidden" name="resolve_cancellation" value="1">
                <?php if (($o['pay_status'] ?? '') === PAY_STATUS_PAID && (float) ($o['amount_paid'] ?? 0) > 0): ?>
                  <button class="btn btn-warning btn-sm flex-1" name="decision" value="refund" type="submit"><i class="fa-solid fa-rotate-left"></i> Payment received — admin refund</button>
                <?php else: ?>
                  <button class="btn btn-danger btn-sm flex-1" name="decision" value="unpaid" type="submit"><i class="fa-solid fa-ban"></i> No payment received / no refund due — cancel</button>
                  <?php if (($o['pay_status'] ?? '') !== PAY_STATUS_PAID): ?><button class="btn btn-warning btn-sm flex-1" name="decision" value="refund" type="submit"><i class="fa-solid fa-rotate-left"></i> Payment received — admin refund</button><?php endif; ?>
                <?php endif; ?>
                <button class="btn btn-ghost btn-sm" name="decision" value="reject" type="submit">Decline request</button>
              <?php elseif (($o['cancellation_request_status'] ?? '') === 'refund_required'): ?>
                <button type="button" class="btn btn-warning btn-sm flex-1" disabled><i class="fa-solid fa-hourglass-half"></i> Awaiting admin refund</button>
              <?php elseif ($gwUnpaid): ?>
                <button type="button" class="btn btn-primary btn-sm flex-1" disabled>
                  <i class="fa-solid fa-hourglass-half"></i> Awaiting payment
                </button>
              <?php elseif (($o['gateway'] ?? '') !== 'paymongo' && ($o['pay_status'] ?? '') !== PAY_STATUS_PAID): ?>
                <input type="hidden" name="verify_manual_payment" value="1">
                <button type="button" class="btn btn-primary btn-sm flex-1" onclick="handleVerifyPayment(<?= $o['id'] ?>, '<?= e($o['order_number']) ?>')">
                  <i class="fa-solid fa-shield-check"></i> Verify Payment
                </button>
              <?php elseif (empty($o['inventory_accepted'])): ?>
                <button type="button" class="btn btn-primary btn-sm flex-1" onclick="handleAcceptOrder(<?= $o['id'] ?>, '<?= e($o['order_number']) ?>', '<?= e($pay['label']) ?>', <?= ($o['pay_status'] ?? '') === PAY_STATUS_PAID ? 'true' : 'false' ?>)">
                  <i class="fa-solid fa-circle-check"></i> Accept & Deduct Stock
                </button>
              <?php else: ?>
                <button type="button" class="btn btn-accent btn-sm flex-1" onclick="handleStartPreparing(<?= $o['id'] ?>, '<?= e($o['order_number']) ?>', '<?= e($pay['label']) ?>', true)">
                  <i class="fa-solid fa-fire"></i> Start Preparing
                </button>
              <?php endif; ?>

            <?php elseif ($o['status'] === STATUS_PREPARING): ?>
              <button type="button" class="btn btn-accent btn-sm flex-1" onclick="handleMarkReady(<?= $o['id'] ?>, '<?= e($o['order_number']) ?>')">
                <i class="fa-solid fa-bell"></i> Mark Ready
              </button>

            <?php elseif ($o['status'] === STATUS_READY): ?>
              <button type="button" class="btn btn-success btn-sm flex-1"
                onclick="openQueueQrModal()">
                <i class="fa-solid fa-qrcode"></i> Scan QR to hand over
              </button>
            <?php endif; ?>


            <?php if ($o['status'] === STATUS_PENDING && empty($o['inventory_accepted']) && !in_array(($o['cancellation_request_status'] ?? ''), ['pending', 'refund_required'], true)): ?>
              <button type="button" class="btn btn-danger btn-sm" onclick="handleCancelOrder(<?= $o['id'] ?>, '<?= e($o['order_number']) ?>', <?= ($o['pay_status'] ?? '') === PAY_STATUS_PAID ? 'true' : 'false' ?>)" title="Cancel order">
                <i class="fa-solid fa-xmark"></i>
              </button>
            <?php endif; ?>

          </form>
        </div>

      </div><!-- /order-card -->
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<!-- Scan QR without selecting an order card; the signed QR identifies it. -->
<div class="modal-overlay hidden" id="queue-qr-modal">
  <div class="modal" style="max-width:520px">
    <div class="modal-header">
      <div class="modal-title"><i class="fa-solid fa-qrcode"></i> Scan customer QR</div>
      <button type="button" class="modal-close" onclick="closeQueueQrModal()" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="modal-body">
      <p style="font-size:0.85rem;color:var(--text-muted);margin-bottom:12px">Scan the QR shown by the customer. The matching order will appear here for review before you hand it over.</p>
      <div id="queueQrCameraBox" style="position:relative;overflow:hidden;border-radius:var(--radius-md);background:#111;min-height:220px;display:flex;align-items:center;justify-content:center">
        <div id="queueQrPlaceholder" style="color:#ddd;text-align:center;padding:28px">
          <i class="fa-solid fa-camera" style="font-size:2rem;display:block;margin-bottom:10px"></i>
          Camera is off
        </div>
        <video id="queueQrVideo" autoplay playsinline muted style="display:none;width:100%;max-height:55vh;object-fit:cover"></video>
        <canvas id="queueQrCanvas" hidden></canvas>
      </div>
      <div id="queueQrStatus" class="alert alert-info" role="status" style="margin-top:12px">Camera is off. Start the camera to scan.</div>
      <div style="display:flex;gap:8px;margin-top:12px">
        <button type="button" class="btn btn-primary flex-1" id="queueQrStart" onclick="startQueueQrCamera()"><i class="fa-solid fa-camera"></i> Start Camera</button>
        <button type="button" class="btn btn-ghost flex-1" id="queueQrStop" onclick="stopQueueQrCamera()" hidden><i class="fa-solid fa-stop"></i> Stop Camera</button>
      </div>
      <section id="queueQrReview" class="card" style="margin-top:16px;padding:16px" hidden>
        <h3 id="queueQrReviewTitle" style="margin:0 0 10px">Review matched order</h3>
        <div class="queue-qr-row"><span class="queue-qr-label">Order</span><span class="queue-qr-value" id="queueQrOrderNumber"></span></div>
        <div class="queue-qr-row"><span class="queue-qr-label">Customer</span><span class="queue-qr-value" id="queueQrCustomer"></span></div>
        <div class="queue-qr-row"><span class="queue-qr-label">Items</span><span class="queue-qr-value" id="queueQrItems"></span></div>
        <div class="queue-qr-row"><span class="queue-qr-label">Total</span><span class="queue-qr-value" id="queueQrTotal"></span></div>
        <div id="queueQrReviewActions" style="display:flex;gap:8px;margin-top:14px">
          <button type="button" class="btn btn-ghost flex-1" onclick="resetQueueQrReview()">Scan again</button>
          <button type="button" class="btn btn-success flex-1" id="queueQrConfirm" onclick="confirmQueueQrHandover()"><i class="fa-solid fa-check"></i> Confirm Handover</button>
        </div>
      </section>
    </div>
  </div>
</div>

<div class="modal-overlay hidden" id="payment-proof-modal" role="dialog" aria-modal="true" aria-labelledby="payment-proof-title" onclick="if(event.target===this)closePaymentProof()">
  <div class="modal" style="width:min(760px,100%);overflow:hidden">
    <div class="modal-header">
      <div class="modal-title" id="payment-proof-title"><i class="fa-solid fa-receipt"></i> GCash receipt <span id="payment-proof-order" style="color:var(--text-muted);font-size:.8rem"></span></div>
      <button type="button" class="modal-close" onclick="closePaymentProof()" aria-label="Close receipt"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div style="padding:16px;background:var(--surface-sunken);text-align:center;min-height:160px;display:grid;place-items:center">
      <img id="payment-proof-image" alt="Customer GCash transaction screenshot" style="display:block;max-width:100%;max-height:72vh;object-fit:contain;border-radius:8px">
      <div id="payment-proof-image-error" role="status" hidden style="color:var(--text-muted);font-size:.9rem">Receipt image could not be loaded. Close this window and try again.</div>
    </div>
  </div>
</div>

<script src="<?= APP_URL ?>/../assets/js/jsQR.min.js"></script>
<script>
  // Modal-based handlers for order actions
  let isSubmitting = false;
  let queueQrStream = null;
  let queueQrFrame = null;
  let queueQrBusy = false;
  let pendingQueueQrData = null;
  const queueQrVideo = document.getElementById('queueQrVideo');
  const queueQrCanvas = document.getElementById('queueQrCanvas');
  const queueQrContext = queueQrCanvas.getContext('2d', {
    willReadFrequently: true
  });

  async function handleStartPreparing(orderId, orderNumber, paymentMethod, autoPaid = false) {
    // First try to lock the order
    const lockRes = await lockOrder(orderId);
    console.log('Lock result:', lockRes);

    if (!lockRes.success) {
      if (lockRes.error === 'order_locked') {
        showLockedOrderModal({
          locked_by_name: lockRes.locked_by_name,
          order_number: orderNumber
        });
      } else {
        alertModal(lockRes.message || 'Could not lock order', {
          title: 'Error',
          icon: 'fa-circle-xmark',
          iconColor: 'danger'
        });
      }
      return;
    }

    // Show verification modal
    const confirmed = autoPaid ? true : await confirmModal(
      `Have you verified the <strong>${paymentMethod}</strong> reference number for order <strong>${orderNumber}</strong>?`, {
        title: 'Verify Payment',
        icon: 'fa-shield-check',
        iconColor: 'warning',
        confirmText: 'Yes, verified'
      }
    );

    if (confirmed) {
      document.querySelector(`#order-form-${orderId} input[name="new_status"]`)?.remove();
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'new_status';
      input.value = 'preparing';
      document.querySelector(`#order-form-${orderId}`).appendChild(input);
      isSubmitting = true;
      document.querySelector(`#order-form-${orderId}`).submit();
    } else {
      // Unlock the order if cancelled
      unlockOrder(orderId);
    }
  }

  async function handleAcceptOrder(orderId, orderNumber, paymentMethod, autoPaid = false) {
    const lockRes = await lockOrder(orderId);
    if (!lockRes.success) {
      if (lockRes.error === 'order_locked') showLockedOrderModal({
        locked_by_name: lockRes.locked_by_name,
        order_number: orderNumber
      });
      else alertModal(lockRes.message || 'Could not lock order', {
        title: 'Error',
        icon: 'fa-circle-xmark',
        iconColor: 'danger'
      });
      return;
    }
    const confirmed = autoPaid ? true : await confirmModal(
      `Confirm that you verified the <strong>${paymentMethod}</strong> payment for order <strong>${orderNumber}</strong>. Stock will be deducted when you accept it.`, {
        title: 'Accept Order',
        icon: 'fa-circle-check',
        iconColor: 'warning',
        confirmText: 'Accept & Deduct Stock'
      }
    );
    if (confirmed) {
      const form = document.querySelector(`#order-form-${orderId}`);
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'accept_order';
      input.value = '1';
      form.appendChild(input);
      isSubmitting = true;
      form.submit();
    } else {
      unlockOrder(orderId);
    }
  }

  async function handleVerifyPayment(orderId, orderNumber) {
    const confirmed = await confirmModal(
      `Confirm that you checked the shop's GCash transaction history and received the exact amount for order <strong>${orderNumber}</strong>.`, {
        title: 'Verify GCash Payment',
        icon: 'fa-shield-check',
        iconColor: 'warning',
        confirmText: 'Yes, payment received'
      }
    );
    if (confirmed) {
      isSubmitting = true;
      document.querySelector(`#order-form-${orderId}`).submit();
    }
  }

  async function handleMarkReady(orderId, orderNumber) {
    // Refresh/assert lock before proceeding
    const lockRes = await lockOrder(orderId);
    if (!lockRes.success) {
      if (lockRes.error === 'order_locked') {
        showLockedOrderModal({
          locked_by_name: lockRes.locked_by_name,
          order_number: orderNumber
        });
      } else {
        alertModal(lockRes.message || 'Could not lock order', {
          title: 'Error',
          icon: 'fa-circle-xmark',
          iconColor: 'danger'
        });
      }
      return;
    }

    const confirmed = await confirmModal(
      `Mark order <strong>${orderNumber}</strong> as ready for pickup?`, {
        title: 'Mark Ready',
        icon: 'fa-bell',
        iconColor: 'info',
        confirmText: 'Yes, mark ready',
        confirmClass: 'btn-accent'
      }
    );

    if (confirmed) {
      document.querySelector(`#order-form-${orderId} input[name="new_status"]`)?.remove();
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'new_status';
      input.value = 'ready';
      document.querySelector(`#order-form-${orderId}`).appendChild(input);
      isSubmitting = true;
      document.querySelector(`#order-form-${orderId}`).submit();
    } else {
      unlockOrder(orderId); // release if they cancel
    }
  }

  function openQueueQrModal() {
    const modal = document.getElementById('queue-qr-modal');
    modal.classList.remove('hidden');
    document.getElementById('queueQrReview').hidden = true;
    document.getElementById('queueQrStart').hidden = false;
    document.getElementById('queueQrStop').hidden = true;
    setQueueQrStatus('Starting camera…');
    startQueueQrCamera();
  }

  function closeQueueQrModal() {
    stopQueueQrCamera();
    pendingQueueQrData = null;
    queueQrBusy = false;
    document.getElementById('queue-qr-modal').classList.add('hidden');
  }

  function openPaymentProof(proofId, orderNumber) {
    const modal = document.getElementById('payment-proof-modal');
    const image = document.getElementById('payment-proof-image');
    const error = document.getElementById('payment-proof-image-error');
    error.hidden = true;
    error.style.display = 'none';
    image.style.display = 'block';
    image.onerror = () => {
      image.style.display = 'none';
      error.hidden = false;
      error.style.display = 'block';
    };
    image.src = `<?= APP_URL ?>/api/payment-proof-image.php?proof_id=${encodeURIComponent(proofId)}`;
    document.getElementById('payment-proof-order').textContent = `· ${orderNumber}`;
    modal.classList.remove('hidden');
    modal.querySelector('.modal-close').focus();
  }

  function closePaymentProof() {
    const modal = document.getElementById('payment-proof-modal');
    modal.classList.add('hidden');
    const image = document.getElementById('payment-proof-image');
    image.removeAttribute('src');
    image.style.display = 'none';
  }

  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !document.getElementById('payment-proof-modal').classList.contains('hidden')) closePaymentProof();
  });

  document.getElementById('queue-qr-modal').addEventListener('click', function(event) {
    if (event.target === this) closeQueueQrModal();
  });
  document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape' && !document.getElementById('queue-qr-modal').classList.contains('hidden')) {
      closeQueueQrModal();
    }
  });

  function setQueueQrStatus(message, type = 'info') {
    const status = document.getElementById('queueQrStatus');
    status.className = `alert alert-${type}`;
    status.textContent = message;
  }

  async function startQueueQrCamera() {
    if (queueQrStream) return;
    if (!navigator.mediaDevices?.getUserMedia || typeof jsQR !== 'function') {
      setQueueQrStatus('Camera scanning is not available in this browser. Use a camera-enabled device to scan the order QR.', 'danger');
      return;
    }
    setQueueQrStatus('Requesting camera access…');
    try {
      queueQrStream = await navigator.mediaDevices.getUserMedia({
        video: {
          facingMode: {
            ideal: 'environment'
          },
          width: {
            ideal: 1280
          }
        }
      });
      queueQrVideo.srcObject = queueQrStream;
      await new Promise((resolve, reject) => {
        if (queueQrVideo.readyState >= 1) return resolve();
        queueQrVideo.onloadedmetadata = resolve;
        queueQrVideo.onerror = reject;
        setTimeout(() => reject(new Error('Camera did not start in time.')), 10000);
      });
      await queueQrVideo.play();
      document.getElementById('queueQrPlaceholder').hidden = true;
      queueQrVideo.style.display = 'block';
      document.getElementById('queueQrStart').hidden = true;
      document.getElementById('queueQrStop').hidden = false;
      setQueueQrStatus('Scanning… point the camera at the customer’s order QR code.');
      queueQrFrame = requestAnimationFrame(scanQueueQrFrame);
    } catch (error) {
      stopQueueQrCamera();
      const message = error.name === 'NotAllowedError' ?
        'Camera permission was denied. Allow camera access, then try again.' :
        error.name === 'NotFoundError' ?
        'No camera was found on this device.' :
        error.message || 'Could not start the camera.';
      setQueueQrStatus(message, 'danger');
    }
  }

  function stopQueueQrCamera() {
    if (queueQrFrame) cancelAnimationFrame(queueQrFrame);
    queueQrFrame = null;
    if (queueQrStream) queueQrStream.getTracks().forEach(track => track.stop());
    queueQrStream = null;
    if (queueQrVideo) {
      queueQrVideo.pause();
      queueQrVideo.srcObject = null;
      queueQrVideo.style.display = 'none';
    }
    const placeholder = document.getElementById('queueQrPlaceholder');
    if (placeholder) placeholder.hidden = false;
    const stop = document.getElementById('queueQrStop');
    if (stop) stop.hidden = true;
    const start = document.getElementById('queueQrStart');
    if (start) start.hidden = false;
  }

  function scanQueueQrFrame() {
    if (!queueQrStream) return;
    if (!queueQrBusy && queueQrVideo.readyState >= 2 && queueQrVideo.videoWidth > 0) {
      queueQrCanvas.width = queueQrVideo.videoWidth;
      queueQrCanvas.height = queueQrVideo.videoHeight;
      queueQrContext.drawImage(queueQrVideo, 0, 0, queueQrCanvas.width, queueQrCanvas.height);
      const pixels = queueQrContext.getImageData(0, 0, queueQrCanvas.width, queueQrCanvas.height);
      const code = jsQR(pixels.data, pixels.width, pixels.height, {
        inversionAttempts: 'attemptBoth'
      });
      if (code?.data) {
        queueQrBusy = true;
        pendingQueueQrData = code.data;
        stopQueueQrCamera();
        verifyQueueQr(code.data);
        return;
      }
    }
    queueQrFrame = requestAnimationFrame(scanQueueQrFrame);
  }

  async function postQueueQr(endpoint, qrData) {
    const body = new FormData();
    body.append('qr_data', qrData);
    body.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.content || '');
    const response = await fetch(endpoint, {
      method: 'POST',
      body
    });
    const text = await response.text();
    try {
      return JSON.parse(text);
    } catch {
      throw new Error('The server returned an unreadable response.');
    }
  }

  async function verifyQueueQr(qrData) {
    setQueueQrStatus('QR detected. Looking up the matching order…');
    try {
      const result = await postQueueQr('<?= APP_URL ?>/api/qr-verify.php', qrData);
      if (!result.success) {
        queueQrBusy = false;
        pendingQueueQrData = null;
        setQueueQrStatus(result.message || 'This QR code could not be verified.', 'danger');
        return;
      }
      const order = result.order;
      document.getElementById('queueQrOrderNumber').textContent = order.order_number || '—';
      document.getElementById('queueQrCustomer').textContent = order.customer_name || '—';
      document.getElementById('queueQrItems').textContent = order.items || '—';
      document.getElementById('queueQrTotal').textContent = '₱' + Number(order.total_amount || 0).toLocaleString('en-PH', {
        minimumFractionDigits: 2
      });
      document.getElementById('queueQrReviewTitle').textContent = 'Review matched order';
      document.getElementById('queueQrReviewActions').hidden = false;
      document.getElementById('queueQrConfirm').disabled = false;
      document.getElementById('queueQrReview').hidden = false;
      document.getElementById('queueQrStart').hidden = true;
      setQueueQrStatus('Order verified. Check the customer and items before confirming handover.', 'success');
    } catch (error) {
      queueQrBusy = false;
      pendingQueueQrData = null;
      setQueueQrStatus(error.message || 'Could not verify this QR. Check your connection and try again.', 'danger');
    }
  }

  function resetQueueQrReview() {
    pendingQueueQrData = null;
    queueQrBusy = false;
    document.getElementById('queueQrReview').hidden = true;
    startQueueQrCamera();
  }

  async function confirmQueueQrHandover() {
    if (!pendingQueueQrData) return;
    const button = document.getElementById('queueQrConfirm');
    button.disabled = true;
    setQueueQrStatus('Confirming handover…');
    try {
      const result = await postQueueQr('<?= APP_URL ?>/api/qr-claim.php', pendingQueueQrData);
      if (!result.success) {
        button.disabled = false;
        setQueueQrStatus(result.message || 'Could not claim this order. Scan the current QR and try again.', 'danger');
        return;
      }
      pendingQueueQrData = null;
      document.getElementById('queueQrReviewTitle').textContent = 'Order claimed';
      document.getElementById('queueQrReviewActions').hidden = true;
      setQueueQrStatus('Handover confirmed. Give the displayed items to the customer.', 'success');
      window.setTimeout(() => {
        closeQueueQrModal();
        window.location.reload();
      }, 1400);
    } catch (error) {
      button.disabled = false;
      setQueueQrStatus(error.message || 'Network error while claiming the order.', 'danger');
    }
  }

  window.addEventListener('beforeunload', stopQueueQrCamera);

  async function handleCancelOrder(orderId, orderNumber, paymentAlreadyVerified = false) {
    const confirmed = await confirmModal(
      paymentAlreadyVerified ?
      `Cancel order <strong>${orderNumber}</strong>? The payment is recorded as received, so this will send it to the admin refund queue. A refund is not automatic.` :
      `Cancel order <strong>${orderNumber}</strong>? First confirm that no payment was received. If money arrived, choose the payment received option and route it for admin refund review.`, {
        title: 'Cancel Order',
        icon: 'fa-triangle-exclamation',
        iconColor: 'danger',
        confirmText: 'Yes, cancel order',
        danger: true
      }
    );

    if (confirmed) {
      document.querySelector(`#order-form-${orderId} input[name="new_status"]`)?.remove();
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'new_status';
      input.value = 'cancelled';
      document.querySelector(`#order-form-${orderId}`).appendChild(input);
      isSubmitting = true;
      document.querySelector(`#order-form-${orderId}`).submit();
    }
  }

  /* ── Live countdown on pickup pills ──────────────── */
  function updateCountdowns() {
    document.querySelectorAll('.pickup-pill[data-countdown]').forEach(pill => {
      const timeStr = pill.dataset.countdown;
      if (!timeStr) return;

      const now = new Date();
      const [h, m] = timeStr.split(':').map(Number);
      const target = new Date();
      target.setHours(h, m, 0, 0);
      const diff = Math.floor((target - now) / 1000); // seconds

      const card = pill.closest('.order-card');
      const label = pill.querySelector('.countdown');
      const icon = pill.querySelector('i');

      if (diff <= 0) {
        // Overdue
        const abs = Math.abs(diff);
        const mm = String(Math.floor(abs / 60)).padStart(2, '0');
        const ss = String(abs % 60).padStart(2, '0');
        label.textContent = `${mm}:${ss} overdue`;
        pill.className = 'pickup-pill danger';
        icon.className = 'fa-solid fa-triangle-exclamation';
        card?.classList.remove('urgency-warning');
        card?.classList.add('urgency-danger');
      } else if (diff <= 30 * 60) {
        // Urgent — show countdown
        const mm = String(Math.floor(diff / 60)).padStart(2, '0');
        const ss = String(diff % 60).padStart(2, '0');
        label.textContent = `${mm}:${ss} left`;
        pill.className = 'pickup-pill warning';
        icon.className = 'fa-solid fa-hourglass-half';
        card?.classList.add('urgency-warning');
        card?.classList.remove('urgency-danger');
      } else {
        // Normal — show formatted time
        label.textContent = target.toLocaleTimeString('en-PH', {
          hour: 'numeric',
          minute: '2-digit'
        });
        pill.className = 'pickup-pill normal';
        icon.className = 'fa-solid fa-clock';
        card?.classList.remove('urgency-warning', 'urgency-danger');
      }
    });
  }

  // Tick every second for countdown accuracy
  setInterval(updateCountdowns, 1000);
  updateCountdowns();

  /* ── Auto-refresh the queue without interrupting cashier actions ── */
  const queueRefreshInterval = 45000;
  let queueRefreshAt = Date.now() + queueRefreshInterval;
  let queueLastInteractionAt = Date.now();

  function deferQueueRefresh() {
    queueLastInteractionAt = Date.now();
    queueRefreshAt = queueLastInteractionAt + queueRefreshInterval;
  }

  function queueHasActiveWork() {
    const qrModal = document.getElementById('queue-qr-modal');
    const activeElement = document.activeElement;
    const focusInField = activeElement && activeElement.matches('input, textarea, select, [contenteditable="true"]');
    const anotherModalOpen = document.querySelector('.modal-overlay:not(.hidden):not([hidden])');
    return isSubmitting || Boolean(queueQrStream) || Boolean(qrModal && !qrModal.classList.contains('hidden')) || Boolean(anotherModalOpen) || Boolean(focusInField);
  }

  function refreshPreordersNow() {
    if (queueHasActiveWork()) {
      const status = document.getElementById('queue-refresh-status');
      if (status) status.textContent = 'Finish the active action before refreshing';
      deferQueueRefresh();
      return;
    }
    window.location.reload();
  }

  ['pointerdown', 'keydown', 'input', 'change'].forEach(eventName => {
    document.addEventListener(eventName, deferQueueRefresh, true);
  });

  setInterval(() => {
    const status = document.getElementById('queue-refresh-status');
    const remaining = Math.max(0, Math.ceil((queueRefreshAt - Date.now()) / 1000));
    if (remaining > 0) {
      if (status) status.textContent = `Auto refresh in ${remaining}s`;
      return;
    }
    if (document.visibilityState !== 'visible' || Date.now() - queueLastInteractionAt < 5000 || queueHasActiveWork()) {
      if (status) status.textContent = 'Refresh waiting for the current action to finish';
      return;
    }
    window.location.reload();
  }, 1000);
</script>
<?php layoutFooter(); ?>