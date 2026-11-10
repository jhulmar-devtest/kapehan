<?php
require_once __DIR__ . '/../../config/init.php';
require_once __DIR__ . '/../../includes/inventory.php';

if (!in_array(currentRole(), [ROLE_CASHIER, ROLE_STUDENT, ROLE_FACULTY])) {
  http_response_code(403);
  header('Content-Type: application/json');
  echo json_encode(['success' => false, 'error' => 'Unauthorized']);
  exit;
}

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
  http_response_code(405);
  echo json_encode(['success' => false, 'error' => 'Method not allowed']);
  exit;
}

$productId = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;
if ($productId <= 0) {
  http_response_code(400);
  echo json_encode(['success' => false, 'error' => 'Invalid product ID']);
  exit;
}

try {
  $db = Database::getInstance();
  $stmt = $db->prepare("
        SELECT a.id, a.name, a.description, a.price, a.measurement_unit,
               COALESCE(pa.is_recommended, 0) AS is_recommended,
               a.default_quantity AS default_quantity
        FROM addons a
        LEFT JOIN product_addons pa ON a.id = pa.addon_id AND pa.product_id = ?
        WHERE a.status = 'active' AND a.archived_at IS NULL
          AND EXISTS (SELECT 1 FROM addon_ingredients ai WHERE ai.addon_id = a.id)
        ORDER BY COALESCE(pa.is_recommended, 0) DESC, pa.sort_order, a.name
    ");
  $stmt->execute([$productId]);
  $addons = $stmt->fetchAll();
  $availability = inventoryAddonAvailabilityMap($db, array_column($addons, 'id'));
  $addons = array_values(array_filter($addons, static fn($addon) => $availability[(int) $addon['id']] ?? true));

  echo json_encode([
    'success' => true,
    'addons' => array_map(fn($a) => [
      'id'    => (int)$a['id'],
      'name'  => $a['name'],
      'description' => $a['description'],
      'price' => (float)$a['price'],
      'measurement_unit' => (string) $a['measurement_unit'],
      'default_quantity' => (float) $a['default_quantity'],
      'is_recommended' => (bool) $a['is_recommended']
    ], $addons)
  ]);
} catch (\Throwable $e) {
  error_log("Get product add-ons error: " . $e->getMessage());
  http_response_code(500);
  echo json_encode(['success' => false, 'error' => 'Failed to fetch add-ons']);
}
