<?php
// ============================================================
// public/api/checkout.php
//
// Replaces the checkout half of student/cart.php and faculty/cart.php.
// Called via fetch() from the cart sidebar on the unified menu page.
// Works for both ROLE_STUDENT and ROLE_FACULTY — the only difference
// between the two is which FK column on `orders` gets the user's id.
// ============================================================

// Keep PHP diagnostics out of this JSON endpoint's response body. Warnings
// and deprecations are still recorded in the PHP error log.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/../../config/init.php';
ini_set('display_errors', '0');
require_once __DIR__ . '/../../includes/loyalty.php';
require_once __DIR__ . '/../../includes/inventory.php';
require_once __DIR__ . '/../../includes/order-pricing.php';
require_once __DIR__ . '/../../includes/manual-gcash.php';
header('Content-Type: application/json');

if (!isLoggedIn() || !in_array(currentRole(), [ROLE_STUDENT, ROLE_FACULTY], true)) {
  http_response_code(401);
  echo json_encode(['ok' => false, 'reason' => 'auth_required']);
  exit;
}

verifyCsrfAjax();
date_default_timezone_set('Asia/Manila');

$db   = Database::getInstance();
$role = currentRole();
$findExistingGcashOrder = function (string $normalizedRef) use ($db, $role): ?array {
  $ownerColumn = $role === ROLE_STUDENT ? 'student_id' : 'faculty_id';
  $stmt = $db->prepare(
    "SELECT o.order_number, o.total_amount
       FROM orders o
       JOIN payments p ON p.order_id = o.id
      WHERE o.{$ownerColumn} = ?
        AND o.status <> ?
        AND p.payment_method = 'GCash'
        AND p.payment_status IN (?, ?)
        AND REPLACE(REPLACE(REPLACE(p.reference_number, ' ', ''), '-', ''), '.', '') = ?
      ORDER BY o.id DESC LIMIT 1"
  );
  $stmt->execute([(int) currentUserId(), STATUS_CANCELLED, PAY_STATUS_PENDING, PAY_STATUS_PAID, $normalizedRef]);
  $existing = $stmt->fetch(PDO::FETCH_ASSOC);
  if (!$existing) return null;
  return [
    'ok' => true,
    'order_number' => $existing['order_number'],
    'total' => (float) $existing['total_amount'],
    'redirect_url' => APP_URL . '/payment-return.php?order=' . urlencode($existing['order_number']),
    'points_redeemed' => 0,
    'loyalty_discount' => 0,
    'loyalty_balance' => loyaltyPointsBalance($db, $role, (int) currentUserId()),
    'points_expected_after_pickup' => loyaltyPointsFromSpend($db, (float) $existing['total_amount']),
    'free_order' => false,
    'payment_proof_submitted' => true,
    'proof_reference_detected' => true,
    'proof_ocr_available' => true,
    'message' => "Your receipt was already submitted with order {$existing['order_number']}. Showing that order now.",
  ];
};

if (!onlineOrderingEnabled()) {
  http_response_code(503);
  echo json_encode(['ok' => false, 'reason' => 'ordering_paused', 'message' => 'Online ordering is temporarily paused. Please try again later.']);
  exit;
}

require_once __DIR__ . '/../../includes/paymongo.php';
// Free up pickup slots / ingredients held by online orders that were never paid.
try {
  paymongoExpireStaleOrders($db);
} catch (Throwable $e) {
  error_log('PayMongo cleanup failed: ' . $e->getMessage());
}

$proofFile = null;
if (str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data')) {
  $data = json_decode((string) ($_POST['payload'] ?? ''), true) ?? [];
  $proofFile = $_FILES['payment_proof'] ?? null;
} else {
  $data = json_decode(file_get_contents('php://input'), true) ?? [];
}
$items       = $data['items'] ?? [];
$ref         = ''; // The reference is accepted only from server-side OCR of the uploaded proof.
$notes       = sanitizeString($data['notes'] ?? '', 500);
$deliveryLocation = $role === ROLE_FACULTY
  ? sanitizeString($data['delivery_location'] ?? '', 255)
  : '';
$pickupDate  = sanitizeString($data['pickup_date'] ?? '', 10);
$pickupTime  = sanitizeString($data['pickup_time'] ?? '', 10);
$redeemPoints = filter_var($data['redeem_points'] ?? false, FILTER_VALIDATE_BOOLEAN);
$redeemProductId = filter_var($data['redeem_product_id'] ?? 0, FILTER_VALIDATE_INT);
$redeemProductId = $redeemProductId === false ? 0 : max(0, (int) $redeemProductId);
$redeemGeneralPoints = filter_var($data['redeem_general_points'] ?? 0, FILTER_VALIDATE_INT);
$redeemGeneralPoints = $redeemGeneralPoints === false ? 0 : max(0, (int) $redeemGeneralPoints);

// Pickup is same-day only. Validate the chosen slot itself rather than
// rejecting orders just because the current time is outside store hours.
$openTime  = getSetting('store_open_time', '07:00');
$closeTime = getSetting('store_close_time', '20:00');

if (empty($items)) {
  http_response_code(422);
  echo json_encode(['ok' => false, 'message' => 'Your cart is empty.']);
  exit;
}
$totalQuantity = submittedOrderQuantityTotal($items);
if ($totalQuantity === null) {
  http_response_code(422);
  echo json_encode(['ok' => false, 'message' => 'Please check the quantities in your cart and try again.']);
  exit;
}
if ($role === ROLE_FACULTY && $deliveryLocation === '') {
  http_response_code(422);
  echo json_encode(['ok' => false, 'message' => 'Please enter where your order should be delivered.']);
  exit;
}
if ($pickupDate !== date('Y-m-d') || empty($pickupTime)) {
  http_response_code(422);
  echo json_encode(['ok' => false, 'reason' => 'closed', 'message' => 'Orders are available for pickup today only.']);
  exit;
}

// "ASAP" is its own choice, not a clock time: the order is made as soon as the
// cashier can get to it. The cashier screens already sort and flag it as urgent.
$isAsap = strtoupper($pickupTime) === 'ASAP';
if ($isAsap) $pickupTime = 'ASAP';
if ($isAsap && $totalQuantity > asapOrderQuantityLimit()) {
  http_response_code(422);
  echo json_encode([
    'ok' => false,
    'reason' => 'asap_quantity_limit',
    'message' => 'ASAP pickup is available for orders of up to ' . asapOrderQuantityLimit() . ' items. Please choose a scheduled pickup time for this order.',
  ]);
  exit;
}

$openTimestamp = DateTime::createFromFormat('!Y-m-d H:i', $pickupDate . ' ' . $openTime);
$closeTimestamp = DateTime::createFromFormat('!Y-m-d H:i', $pickupDate . ' ' . $closeTime);
if ($isAsap) {
  // Only while the shop is open, and not so close to closing that there is no
  // time to prepare it (same lead time a regular slot needs).
  $slotOk = $openTimestamp && $closeTimestamp
    && time() >= $openTimestamp->getTimestamp()
    && time() < $closeTimestamp->getTimestamp() - PICKUP_MIN_LEAD_MINUTES * 60;
} else {
  $slotTimestamp = DateTime::createFromFormat('!Y-m-d H:i', $pickupDate . ' ' . $pickupTime);
  $slotIntervalSeconds = max(5, (int) getSetting('pickup_slot_interval_minutes', '15')) * 60;
  $slotOk = $slotTimestamp && $openTimestamp && $closeTimestamp
    && $slotTimestamp->format('H:i') === $pickupTime
    && $slotTimestamp >= $openTimestamp && $slotTimestamp < $closeTimestamp
    && (($slotTimestamp->getTimestamp() - $openTimestamp->getTimestamp()) % $slotIntervalSeconds === 0)
    && $slotTimestamp->getTimestamp() >= (time() + PICKUP_MIN_LEAD_MINUTES * 60);
}
if (!$slotOk) {
  http_response_code(422);
  echo json_encode(['ok' => false, 'reason' => 'slot_unavailable', 'message' => $isAsap
    ? 'ASAP orders are only available while the shop is open. Please choose another time.'
    : 'That pickup time has passed or is outside store hours. Please choose a current available time.']);
  exit;
}
// pickup_slot_locks.pickup_time is a TIME column, so ASAP gets a fixed
// sentinel row (00:00:01 is never on the slot grid) to serialize ASAP checkouts.
$slotLockTime = $isAsap ? '00:00:01' : $pickupTime;

// Pre-orders are GCash-only — no cash, no other e-wallets/banks.
$method = 'GCash';
// Online GCash through PayMongo: no reference number, no manual verification.
$viaGateway = paymongoEnabled() && (($data['pay_via'] ?? '') === 'paymongo');

// Manual GCash needs the shop's account, a receipt screenshot, and a unique
// reference detected from that screenshot by server-side OCR.
// Returns [http status, message] or null when everything is fine. Kept as a
// function because an order fully covered by loyalty points needs none of this,
// and whether that is the case is only known once the reward is applied.
$manualPaymentError = function () use (&$ref, $db, $proofFile): ?array {
  if (gcashPaymentNumber() === '' || gcashPaymentName() === '') {
    return [503, 'Online ordering is temporarily unavailable while the shop configures its GCash account.'];
  }
  if (empty($proofFile) || ($proofFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    return [422, ($proofFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE
      ? 'Upload a screenshot of the successful GCash transaction to submit this manual payment.'
      : 'The screenshot upload failed. Choose a JPG, PNG, or WebP image under 4 MB and try again.'];
  }
  return null;
};

// A customer redeeming a reward may end up with a free order, which has no
// payment at all. Defer the payment checks for them until the total is known.
$mayBeFree = $redeemPoints && ($redeemProductId > 0 || $redeemGeneralPoints > 0);
if (!$viaGateway && !$mayBeFree && ($paymentError = $manualPaymentError())) {
  http_response_code($paymentError[0]);
  echo json_encode(['ok' => false, 'message' => $paymentError[1]]);
  exit;
}

// One unpaid online order at a time. Each unpaid order holds a pickup slot and
// reserved ingredients, so without a cap one customer could tie up a whole
// slot, and a customer who closed PayMongo's page (or hit Back) would just
// stack duplicates. First ask PayMongo whether the earlier order was actually
// paid (a missed webhook), so a paid order never blocks a new one.
if ($viaGateway) {
  $ownerColumn = $role === ROLE_STUDENT ? 'student_id' : 'faculty_id';
  $openStmt = $db->prepare(
    "SELECT o.id, o.order_number
       FROM orders o JOIN payments p ON p.order_id = o.id
      WHERE o.{$ownerColumn} = ? AND o.status = 'pending'
        AND p.gateway = 'paymongo' AND p.payment_status = 'pending'
      ORDER BY o.id DESC LIMIT 3"
  );
  $openStmt->execute([(int) currentUserId()]);
  foreach ($openStmt->fetchAll(PDO::FETCH_ASSOC) as $openOrder) {
    if (paymongoReconcileOrder($db, (int) $openOrder['id']) === 'paid') continue;
    http_response_code(422);
    echo json_encode([
      'ok'      => false,
      'reason'  => 'unpaid_order_open',
      'message' => "You still have an unpaid online order ({$openOrder['order_number']}). Open My Orders to complete the payment or cancel it, then place this order again.",
    ]);
    exit;
  }
}

// Catalog prices, size adjustments and add-ons are re-read from the database.
$total = 0;
$details = [];
try {
  foreach ($items as $item) {
    $line = priceOrderLine($db, is_array($item) ? $item : []);
    $total += $line['sub'];
    $details[] = $line;
  }
} catch (RuntimeException $e) {
  http_response_code(422);
  echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
  exit;
}

$proofFileKey = null;
$proofOcrAvailable = false;
$proofExtractedReference = null;
if (!$viaGateway && $proofFile && ($proofFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
  try {
    $proofFileKey = manualGcashStoreImage($proofFile, 'proofs');
    $ocr = manualGcashExtractReference((string) manualGcashImagePath($proofFileKey, 'proofs'));
    $proofOcrAvailable = (bool) $ocr['available'];
    $proofExtractedReference = $ocr['reference'];
    if (!$proofOcrAvailable) throw new RuntimeException('Automatic reference reading is unavailable. Please contact the shop before submitting payment.');
    if (!$proofExtractedReference) throw new RuntimeException('We could not read one clear GCash reference number from this screenshot. Upload a full, clear transaction receipt and try again.');
    $ref = normalizeGcashRef($proofExtractedReference);
    if ($refError = gcashRefInputError($ref)) throw new RuntimeException($refError);
    if (gcashRefInUse($db, $ref)) {
      // A prior request may have committed the order even if its response was
      // lost. Treat the same customer's receipt as an idempotent retry and
      // return the existing order instead of leaving them with an ambiguous
      // network error or inviting a second submission.
      $existing = $findExistingGcashOrder($ref);
      if ($existing) {
        manualGcashDeleteImage($proofFileKey, 'proofs');
        echo json_encode($existing);
        exit;
      }
      throw new RuntimeException('This GCash reference number was already used for another order. Please check your receipt.');
    }
  } catch (Throwable $e) {
    manualGcashDeleteImage($proofFileKey, 'proofs');
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'Could not process the payment screenshot. Please try another image.']);
    exit;
  }
}

$gcashRefLockName = null;
$db->beginTransaction();
try {
  if (!$viaGateway && !$mayBeFree && $ref !== null && $ref !== '') {
    $gcashRefLockName = gcashRefLock($db, $ref);
    if ($gcashRefLockName === null) throw new RuntimeException('Another checkout is using this GCash reference. Please try again.');
    if (gcashRefInUse($db, $ref)) {
      $db->rollBack();
      gcashRefUnlock($db, $gcashRefLockName);
      $gcashRefLockName = null;
      $existing = $findExistingGcashOrder($ref);
      if ($existing) {
        manualGcashDeleteImage($proofFileKey, 'proofs');
        echo json_encode($existing);
        exit;
      }
      throw new RuntimeException('This GCash reference number was already used for another order. Please check your receipt.');
    }
  }
  // The per-slot row serializes concurrent checkouts for the same pickup
  // time. The count and insert now happen while holding this row lock.
  $db->prepare(
    'INSERT INTO pickup_slot_locks (pickup_date, pickup_time) VALUES (?, ?)
     ON DUPLICATE KEY UPDATE updated_at = CURRENT_TIMESTAMP'
  )->execute([$pickupDate, $slotLockTime]);
  $slotLock = $db->prepare('SELECT pickup_date FROM pickup_slot_locks WHERE pickup_date = ? AND pickup_time = ? FOR UPDATE');
  $slotLock->execute([$pickupDate, $slotLockTime]);
  $slotStmt = $db->prepare(
    "SELECT COUNT(*) FROM orders WHERE pickup_date = ? AND pickup_time = ? AND status IN ('pending','preparing','ready')"
  );
  $slotStmt->execute([$pickupDate, $pickupTime]);
  if ((int) $slotStmt->fetchColumn() >= (int) getSetting('pickup_slot_capacity', '6')) {
    throw new RuntimeException($isAsap
      ? 'ASAP orders are full right now. Please choose a pickup time instead.'
      : 'That pickup time just filled up. Please choose another time.');
  }
  if ($isAsap) {
    lockAsapPreparationWorkload($db, $pickupDate);
    if (asapPreparationWorkload($db) + $totalQuantity > asapPreparationWorkloadLimit()) {
      throw new RuntimeException('ASAP pickup is temporarily full because the preparation queue is busy. Please choose a scheduled pickup time.');
    }
  }

  $studentId = $role === ROLE_STUDENT ? currentUserId() : null;
  $facultyId = $role === ROLE_FACULTY ? currentUserId() : null;
  $customerId = (int) currentUserId();
  $redemption = ['points' => 0, 'discount' => 0.0];
  if ($redeemPoints) {
    $accountConfig = loyaltyAccountConfig($role);
    $accountLock = $db->prepare('SELECT id FROM ' . $accountConfig['table'] . ' WHERE id = ? AND is_active = 1 FOR UPDATE');
    $accountLock->execute([$customerId]);
    if (!$accountLock->fetchColumn()) throw new RuntimeException('Your account cannot redeem points right now.');
    if ($redeemGeneralPoints > 0 && $redeemProductId > 0) throw new RuntimeException('Choose either a drink reward or a points discount for this order.');
    $redemption = $redeemGeneralPoints > 0
      ? loyaltyRedemptionForGeneralDiscount($db, loyaltyPointsBalance($db, $role, $customerId), $redeemGeneralPoints, $total)
      : loyaltyRedemptionForProduct($db, loyaltyPointsBalance($db, $role, $customerId), $redeemProductId, $details, $total);
    if ($redemption['points'] < 1) throw new RuntimeException($redemption['message'] ?? 'That drink reward is no longer available.');
  }
  $total = round($total - $redemption['discount'], 2);

  // Fully covered by points: nothing to pay, so no GCash, no reference number
  // and no PayMongo session. Otherwise the checks deferred above run now.
  $isFree = $total <= 0;
  if ($isFree) {
    manualGcashDeleteImage($proofFileKey, 'proofs');
    $proofFileKey = null;
    $viaGateway = false;
    $ref = null;
  } elseif (!$viaGateway && $mayBeFree && ($paymentError = $manualPaymentError())) {
    throw new RuntimeException($paymentError[1]);
  }

  // generateOrderNumber() counts today's orders and adds 1 — under
  // concurrent checkouts (a lunch rush, or a customer and a cashier
  // both finishing at the same moment) two requests can read the same
  // count and collide on the UNIQUE order_number constraint, failing
  // an otherwise-valid order with a confusing "please try again."
  // Retry with a freshly generated number on that specific collision
  // instead of surfacing it to the customer.
  $maxAttempts = 5;
  $orderNo = '';
  for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
    $orderNo = generateOrderNumber();
    try {
      $db->prepare(
        "INSERT INTO orders (order_number, order_type, status, student_id, faculty_id, total_amount, notes, delivery_location, pickup_time, pickup_date)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
      )->execute([$orderNo, ORDER_PREORDER, STATUS_PENDING, $studentId, $facultyId, $total, $notes, $deliveryLocation ?: null, $pickupTime, $pickupDate]);
      break; // success
    } catch (\PDOException $e) {
      if ($e->getCode() === '23000' && $attempt < $maxAttempts) {
        continue; // order_number collision — regenerate and retry
      }
      throw $e; // a different failure, or retries exhausted — let the outer catch handle it
    }
  }
  $orderId = (int) $db->lastInsertId();

  $stmt = $db->prepare(
    "INSERT INTO order_details (order_id, product_id, quantity, price_at_time, subtotal, customization_note, sugar_level, sweetness_percent, sweetness_measure_snapshot)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
  );
  foreach ($details as $d) {
    $stmt->execute([$orderId, $d['product_id'], $d['qty'], $d['price'], $d['sub'], $d['note'], $d['sugar_level'], $d['sweetness_percent'], $d['sweetness_measure_snapshot']]);
    $detailId = (int) $db->lastInsertId();
    saveOrderLineAddonSnapshots($db, $detailId, $d['addons']);
    saveOrderLineSweetenerSnapshots($db, $detailId, $d['qty'], $d['sweetener_ingredients']);
  }

  reserveInventoryForOrder($db, $orderId, (string) $role, (int) currentUserId(), false);

  // The submitted reference is customer-provided and must be verified by
  // cashier staff before it is recorded as paid.
  $payStatus = PAY_STATUS_PENDING;
  $paidAt    = null;
  if ($isFree) {
    // Paid in full with points: recorded as paid so the cashier can prepare it
    // straight away and points are awarded as usual once it is claimed.
    $db->prepare(
      "INSERT INTO payments (order_id, payment_method, amount_paid, payment_status, paid_at)
       VALUES (?, ?, 0, ?, NOW())"
    )->execute([$orderId, $method, PAY_STATUS_PAID]);
  } elseif ($viaGateway) {
    // Stays pending until PayMongo's webhook confirms the payment.
    $db->prepare(
      "INSERT INTO payments (order_id, payment_method, amount_paid, payment_status, gateway)
       VALUES (?, ?, ?, ?, 'paymongo')"
    )->execute([$orderId, $method, $total, $payStatus]);
  } else {
    $db->prepare(
      "INSERT INTO payments (order_id, payment_method, amount_paid, payment_status, reference_number, recipient_name, recipient_number, gcash_qr_key_snapshot, paid_at)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
    )->execute([$orderId, $method, $total, $payStatus, $ref ?: null, gcashPaymentName(), gcashPaymentNumber(), trim((string) getSetting('gcash_qr_key', '')) ?: null, $paidAt]);
    $paymentId = (int) $db->lastInsertId();
    if ($proofFileKey !== null) {
      $db->prepare('INSERT INTO payment_proofs (payment_id,file_key,extracted_reference,ocr_available) VALUES (?,?,?,?)')
        ->execute([$paymentId, $proofFileKey, $proofExtractedReference, $proofOcrAvailable ? 1 : 0]);
    }
  }

  $redemptionResult = loyaltyRedeemForOrder($db, $role, $customerId, $orderId, array_sum(array_column($details, 'sub')), $redeemPoints, $role, $customerId, $redeemProductId, $details, $redeemGeneralPoints);

  $db->commit();
  $proofFileKey = null; // file now belongs to the committed payment_proofs row
  gcashRefUnlock($db, $gcashRefLockName);
  $gcashRefLockName = null;
  try {
    auditLog($role, currentUserId(), 'place_preorder', 'orders', $orderId);
  } catch (Throwable $e) {
    // The order is already committed; an audit-log failure must not turn that
    // successful checkout into an apparent submission failure for the customer.
    error_log('checkout audit log failed for order ' . $orderNo . ': ' . $e->getMessage());
  }

  if ($viaGateway) {
    // The order is saved. Now ask PayMongo for the hosted GCash payment page.
    // Handled fully here (never rethrown) because the transaction is closed.
    try {
      $checkout = paymongoCreateCheckout(
        $orderNo,
        (float) $total,
        (int) $orderId,
        APP_URL . '/payment-return.php?order=' . urlencode($orderNo),
        APP_URL . '/payment-return.php?order=' . urlencode($orderNo) . '&cancelled=1'
      );
      $db->prepare('UPDATE payments SET gateway_session_id = ? WHERE order_id = ?')->execute([$checkout['id'], $orderId]);
      echo json_encode([
        'ok'           => true,
        'redirect_url' => $checkout['url'],
        'order_number' => $orderNo,
        'total'        => $total,
        'message'      => 'Redirecting you to GCash to complete payment...',
      ]);
    } catch (Throwable $e) {
      // Could not reach PayMongo: release the order again so nothing is left hanging.
      try {
        paymongoCancelUnpaidOrder($db, (int) $orderId, $role, $customerId);
      } catch (Throwable $e2) {
        error_log('PayMongo rollback failed: ' . $e2->getMessage());
      }
      http_response_code(502);
      echo json_encode(['ok' => false, 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'Could not start the online payment. Please try again.']);
    }
    exit;
  }

  echo json_encode([
    'ok'           => true,
    'order_number' => $orderNo,
    'total'        => $total,
    'points_redeemed' => $redemptionResult['points'],
    'loyalty_discount' => $redemptionResult['discount'],
    'loyalty_reward_product' => $redemptionResult['product_name'],
    'loyalty_balance' => $redemptionResult['balance'],
    'points_expected_after_pickup' => loyaltyPointsFromSpend($db, $total),
    'free_order'   => $isFree,
    'payment_proof_submitted' => !$isFree && !$viaGateway,
    'redirect_url' => APP_URL . '/payment-return.php?order=' . urlencode($orderNo),
    'proof_reference_detected' => $proofExtractedReference !== null,
    'proof_ocr_available' => $proofOcrAvailable,
    'message'      => "Order {$orderNo} placed! Show your order QR at the counter to claim it.",
  ]);
} catch (\Throwable $e) {
  // Something can throw after the commit (audit log, response building); a
  // rollBack() with no open transaction would itself throw and hide this error.
  if ($db->inTransaction()) $db->rollBack();
  gcashRefUnlock($db, $gcashRefLockName ?? null);
  manualGcashDeleteImage($proofFileKey, 'proofs');
  error_log('checkout failed: ' . $e->getMessage());
  http_response_code($e instanceof RuntimeException ? 422 : 500);
  echo json_encode(['ok' => false, 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'Order failed. Please try again.']);
}
