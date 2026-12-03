<?php
// ============================================================
// public/admin/settings.php
//
// Tab 4 of 4 (item 13). "Everything that doesn't fit the other
// 3 categories": store hours & ordering rules (backed by
// app_settings), plus quick-stat cards linking out to Cashier
// Accounts (admin/cashiers.php) and Feedback Moderation
// (admin/feedback.php) — both are already complete, working
// pages, so they're linked here rather than duplicated inline.
// ============================================================

require_once __DIR__ . '/../../config/init.php';
require_once __DIR__ . '/../../includes/manual-gcash.php';
requireRole(ROLE_ADMIN);
$db = Database::getInstance();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_settings'])) {
  verifyCsrf();
  $storeOpenTime = is_string($_POST['store_open_time'] ?? null) ? trim($_POST['store_open_time']) : '';
  $storeCloseTime = is_string($_POST['store_close_time'] ?? null) ? trim($_POST['store_close_time']) : '';
  $slotInterval = filter_var($_POST['pickup_slot_interval_minutes'] ?? null, FILTER_VALIDATE_INT);
  $slotCapacity = filter_var($_POST['pickup_slot_capacity'] ?? null, FILTER_VALIDATE_INT);
  if (
    !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $storeOpenTime)
    || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $storeCloseTime)
    || $storeCloseTime <= $storeOpenTime
  ) {
    flash('global', 'Enter valid same-day store hours. Closing time must be later than opening time.', 'error');
    redirect(APP_URL . '/admin/settings.php');
  }
  if ($slotInterval === false || $slotInterval < 5 || $slotInterval % 5 !== 0) {
    flash('global', 'Pickup slot length must be a whole number of minutes in increments of 5, with a minimum of 5.', 'error');
    redirect(APP_URL . '/admin/settings.php');
  }
  if ($slotCapacity === false || $slotCapacity < 1) {
    flash('global', 'Pickup slot capacity must be a whole number of at least 1.', 'error');
    redirect(APP_URL . '/admin/settings.php');
  }
  $fields = [
    'store_open_time'              => $storeOpenTime,
    'store_close_time'             => $storeCloseTime,
    'pickup_slot_interval_minutes' => (string) $slotInterval,
    'pickup_slot_capacity'         => (string) $slotCapacity,
    'asap_order_quantity_limit'    => (string) max(1, min(99, (int) ($_POST['asap_order_quantity_limit'] ?? 8))),
    'asap_preparation_workload_limit' => (string) max(1, min(99, (int) ($_POST['asap_preparation_workload_limit'] ?? 8))),
    'online_ordering_enabled'      => ($_POST['online_ordering_enabled'] ?? '0') === '1' ? '1' : '0',
  ];
  foreach ($fields as $key => $value) {
    setSetting($key, $value);
  }
  auditLog(ROLE_ADMIN, currentUserId(), 'update_settings');
  flash('global', 'Settings saved.', 'success');
  redirect(APP_URL . '/admin/settings.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_gcash'])) {
  verifyCsrf();
  $safeOldInput = $_POST;
  unset($safeOldInput['csrf_token'], $safeOldInput['confirm_password'], $safeOldInput['save_gcash']);
  flashOldInput($safeOldInput); // keep ordinary fields only; never retain the password in session
  $name   = trim(preg_replace('/\s+/', ' ', (string) ($_POST['gcash_payment_name'] ?? '')));
  $number = normalizePhMobile((string) ($_POST['gcash_payment_number'] ?? ''));

  // Re-confirm the admin's own password: this changes where customer money goes,
  // so a stolen/unattended logged-in session alone shouldn't be enough.
  $throttleKey = 'gcash_recipient_' . currentUserId();
  $pwOk = false;
  if (!checkLoginAttempts($throttleKey)) {
    flash('global', 'Too many failed password attempts. Please wait 15 minutes.', 'error');
    redirect(APP_URL . '/admin/settings.php');
  }
  $adminRow = $db->prepare("SELECT password FROM admins WHERE id = ? LIMIT 1");
  $adminRow->execute([currentUserId()]);
  $hash = $adminRow->fetchColumn();
  if ($hash && password_verify((string) ($_POST['confirm_password'] ?? ''), $hash)) {
    $pwOk = true;
    clearLoginAttempts($throttleKey);
  } else {
    recordFailedLogin($throttleKey);
  }

  if (!$pwOk) {
    flash('global', 'Incorrect password. The GCash recipient was not changed.', 'error');
  } elseif ($name === '' || mb_strlen($name) > 100) {
    flash('global', 'Enter the GCash account name (up to 100 characters).', 'error');
  } elseif ($number === null) {
    flash('global', 'Enter a valid Philippine mobile number, e.g. 09171234567.', 'error');
  } else {
    $newKey = null;
    $uploadError = $_FILES['gcash_qr_image']['error'] ?? UPLOAD_ERR_NO_FILE;
    try {
      if ($uploadError !== UPLOAD_ERR_NO_FILE) {
        $newKey = manualGcashStoreImage($_FILES['gcash_qr_image'] ?? null, 'qr');
      }
      $db->beginTransaction();
      $oldName   = gcashPaymentName();
      $oldNumber = gcashPaymentNumber();
      setSetting('gcash_payment_name', $name);
      setSetting('gcash_payment_number', $number);
      if ($newKey !== null) setSetting('gcash_qr_key', $newKey);
      if ($oldName !== $name || $oldNumber !== $number) {
        auditLog(ROLE_ADMIN, currentUserId(), 'update_gcash_recipient', 'was ' . $oldName . ' / ' . $oldNumber);
      }
      if ($newKey !== null) auditLog(ROLE_ADMIN, currentUserId(), 'update_gcash_qr');
      $db->commit();
      getOldInput(); // saved OK — discard the stashed form values
      flash('global', $newKey !== null ? 'GCash merchant details and QR saved.' : 'GCash merchant details saved.', 'success');
    } catch (Throwable $e) {
      if ($db->inTransaction()) $db->rollBack();
      manualGcashDeleteImage($newKey, 'qr');
      flash('global', $e instanceof RuntimeException ? $e->getMessage() : 'Could not save the GCash merchant details. Please try again.', 'error');
    }
  }
  redirect(APP_URL . '/admin/settings.php');
}

$storeOpen   = getSetting('store_open_time', '07:00');
$storeClose  = getSetting('store_close_time', '20:00');
$slotInterval = getSetting('pickup_slot_interval_minutes', '15');
$slotCapacity = getSetting('pickup_slot_capacity', '6');
$asapQuantityLimit = asapOrderQuantityLimit();
$asapWorkloadLimit = asapPreparationWorkloadLimit();
$onlineOrderingOpen = onlineOrderingEnabled();
$oldInput     = getOldInput();
$gcashName    = $oldInput['gcash_payment_name']   ?? gcashPaymentName();
$gcashNumber  = $oldInput['gcash_payment_number'] ?? gcashPaymentNumber();
$gcashQrKey   = trim((string) getSetting('gcash_qr_key', ''));

$activeCashiers = (int) $db->query("SELECT COUNT(*) FROM cashiers WHERE is_active = 1 AND deleted_at IS NULL")->fetchColumn();
$totalCashiers  = (int) $db->query("SELECT COUNT(*) FROM cashiers WHERE deleted_at IS NULL")->fetchColumn();

$fb = $db->query("SELECT COUNT(*) AS total, ROUND(AVG(rating),2) AS avg_rating FROM order_feedback")->fetch();
$feedbackTotal = (int) ($fb['total'] ?? 0);
$feedbackAvg   = $fb['avg_rating'] ?? null;

layoutHeader('Settings');
?>
<style>
  .admin-settings {
    display: grid;
    gap: 20px
  }

  .admin-settings .page-header {
    margin-bottom: 0
  }

  .settings-section {
    background: var(--surface-color);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg);
    overflow: hidden;
    box-shadow: var(--shadow-xs);
    transition: border-color var(--transition-fast), box-shadow var(--transition-fast);
  }

  .settings-section:focus-within {
    border-color: var(--border-strong);
    box-shadow: var(--shadow-sm);
  }

  .settings-overview {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: 16px;
    padding: 18px 20px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg);
    background: linear-gradient(115deg, var(--surface-color), var(--surface-raised));
  }

  .settings-overview-copy {
    display: flex;
    align-items: center;
    gap: 12px;
  }

  .settings-overview-icon {
    display: grid;
    place-items: center;
    flex: 0 0 42px;
    width: 42px;
    height: 42px;
    border-radius: 13px;
    color: var(--primary-color);
    background: var(--primary-subtle);
  }

  .settings-overview h2 {
    margin: 0;
    font-size: 14px;
  }

  .settings-overview p {
    margin: 3px 0 0;
    color: var(--text-muted);
    font-size: 12px;
  }

  .settings-status-list {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 8px;
  }

  .settings-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 10px;
    border: 1px solid var(--border-color);
    border-radius: 999px;
    background: var(--surface-color);
    color: var(--text-secondary);
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
  }

  .settings-status::before {
    content: "";
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: var(--text-muted);
  }

  .settings-status.is-on::before {
    background: var(--status-ready, #2f9e63);
  }

  .settings-status.is-off::before {
    background: var(--primary-color);
  }

  .settings-section-head {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 19px 22px 16px;
    border-bottom: 1px solid var(--border-color)
  }

  .settings-section-icon {
    display: grid;
    place-items: center;
    flex: 0 0 38px;
    width: 38px;
    height: 38px;
    border-radius: 11px;
    background: var(--primary-subtle);
    color: var(--primary-color)
  }

  .settings-section-head h2 {
    margin: 0;
    font-size: 15px;
    line-height: 1.35
  }

  .settings-section-head .sub {
    max-width: 720px;
    margin: 4px 0 0;
    color: var(--text-muted);
    font-size: 12px;
    line-height: 1.55
  }

  .settings-section-body {
    padding: 19px 22px 22px
  }

  .settings-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 18px;
  }

  .settings-grid .form-group {
    min-width: 0;
    margin: 0
  }

  .settings-form-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 18px
  }

  .settings-form-actions .btn {
    min-width: 140px
  }

  .settings-toggle-card {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    max-width: 760px;
    padding: 14px 15px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    background: var(--surface-raised);
    cursor: pointer;
    transition: border-color var(--transition-fast), background var(--transition-fast);
  }

  .settings-toggle-card:hover {
    border-color: var(--border-strong);
  }

  .settings-toggle-card input {
    flex: 0 0 auto;
    width: 17px;
    height: 17px;
    margin: 2px 0 0;
    accent-color: var(--primary-color);
  }

  .settings-toggle-card strong {
    display: block;
    color: var(--text-primary);
    font-size: 13px;
  }

  .settings-toggle-card .form-hint {
    display: block;
    margin-top: 3px;
    line-height: 1.5;
  }

  .settings-confirm {
    max-width: 460px;
    margin-top: 17px;
    padding: 15px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    background: var(--surface-raised)
  }

  .settings-confirm-title {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 4px;
    color: var(--text-secondary);
    font-size: 11px;
    font-weight: 800
  }

  .settings-confirm-title i {
    color: var(--primary-color)
  }

  .settings-confirm .form-hint {
    margin-bottom: 10px;
    color: var(--text-muted);
    font-size: 11px;
    line-height: 1.45
  }

  .settings-shortcuts {
    display: grid;
    gap: 12px
  }

  .settings-shortcuts-title {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 12px
  }

  .settings-shortcuts-title h2 {
    margin: 0;
    font-size: 15px
  }

  .settings-shortcuts-title p {
    margin: 0;
    color: var(--text-muted);
    font-size: 11px
  }

  .link-card-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 14px;
  }

  .link-card {
    position: relative;
    display: block;
    min-height: 150px;
    background: var(--surface-color);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg);
    padding: 19px;
    transition: box-shadow var(--transition-fast), transform var(--transition-fast), border-color var(--transition-fast);
  }

  .link-card:hover {
    border-color: var(--border-strong);
    box-shadow: var(--shadow-sm);
    transform: translateY(-2px)
  }

  .link-card:focus-visible {
    outline: 2px solid var(--primary-color);
    outline-offset: 2px
  }

  .link-card-icon {
    display: grid;
    place-items: center;
    width: 40px;
    height: 40px;
    border-radius: var(--radius-sm);
    background: var(--primary-subtle);
    color: var(--primary-color);
    margin-bottom: 13px;
    font-size: 16px;
  }

  .link-card:nth-child(2) .link-card-icon {
    background: var(--accent-subtle);
    color: var(--secondary-color)
  }

  .link-card:nth-child(3) .link-card-icon {
    background: var(--status-preparing-bg);
    color: var(--status-preparing)
  }

  .link-card-title {
    margin-bottom: 4px;
    font-size: 13px;
    font-weight: 800
  }

  .link-card-stat {
    color: var(--text-muted);
    font-size: 11px;
    line-height: 1.5
  }

  .link-card-arrow {
    position: absolute;
    top: 21px;
    right: 20px;
    color: var(--text-muted);
    font-size: 12px;
    transition: transform var(--transition-fast), color var(--transition-fast)
  }

  .link-card:hover .link-card-arrow {
    transform: translateX(3px);
    color: var(--primary-color)
  }

  @media(max-width:640px) {
    .settings-overview {
      grid-template-columns: 1fr;
    }

    .settings-status-list {
      justify-content: flex-start;
    }

    .settings-section-head {
      padding: 16px
    }

    .settings-section-body {
      padding: 16px
    }

    .settings-grid {
      grid-template-columns: 1fr 1fr;
      gap: 12px
    }

    .settings-form-actions {
      flex-wrap: wrap
    }

    .settings-form-actions .btn {
      flex: 1
    }

    .settings-shortcuts-title {
      align-items: flex-start;
      flex-direction: column;
      gap: 3px
    }
  }

  @media(max-width:420px) {
    .settings-grid {
      grid-template-columns: 1fr
    }

    .settings-form-actions .btn {
      width: 100%
    }
  }
</style>

<div class="admin-settings">
  <div class="page-header">
    <div>
      <div class="page-header-title">Settings</div>
      <div class="page-header-sub">Manage store operations and payment details. Loyalty earning and rewards are managed on the Loyalty page.</div>
    </div>
  </div>
  <?php showFlash('global'); ?>

  <?php $gcashSetupReady = gcashPaymentName() !== '' && gcashPaymentNumber() !== ''; ?>
  <div class="settings-overview" aria-label="Current store settings status">
    <div class="settings-overview-copy">
      <span class="settings-overview-icon"><i class="fa-solid fa-sliders" aria-hidden="true"></i></span>
      <div>
        <h2>Current operating status</h2>
        <p>Quick view of what customers can use right now.</p>
      </div>
    </div>
    <div class="settings-status-list">
      <span class="settings-status <?= $onlineOrderingOpen ? 'is-on' : 'is-off' ?>">Online orders <?= $onlineOrderingOpen ? 'open' : 'paused' ?></span>
      <span class="settings-status <?= $gcashSetupReady ? 'is-on' : 'is-off' ?>">GCash recipient <?= $gcashSetupReady ? 'configured' : 'needs setup' ?></span>
    </div>
  </div>

  <div class="settings-section">
    <div class="settings-section-head"><span class="settings-section-icon"><i class="fa-solid fa-clock"></i></span>
      <div>
        <h2>Store and ordering rules</h2>
        <p class="sub">Set store hours and pickup capacity, control ASAP order size and preparation load, and pause online ordering when needed.</p>
      </div>
    </div>
    <div class="settings-section-body">
      <form method="POST">
        <?= csrfField() ?><input type="hidden" name="save_settings" value="1">
        <div class="settings-grid">
          <div class="form-group">
            <label class="form-label" for="store-open-time">Store opens</label>
            <input id="store-open-time" type="time" name="store_open_time" class="form-control" value="<?= e($storeOpen) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="store-close-time">Store closes</label>
            <input id="store-close-time" type="time" name="store_close_time" class="form-control" value="<?= e($storeClose) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="pickup-slot-length">Pickup slot length</label>
            <input id="pickup-slot-length" type="number" name="pickup_slot_interval_minutes" class="form-control" min="5" step="5" value="<?= e($slotInterval) ?>"><small class="form-hint">Minutes per pickup window</small>
          </div>
          <div class="form-group">
            <label class="form-label" for="pickup-slot-capacity">Orders per pickup slot</label>
            <input id="pickup-slot-capacity" type="number" name="pickup_slot_capacity" class="form-control" min="1" value="<?= e($slotCapacity) ?>"><small class="form-hint">Maximum scheduled orders in each window</small>
          </div>
          <div class="form-group">
            <label class="form-label" for="asap-order-quantity-limit">Maximum items for ASAP</label>
            <input id="asap-order-quantity-limit" type="number" name="asap_order_quantity_limit" class="form-control" min="1" max="99" value="<?= e($asapQuantityLimit) ?>"><small class="form-hint">Larger orders must choose a scheduled pickup time. Default: 8 items. Admins can change this limit.</small>
          </div>
          <div class="form-group">
            <label class="form-label" for="asap-preparation-workload-limit">ASAP preparation limit</label>
            <input id="asap-preparation-workload-limit" type="number" name="asap_preparation_workload_limit" class="form-control" min="1" max="99" value="<?= e($asapWorkloadLimit) ?>"><small class="form-hint">Pause ASAP when this many drinks are in preparation. Counts walk-ins and active online orders. Default: 8 drinks.</small>
          </div>
        </div>
        <div style="margin-top:18px">
          <input type="hidden" name="online_ordering_enabled" value="0">
          <label class="settings-toggle-card">
            <input type="checkbox" name="online_ordering_enabled" value="1" <?= $onlineOrderingOpen ? 'checked' : '' ?>>
            <span><strong>Accept online orders</strong><small class="form-hint">Turn this off to prevent new student and faculty orders. Cashier walk-ins remain available.</small></span>
          </label>
        </div>
        <div class="settings-form-actions"><button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save store rules</button></div>
      </form>
    </div>
  </div>

  <div class="settings-section">
    <div class="settings-section-head"><span class="settings-section-icon"><i class="fa-solid fa-qrcode"></i></span>
      <div>
        <h2>GCash payment details</h2>
        <p class="sub">Set the merchant account name, number, and QR together. Students and faculty use these details to pay for preorders; the cashier still verifies each transaction in the merchant account.</p>
      </div>
    </div>
    <div class="settings-section-body">
      <?php if ($gcashQrKey && manualGcashImagePath($gcashQrKey, 'qr')): ?>
        <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:16px"><img src="<?= APP_URL ?>/api/gcash-qr.php?v=<?= e(rawurlencode($gcashQrKey)) ?>" alt="Current Kapehan GCash merchant QR" style="width:180px;height:180px;object-fit:contain;border:1px solid var(--border-color);border-radius:12px;background:#fff;padding:8px"><span class="form-hint">Current QR shown in the student and faculty manual payment step.</span></div>
      <?php else: ?><p class="form-hint" style="margin-bottom:16px">No merchant QR uploaded. Manual GCash checkout will continue showing the saved account name and number.</p><?php endif; ?>
      <form method="POST" enctype="multipart/form-data">
        <?= csrfField() ?><input type="hidden" name="save_gcash" value="1">
        <div class="settings-grid">
          <div class="form-group"><label class="form-label" for="gcash-name">Account name</label><input id="gcash-name" type="text" name="gcash_payment_name" class="form-control" maxlength="100" required value="<?= e($gcashName) ?>" placeholder="Name shown on the merchant account"></div>
          <div class="form-group"><label class="form-label" for="gcash-number">GCash number</label><input id="gcash-number" type="tel" name="gcash_payment_number" class="form-control" inputmode="numeric" required value="<?= e($gcashNumber) ?>" placeholder="09XXXXXXXXX"></div>
          <div class="form-group"><label class="form-label" for="gcash-qr-image"><?= $gcashQrKey ? 'Replace merchant QR image (optional)' : 'Upload merchant QR image (optional)' ?></label><input id="gcash-qr-image" type="file" name="gcash_qr_image" class="form-control" accept="image/png,image/jpeg,image/webp"><small class="form-hint">JPG, PNG, or WebP · up to 4 MB. Use the official merchant QR. Leave blank to keep the current QR.</small></div>
          <div class="form-group"><label class="form-label" for="gcash-confirm-password">Admin password</label><input id="gcash-confirm-password" type="password" name="confirm_password" class="form-control" autocomplete="current-password" required placeholder="Confirm these payment details"></div>
        </div>
        <div class="settings-form-actions"><button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save GCash payment details</button></div>
      </form>
    </div>
  </div>

  <section class="settings-shortcuts">
    <div class="settings-shortcuts-title">
      <h2>Management shortcuts</h2>
      <p>Related admin tools</p>
    </div>
    <div class="link-card-grid">
      <a href="<?= APP_URL ?>/admin/loyalty.php" class="link-card">
        <i class="fa-solid fa-arrow-up-right-from-square link-card-arrow" aria-hidden="true"></i>
        <div class="link-card-icon"><i class="fa-solid fa-award"></i></div>
        <div class="link-card-title">Loyalty Program</div>
        <div class="link-card-stat">Set spend per point, drink rewards, and customer adjustments</div>
      </a>

      <a href="<?= APP_URL ?>/admin/cashiers.php" class="link-card">
        <i class="fa-solid fa-arrow-up-right-from-square link-card-arrow" aria-hidden="true"></i>
        <div class="link-card-icon"><i class="fa-solid fa-users"></i></div>
        <div class="link-card-title">Cashier Accounts</div>
        <div class="link-card-stat"><?= $activeCashiers ?> active of <?= $totalCashiers ?> total</div>
      </a>

      <a href="<?= APP_URL ?>/admin/feedback.php" class="link-card">
        <i class="fa-solid fa-arrow-up-right-from-square link-card-arrow" aria-hidden="true"></i>
        <div class="link-card-icon"><i class="fa-solid fa-star"></i></div>
        <div class="link-card-title">Customer Feedback</div>
        <div class="link-card-stat">
          <?= $feedbackTotal ?> review<?= $feedbackTotal !== 1 ? 's' : '' ?>
          <?php if ($feedbackAvg !== null): ?> &middot; <?= $feedbackAvg ?> ★ avg<?php endif; ?>
        </div>
      </a>

      <a href="<?= APP_URL ?>/settings.php" class="link-card">
        <i class="fa-solid fa-arrow-up-right-from-square link-card-arrow" aria-hidden="true"></i>
        <div class="link-card-icon"><i class="fa-solid fa-id-badge"></i></div>
        <div class="link-card-title">My Admin Profile</div>
        <div class="link-card-stat">Change your name, email, or password</div>
      </a>
    </div>
  </section>
</div>

<?php layoutFooter(); ?>