<?php
require_once __DIR__ . '/../../config/init.php';
requireRole(ROLE_ADMIN, ROLE_STUDENT, ROLE_FACULTY);
require_once __DIR__ . '/../../includes/manual-gcash.php';
$key = trim((string) ($_GET['v'] ?? ''));
if ($key === '') $key = trim((string) getSetting('gcash_qr_key', ''));
$path = manualGcashImagePath($key, 'qr');
if (!$path) {
  http_response_code(404);
  exit;
}
header('Content-Type: image/png');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');
header('Content-Disposition: ' . (isset($_GET['download']) ? 'attachment' : 'inline') . '; filename="kapehan-gcash-qr.png"');
header('Content-Length: ' . filesize($path));
readfile($path);
