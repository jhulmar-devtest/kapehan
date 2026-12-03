<?php
require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../includes/manual-gcash.php';
requireRole(ROLE_STUDENT, ROLE_FACULTY);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  exit;
}
verifyCsrf();
$db = Database::getInstance();
$role = currentRole();
$userId = (int) currentUserId();
$orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
$reference = '';
$storedKey = null;
$refLock = null;
try {
  if (!$orderId || $orderId < 1) throw new RuntimeException('Choose a valid order.');
  $ownerColumn = $role === ROLE_STUDENT ? 'student_id' : 'faculty_id';
  $owns = $db->prepare("SELECT o.id,p.id AS payment_id,p.gateway,p.payment_status,p.payment_method FROM orders o JOIN payments p ON p.order_id=o.id WHERE o.id=? AND o.{$ownerColumn}=? AND o.order_type='pre-order'");
  $owns->execute([$orderId, $userId]);
  $row = $owns->fetch(PDO::FETCH_ASSOC);
  if (!$row || $row['gateway'] === 'paymongo' || strtolower((string)$row['payment_method']) !== 'gcash') throw new RuntimeException('This order does not accept a manual GCash receipt.');
  if ($row['payment_status'] !== PAY_STATUS_PENDING) throw new RuntimeException('This order is no longer waiting for payment review.');
  $latest = $db->prepare('SELECT review_status FROM payment_proofs WHERE payment_id=? ORDER BY id DESC LIMIT 1');
  $latest->execute([(int)$row['payment_id']]);
  if ($latest->fetchColumn() !== 'rejected') throw new RuntimeException('The cashier has not requested a replacement receipt for this order.');

  $storedKey = manualGcashStoreImage($_FILES['payment_proof'] ?? null, 'proofs');
  $ocr = manualGcashExtractReference((string) manualGcashImagePath($storedKey, 'proofs'));
  $ocrReference = $ocr['reference'];
  if (empty($ocr['available'])) throw new RuntimeException('Automatic reference reading is unavailable. Please contact the shop before resubmitting payment.');
  if (!$ocrReference) throw new RuntimeException('We could not read one clear GCash reference number from this screenshot. Upload a full, clearer receipt and try again.');
  $reference = normalizeGcashRef($ocrReference);

  $db->beginTransaction();
  $lockOrder = $db->prepare("SELECT o.status,p.payment_status,p.id AS payment_id FROM orders o JOIN payments p ON p.order_id=o.id WHERE o.id=? AND o.{$ownerColumn}=? FOR UPDATE");
  $lockOrder->execute([$orderId, $userId]);
  $locked = $lockOrder->fetch(PDO::FETCH_ASSOC);
  if (!$locked || $locked['status'] !== STATUS_PENDING || $locked['payment_status'] !== PAY_STATUS_PENDING) throw new RuntimeException('This order changed while the screenshot was being uploaded. Refresh My Orders and try again.');
  $latest->execute([(int)$row['payment_id']]);
  if ($latest->fetchColumn() !== 'rejected') throw new RuntimeException('This payment proof is already being reviewed. Refresh My Orders.');
  if ($reference !== '') {
    if ($refError = gcashRefInputError($reference)) throw new RuntimeException($refError);
    $refLock = gcashRefLock($db, $reference);
    if ($refLock === null) throw new RuntimeException('Another checkout is using this reference. Please try again.');
    $duplicate = $db->prepare("SELECT COUNT(*) FROM payments WHERE order_id<>? AND payment_method='GCash' AND payment_status IN (?,?) AND REPLACE(REPLACE(REPLACE(reference_number,' ',''),'-',''),'.','')=?");
    $duplicate->execute([$orderId, PAY_STATUS_PENDING, PAY_STATUS_PAID, $reference]);
    if ((int)$duplicate->fetchColumn() > 0) throw new RuntimeException('This GCash reference is already attached to another order.');
  }
  $db->prepare('UPDATE payments SET reference_number=? WHERE id=?')->execute([$reference, (int)$row['payment_id']]);
  $db->prepare('INSERT INTO payment_proofs (payment_id,file_key,extracted_reference,ocr_available) VALUES (?,?,?,?)')
    ->execute([(int)$row['payment_id'], $storedKey, $ocrReference, $ocr['available'] ? 1 : 0]);
  $db->commit();
  gcashRefUnlock($db, $refLock);
  $refLock = null;
  $storedKey = null;
  flash('global', 'Replacement payment screenshot submitted. The cashier will review it.', 'success');
} catch (Throwable $e) {
  if ($db->inTransaction()) $db->rollBack();
  gcashRefUnlock($db, $refLock);
  manualGcashDeleteImage($storedKey, 'proofs');
  flash('global', $e instanceof RuntimeException ? $e->getMessage() : 'Could not submit the replacement screenshot. Please try again.', 'error');
}
redirect(APP_URL . '/orders.php');
