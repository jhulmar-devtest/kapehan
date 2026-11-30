<?php
require_once __DIR__ . '/../../config/init.php';
require_once __DIR__ . '/../../includes/inventory.php';

header('Content-Type: application/json; charset=utf-8');
if (!in_array(currentRole(), [ROLE_CASHIER, ROLE_STUDENT, ROLE_FACULTY], true)) {
  http_response_code(403);
  echo json_encode(['success' => false, 'error' => 'Unauthorized']);
  exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
  http_response_code(405);
  echo json_encode(['success' => false, 'error' => 'Method not allowed']);
  exit;
}
$productId = filter_var($_GET['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$size = $_GET['size_label'] ?? '';
if (!$productId || !is_string($size)) {
  http_response_code(400);
  echo json_encode(['success' => false, 'error' => 'Invalid product or size']);
  exit;
}
try {
  $db = Database::getInstance();
  $stmt = $db->prepare('SELECT has_sugar, has_sizes, is_available FROM products WHERE id=? AND archived_at IS NULL');
  $stmt->execute([$productId]);
  $product = $stmt->fetch(PDO::FETCH_ASSOC);
  if (!$product || !(int) $product['is_available']) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Product not available']);
    exit;
  }
  if (!(int) $product['has_sugar']) {
    echo json_encode(['success' => true, 'options' => []]);
    exit;
  }
  $size = (int) $product['has_sizes'] ? sanitizeString($size, 30) : '';
  echo json_encode(['success' => true, 'options' => inventorySweetnessOptions($db, (int) $productId, $size)]);
} catch (Throwable $e) {
  error_log('Sweetness options request failed: ' . $e->getMessage());
  http_response_code(500);
  echo json_encode(['success' => false, 'error' => 'Could not load sweetness options.']);
}
