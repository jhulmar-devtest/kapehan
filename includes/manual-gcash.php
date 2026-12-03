<?php

function manualGcashStorageDirectory(string $kind): string
{
  $folder = $kind === 'qr' ? 'gcash-qr' : 'payment-proofs';
  return dirname(__DIR__) . '/storage/private/' . $folder;
}

function manualGcashStoreImage(?array $file, string $kind): string
{
  if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    throw new RuntimeException('Choose a JPG, PNG, or WebP image and try again.');
  }
  $tmp = (string) ($file['tmp_name'] ?? '');
  if (!is_uploaded_file($tmp) || (int) ($file['size'] ?? 0) < 1 || (int) $file['size'] > 4 * 1024 * 1024) {
    throw new RuntimeException('The image must be a valid upload no larger than 4 MB.');
  }
  $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
  if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    throw new RuntimeException('Upload a JPG, PNG, or WebP image.');
  }
  $dimensions = @getimagesize($tmp);
  if (!$dimensions || $dimensions[0] < 80 || $dimensions[1] < 80 || $dimensions[0] > 6000 || $dimensions[1] > 6000 || ($dimensions[0] * $dimensions[1]) > 12000000) {
    throw new RuntimeException('The image dimensions are invalid or too large.');
  }
  if (!function_exists('imagecreatefromstring') || !function_exists('imagepng')) {
    throw new RuntimeException('Image processing is unavailable on this server.');
  }
  $image = @imagecreatefromstring((string) file_get_contents($tmp));
  if (!$image) throw new RuntimeException('The image could not be opened. Please choose another file.');

  $directory = manualGcashStorageDirectory($kind);
  if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
    imagedestroy($image);
    throw new RuntimeException('Private image storage is unavailable. Please contact the administrator.');
  }
  $filename = bin2hex(random_bytes(24)) . '.png';
  $path = $directory . '/' . $filename;
  $saved = @imagepng($image, $path, 6);
  imagedestroy($image);
  if (!$saved || !is_file($path)) throw new RuntimeException('The image could not be saved. Please try again.');
  @chmod($path, 0600);
  if ((int) filesize($path) > 8 * 1024 * 1024) {
    @unlink($path);
    throw new RuntimeException('The processed image is too large. Use a smaller screenshot.');
  }
  return $filename;
}

function manualGcashImagePath(?string $filename, string $kind): ?string
{
  if (!$filename || !preg_match('/\A[a-f0-9]{48}\.png\z/', $filename)) return null;
  $path = manualGcashStorageDirectory($kind) . '/' . $filename;
  return is_file($path) ? $path : null;
}

function manualGcashDeleteImage(?string $filename, string $kind): void
{
  $path = manualGcashImagePath($filename, $kind);
  if ($path) @unlink($path);
}

function manualGcashTesseractBinary(): ?string
{
  $candidates = [];
  if (defined('TESSERACT_BINARY') && trim((string) TESSERACT_BINARY) !== '') $candidates[] = trim((string) TESSERACT_BINARY);
  $configured = getenv('TESSERACT_BINARY');
  if (is_string($configured) && trim($configured) !== '') $candidates[] = trim($configured);
  foreach (
    [
      getenv('ProgramFiles') . '\\Tesseract-OCR\\tesseract.exe',
      getenv('ProgramFiles(x86)') . '\\Tesseract-OCR\\tesseract.exe',
      getenv('USERPROFILE') . '\\AppData\\Local\\Programs\\Tesseract-OCR\\tesseract.exe',
      'C:\\laragon\\data\\tesseract\\tesseract.exe',
    ] as $path
  ) if ($path && is_file($path)) $candidates[] = $path;
  $candidates[] = 'tesseract';
  foreach ($candidates as $binary) {
    if ($binary !== 'tesseract' && !is_file($binary)) continue;
    if (!function_exists('proc_open')) return null;
    $pipes = [];
    $process = @proc_open([$binary, '--version'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) continue;
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) === 0 && (str_contains((string)$out, 'tesseract') || str_contains((string)$err, 'tesseract'))) return $binary;
  }
  return null;
}

/** Extract a unique reference from the uploaded receipt. Cashier still verifies payment in the merchant account. */
function manualGcashExtractReference(string $imagePath): array
{
  $binary = manualGcashTesseractBinary();
  if ($binary === null || !is_file($imagePath) || !function_exists('proc_open')) return ['available' => false, 'reference' => null];
  $pipes = [];
  $process = @proc_open([$binary, $imagePath, 'stdout', '--psm', '6', '-l', 'eng'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
  if (!is_resource($process)) return ['available' => false, 'reference' => null];
  fclose($pipes[0]);
  stream_set_timeout($pipes[1], 8);
  stream_set_timeout($pipes[2], 8);
  $text = stream_get_contents($pipes[1]);
  $error = stream_get_contents($pipes[2]);
  fclose($pipes[1]);
  fclose($pipes[2]);
  $status = proc_close($process);
  if ($status !== 0) {
    if (stripos((string) $error, 'not recognized') !== false || stripos((string) $error, 'not found') !== false) return ['available' => false, 'reference' => null];
    return ['available' => true, 'reference' => null];
  }
  $digits = (int) (defined('GCASH_REF_DIGITS') ? GCASH_REF_DIGITS : 13);
  preg_match_all('/(?<!\d)(\d(?:[ .-]?\d){' . ($digits - 1) . '})(?!\d)/', (string) $text, $matches, PREG_OFFSET_CAPTURE);
  $all = [];
  $contextual = [];
  foreach ($matches[1] ?? [] as [$raw, $offset]) {
    $number = preg_replace('/\D/', '', $raw);
    if (strlen($number) !== $digits) continue;
    $all[$number] = true;
    $lineStart = strrpos(substr((string)$text, 0, $offset), "\n");
    $lineEnd = strpos((string)$text, "\n", $offset);
    $line = substr((string)$text, $lineStart === false ? 0 : $lineStart + 1, ($lineEnd === false ? strlen((string)$text) : $lineEnd) - ($lineStart === false ? 0 : $lineStart + 1));
    if (preg_match('/reference|ref\.?|transaction|txn/i', $line)) $contextual[$number] = true;
  }
  $candidates = count($contextual) ? $contextual : $all;
  return ['available' => true, 'reference' => count($candidates) === 1 ? (string) array_key_first($candidates) : null];
}
