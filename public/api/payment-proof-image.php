<?php
require_once __DIR__ . '/../../config/init.php';
requireRole(ROLE_ADMIN, ROLE_CASHIER);
require_once __DIR__ . '/../../includes/manual-gcash.php';
$proofId = filter_var($_GET['proof_id'] ?? null, FILTER_VALIDATE_INT);
if (!$proofId || $proofId < 1) {
  http_response_code(404);
  exit;
}
$stmt = Database::getInstance()->prepare('SELECT file_key FROM payment_proofs WHERE id = ?');
$stmt->execute([$proofId]);
$path = manualGcashImagePath($stmt->fetchColumn() ?: null, 'proofs');
if (!$path) {
  http_response_code(404);
  exit;
}
header('Content-Type: image/png');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Disposition: inline; filename="gcash-payment-proof.png"');
header('Content-Length: ' . filesize($path));
readfile($path);
