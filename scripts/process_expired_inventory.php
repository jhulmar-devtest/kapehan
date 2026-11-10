<?php
/** CLI worker: record expired batches as waste and deduct them from on-hand stock. */
if (PHP_SAPI !== 'cli') {
  http_response_code(404);
  exit;
}

date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/../config/secrets.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/inventory.php';
$logPath = __DIR__ . '/../logs/expired_inventory_worker.log';
$writeLog = static function (string $message) use ($logPath): void {
  $directory = dirname($logPath);
  if (!is_dir($directory)) @mkdir($directory, 0755, true);
  @file_put_contents($logPath, '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL, FILE_APPEND | LOCK_EX);
};

try {
  $processed = inventoryProcessExpiredBatches(Database::getInstance());
  $writeLog('Expired inventory batches disposed: ' . $processed);
  fwrite(STDOUT, sprintf("Expired inventory batches disposed: %d\n", $processed));
  exit(0);
} catch (Throwable $e) {
  $writeLog('Worker failed: ' . $e->getMessage());
  error_log('Expired inventory worker failed: ' . $e->getMessage());
  fwrite(STDERR, "Expired inventory worker failed. Check the PHP error log.\n");
  exit(1);
}
