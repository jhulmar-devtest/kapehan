<?php
require_once __DIR__ . '/../../config/init.php';
require_once __DIR__ . '/../../includes/inventory.php';
require_once __DIR__ . '/../../includes/order-pricing.php';
requireRole(ROLE_FACULTY);
$db = Database::getInstance();
$asapRemainingDrinks = max(0, asapPreparationWorkloadLimit() - asapPreparationWorkload($db));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['place_order'])) {
  verifyCsrf();
  if (!onlineOrderingEnabled()) {
    flash('global', 'Online ordering is temporarily paused. Please try again later.', 'error');
    redirect(APP_URL . '/faculty/cart.php');
  }
  date_default_timezone_set('Asia/Manila');
  $currentHour = (int)date('G');
  if ($currentHour < 7 || $currentHour >= 20) {
    flash('global', 'Orders cannot be placed outside of store hours (7:00 AM – 8:00 PM).', 'error');
    redirect(APP_URL . '/faculty/cart.php');
  }
  $items  = json_decode($_POST['cart_json'] ?? '[]', true);
  $methodRaw = sanitizeString($_POST['payment_method'] ?? '');
  $ref       = sanitizeString($_POST['reference_no'] ?? '', 100);
  // Map UI labels to DB ENUM values
  $onlineMethods = ['GCash', 'PayMaya', 'Online Banking'];
  $method = in_array($methodRaw, $onlineMethods, true) ? $methodRaw : PAY_ONLINE;
  $notes  = sanitizeString($_POST['notes'] ?? '', 500);
  $deliveryLocation = sanitizeString($_POST['delivery_location'] ?? '', 255);

  $pickupTime = sanitizeString($_POST['pickup_time'] ?? '', 10);

  if (empty($items)) {
    flash('global', 'Your cart is empty.', 'error');
    redirect(APP_URL . '/faculty/cart.php');
  }
  if (empty($ref)) {
    flash('global', 'Reference number is required.', 'error');
    redirect(APP_URL . '/faculty/cart.php');
  }
  if (empty($pickupTime)) {
    flash('global', 'Please select a pickup time before placing your order.', 'error');
    redirect(APP_URL . '/faculty/cart.php');
  }
  $totalQuantity = submittedOrderQuantityTotal($items);
  if ($totalQuantity === null) {
    flash('global', 'Please check the quantities in your cart and try again.', 'error');
    redirect(APP_URL . '/faculty/cart.php');
  }
  if (strtoupper($pickupTime) === 'ASAP' && $totalQuantity > asapOrderQuantityLimit()) {
    flash('global', 'ASAP pickup is available for orders of up to ' . asapOrderQuantityLimit() . ' items. Please choose a scheduled pickup time.', 'error');
    redirect(APP_URL . '/faculty/cart.php');
  }
  if ($deliveryLocation === '') {
    flash('global', 'Please enter where your order should be delivered.', 'error');
    redirect(APP_URL . '/faculty/cart.php');
  }

  // Validate pickup time format and range
  $storeOpen  = strtotime('07:00');
  $storeClose = strtotime('20:00');
  $pickupTs   = strtotime($pickupTime);
  if ($pickupTime !== 'ASAP' && ($pickupTs === false || $pickupTs < $storeOpen || $pickupTs > $storeClose)) {
    flash('global', 'Invalid pickup time selected.', 'error');
    redirect(APP_URL . '/faculty/cart.php');
  }

  // Check if the chosen slot (non-ASAP) is already taken by a pending/active order
  if ($pickupTime !== 'ASAP') {
    try {
      $slotStmt = $db->prepare("SELECT COUNT(*) FROM orders WHERE pickup_time = ? AND status IN ('pending','preparing','ready') AND faculty_id != ?");
      $slotStmt->execute([$pickupTime, currentUserId()]);
      if ((int)$slotStmt->fetchColumn() > 0) {
        flash('global', 'That pickup time was just taken. Please choose another slot.', 'error');
        redirect(APP_URL . '/faculty/cart.php');
      }
    } catch (\Throwable $e) {
      error_log('pickup_time slot check failed: ' . $e->getMessage());
    }
  }

  $total = 0;
  $details = [];
  $ok = true;
  foreach ($items as $item) {
    try {
      $line = priceOrderLine($db, is_array($item) ? [
        'product_id' => $item['id'] ?? 0,
        'qty' => $item['qty'] ?? 0,
        'displayed_price' => $item['displayed_price'] ?? $item['price'] ?? null,
        'size' => $item['size'] ?? '',
        'sugar' => $item['sugar'] ?? '',
        'addon_ids' => $item['addon_ids'] ?? [],
        'addon_quantities' => $item['addon_quantities'] ?? [],
        'custom_note' => $item['custom_note'] ?? '',
      ] : []);
    } catch (RuntimeException $e) {
      flash('global', $e->getMessage(), 'error');
      $ok = false;
      break;
    }
    $total += $line['sub'];
    $details[] = $line;
  }

  if ($ok) {
    $db->beginTransaction();
    try {
      if (strtoupper($pickupTime) === 'ASAP') {
        lockAsapPreparationWorkload($db, date('Y-m-d'));
        if (asapPreparationWorkload($db) + $totalQuantity > asapPreparationWorkloadLimit()) {
          throw new RuntimeException('ASAP pickup is temporarily full because the preparation queue is busy. Please choose a scheduled pickup time.');
        }
      }
      $orderNo = generateOrderNumber();
      $db->prepare("INSERT INTO orders (order_number,order_type,status,faculty_id,total_amount,notes,delivery_location,pickup_time) VALUES (?,?,?,?,?,?,?,?)")
        ->execute([$orderNo, ORDER_PREORDER, STATUS_PENDING, currentUserId(), $total, $notes, $deliveryLocation, $pickupTime]);
      $orderId = (int)$db->lastInsertId();
      // customization_note column added by customization_migration.sql
      $stmt = $db->prepare("INSERT INTO order_details (order_id,product_id,quantity,price_at_time,subtotal,customization_note) VALUES (?,?,?,?,?,?)");
      foreach ($details as $d) {
        $stmt->execute([$orderId, $d['product_id'], $d['qty'], $d['price'], $d['sub'], $d['note']]);
        saveOrderLineAddonSnapshots($db, (int) $db->lastInsertId(), $d['addons']);
      }
      reserveInventoryForOrder($db, $orderId, ROLE_FACULTY, (int) currentUserId());
      $db->prepare("INSERT INTO payments (order_id,payment_method,amount_paid,payment_status,reference_number,paid_at) VALUES (?,?,?,?,?,NOW())")
        ->execute([$orderId, $method, $total, PAY_STATUS_PAID, $ref]);
      $db->commit();
      auditLog(ROLE_FACULTY, currentUserId(), 'place_preorder', 'orders', $orderId);
      flash('global', "Order {$orderNo} placed! Show your order QR at the counter to claim it.", 'success');
      redirect(APP_URL . '/faculty/dashboard.php');
    } catch (\Throwable $e) {
      $db->rollBack();
      error_log($e->getMessage());
      flash('global', $e instanceof RuntimeException ? $e->getMessage() : 'Order failed. Please try again.', 'error');
      redirect(APP_URL . '/faculty/cart.php');
    }
  } else {
    redirect(APP_URL . '/faculty/cart.php');
  }
}

$imgBase  = APP_URL . '/../uploads/products/';

// Fetch already-taken pickup slots (pending / preparing / ready orders)
// Wrapped in try/catch in case pickup_time column hasn't been migrated yet
$takenSlots = [];
try {
  $takenStmt = $db->query(
    "SELECT pickup_time FROM orders WHERE pickup_time IS NOT NULL AND pickup_time != 'ASAP' AND status IN ('pending','preparing','ready')"
  );
  $takenSlots = $takenStmt->fetchAll(\PDO::FETCH_COLUMN);
} catch (\Throwable $e) {
  // Column likely doesn't exist yet — run: ALTER TABLE orders ADD COLUMN pickup_time VARCHAR(10) NULL DEFAULT NULL;
  error_log('pickup_time column missing: ' . $e->getMessage());
}

// Load product images for cart thumbnails
$products = $db->query(
  "SELECT p.id, p.image_path FROM products p JOIN categories c ON c.id = p.category_id WHERE p.is_available = 1 AND p.archived_at IS NULL AND c.archived_at IS NULL"
)->fetchAll();

layoutHeader('My Cart', '');
?>
<style>
  /* Payment icon colors (platform brand colors as local vars) */
  :root {
    --pay-gcash: #007AFF;
    --pay-paymaya: #4caf50;
  }

  /* ── Cart Page ─────────────────────────────────────────────── */
  .cart-layout {
    display: grid;
    grid-template-columns: 1fr 360px;
    gap: var(--space-6);
    align-items: start;
  }

  @media (max-width: 860px) {
    .cart-layout {
      grid-template-columns: 1fr;
    }

    .cart-sidebar {
      order: -1;
    }
  }

  /* Cart item row */
  .cart-item-row {
    display: grid;
    grid-template-columns: 52px 44px 1fr 72px 28px;
    align-items: center;
    gap: var(--space-3);
    padding: var(--space-3) 0;
    border-bottom: 1px solid var(--border-color);
    animation: rowIn 0.2s ease both;
  }

  .cart-item-row:last-child {
    border-bottom: none;
  }

  @keyframes rowIn {
    from {
      opacity: 0;
      transform: translateX(-8px);
    }

    to {
      opacity: 1;
      transform: translateX(0);
    }
  }

  /* Col 1 — Image */
  .cart-item-thumb {
    width: 52px;
    height: 52px;
    flex-shrink: 0;
    border-radius: var(--radius-sm);
    background: var(--surface-raised);
    border: 1px solid var(--border-color);
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .cart-item-thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }

  .cart-item-thumb-icon {
    font-size: 18px;
    color: var(--border-strong);
  }

  /* Col 3 — Name */
  .cart-item-info {
    min-width: 0;
  }

  .cart-item-name {
    font-size: 0.86rem;
    font-weight: 700;
    color: var(--text-color);
    line-height: 1.3;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .cart-item-unit {
    font-size: 0.70rem;
    color: var(--text-muted);
    margin-top: 1px;
  }

  .cart-item-note {
    font-size: 0.68rem;
    color: var(--text-muted);
    margin-top: 1px;
    line-height: 1.35;
  }

  /* Col 2 — Quantity control (vertical: + / count / −) */
  .qty-control {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 2px;
  }

  .qty-btn {
    width: 28px;
    height: 20px;
    border-radius: var(--radius-xs);
    background: var(--surface-raised);
    border: 1px solid var(--border-color);
    font-size: 13px;
    font-weight: 700;
    color: var(--text-secondary);
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all var(--transition-fast);
    font-family: inherit;
    line-height: 1;
  }

  .qty-btn:hover {
    background: var(--primary-color);
    color: var(--text-on-primary);
    border-color: var(--primary-color);
  }

  .qty-btn.minus:hover {
    background: var(--status-cancelled-bg);
    color: var(--status-cancelled);
    border-color: var(--status-cancelled-border);
  }

  .qty-input {
    width: 34px;
    height: 24px;
    text-align: center;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-xs);
    background: var(--surface-color);
    font-size: 0.84rem;
    font-weight: 700;
    font-family: inherit;
    color: var(--text-color);
    outline: none;
  }

  .qty-input:focus {
    border-color: var(--primary-color);
  }

  /* Col 4 — Amount */
  .cart-item-sub {
    text-align: right;
    font-size: 0.88rem;
    font-weight: 800;
    color: var(--text-color);
  }

  .cart-remove {
    width: 30px;
    height: 30px;
    flex-shrink: 0;
    border-radius: var(--radius-sm);
    background: transparent;
    border: 1px solid transparent;
    color: var(--text-muted);
    font-size: 12px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all var(--transition-fast);
  }

  .cart-remove:hover {
    background: var(--status-cancelled-bg);
    border-color: var(--status-cancelled-border);
    color: var(--status-cancelled);
  }

  /* Empty cart */
  .cart-empty-state {
    text-align: center;
    padding: var(--space-10) var(--space-6);
  }

  .cart-empty-state i {
    font-size: 40px;
    color: var(--border-strong);
    display: block;
    margin-bottom: var(--space-4);
  }

  .cart-empty-state h3 {
    font-size: 1rem;
    font-weight: 700;
    margin-bottom: var(--space-2);
  }

  .cart-empty-state p {
    font-size: 0.84rem;
    color: var(--text-muted);
  }

  /* Order summary */
  .summary-line {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: var(--space-2) 0;
    font-size: 0.84rem;
    color: var(--text-secondary);
  }

  .summary-total {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: var(--space-4) 0 var(--space-3);
    border-top: 2px solid var(--border-color);
    margin-top: var(--space-2);
  }

  .summary-total-label {
    font-size: 0.80rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-secondary);
  }

  .summary-total-value {
    font-size: 1.50rem;
    font-weight: 800;
    color: var(--primary-color);
    letter-spacing: -0.02em;
    transition: all 0.2s cubic-bezier(0.34, 1.2, 0.64, 1);
  }

  /* Payment method tabs */
  .pay-tabs {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: var(--space-2);
    margin-bottom: var(--space-4);
  }

  .pay-tab {
    border: 1.5px solid var(--border-color);
    border-radius: var(--radius-sm);
    padding: var(--space-3) var(--space-2);
    text-align: center;
    cursor: pointer;
    transition: all var(--transition-fast);
    background: var(--surface-color);
  }

  .pay-tab:hover {
    border-color: var(--primary-color);
    background: var(--primary-subtle);
  }

  .pay-tab.active {
    border-color: var(--primary-color);
    background: var(--primary-subtle);
    box-shadow: 0 0 0 2px var(--primary-subtle);
  }

  .pay-tab input {
    display: none;
  }

  .pay-tab-icon {
    font-size: 18px;
    margin-bottom: 4px;
  }

  .pay-tab-label {
    font-size: 0.72rem;
    font-weight: 700;
    color: var(--text-secondary);
    display: block;
  }

  .pay-tab.active .pay-tab-label {
    color: var(--primary-color);
  }

  /* Pickup time selector */
  .pickup-section {
    margin-bottom: var(--space-4);
  }

  .pickup-label {
    font-size: 0.76rem;
    font-weight: 600;
    color: var(--text-secondary);
    margin-bottom: var(--space-3);
    display: block;
  }

  .pickup-select {
    width: 100%;
    height: 42px;
    border: 1.5px solid var(--border-color);
    border-radius: var(--radius-sm);
    background: var(--surface-color);
    color: var(--text-color);
    font-size: 0.88rem;
    font-weight: 600;
    font-family: inherit;
    padding: 0 var(--space-3);
    outline: none;
    cursor: pointer;
    transition: border-color var(--transition-fast);
  }

  .pickup-select:focus {
    border-color: var(--primary-color);
  }

  .pickup-select.selected {
    border-color: var(--status-ready);
  }

  /* Pickup warning notice */
  .pickup-warning {
    display: flex;
    align-items: flex-start;
    gap: var(--space-3);
    background: #fff8e1;
    border: 1px solid #f9a825;
    border-radius: var(--radius-sm);
    padding: var(--space-3) var(--space-4);
    margin-top: var(--space-3);
    font-size: 0.76rem;
    line-height: 1.55;
    color: #5d4037;
  }

  .pickup-warning i {
    color: #f57f17;
    font-size: 15px;
    flex-shrink: 0;
    margin-top: 1px;
  }

  .pickup-warning strong {
    display: block;
    font-size: 0.78rem;
    margin-bottom: 2px;
    color: #e65100;
  }

  /* Place order button */
  .place-btn {
    width: 100%;
    height: 48px;
    background: var(--primary-color);
    color: var(--text-on-primary);
    border: none;
    border-radius: var(--radius-md);
    font-size: 0.92rem;
    font-weight: 700;
    font-family: inherit;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: var(--space-2);
    box-shadow: var(--shadow-primary);
    transition: all var(--transition-fast);
  }

  .place-btn:hover {
    background: var(--primary-dark);
    transform: translateY(-1px);
    box-shadow: 0 6px 20px rgba(192, 57, 43, 0.38);
  }

  .place-btn:active {
    transform: translateY(0);
  }

  .place-btn:disabled {
    opacity: 0.45;
    cursor: not-allowed;
    pointer-events: none;
    transform: none;
  }

  /* faculty ID reminder */
  .id-reminder {
    display: flex;
    align-items: flex-start;
    gap: var(--space-3);
    background: var(--accent-subtle);
    border: 1px solid rgba(240, 180, 41, 0.25);
    border-radius: var(--radius-sm);
    padding: var(--space-3) var(--space-4);
    margin-top: var(--space-4);
    font-size: 0.78rem;
    line-height: 1.5;
    color: var(--text-secondary);
  }

  .id-reminder i {
    color: var(--accent-dark);
    font-size: 14px;
    flex-shrink: 0;
    margin-top: 1px;
  }

  /* Hide number input spinners */
  input[type=number]::-webkit-inner-spin-button,
  input[type=number]::-webkit-outer-spin-button {
    -webkit-appearance: none;
    margin: 0;
  }

  input[type=number] {
    appearance: textfield;
    -moz-appearance: textfield;
  }
</style>

<div class="page-header">
  <div>
    <div class="page-header-title">My Cart</div>
    <div class="page-header-sub">Review your items and complete payment to place your order</div>
  </div>
  <div class="page-header-actions">
    <a href="<?= APP_URL ?>/student/menu.php" class="btn btn-ghost btn-sm">
      <i class="fa-solid fa-arrow-left"></i> Back to Menu
    </a>
  </div>
</div>
<?php showFlash('global'); ?>

<div class="cart-layout">

  <!-- Left: Cart items -->
  <div class="card">
    <div class="card-header">
      <div class="card-title"><i class="fa-solid fa-cart-shopping"></i> Cart Items</div>
      <span class="text-muted" id="item-count" style="font-size:0.78rem"></span>
    </div>
    <div id="cart-display" style="padding:0 var(--space-5)">
      <div class="cart-empty-state">
        <i class="fa-solid fa-cart-shopping"></i>
        <h3>Loading cart…</h3>
      </div>
    </div>
  </div>

  <!-- Right: Sidebar -->
  <div class="cart-sidebar">

    <!-- Order summary -->
    <div class="card mb-4">
      <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-receipt"></i> Order Summary</div>
      </div>
      <div class="card-body" style="padding-bottom:var(--space-3)">
        <div class="summary-line">
          <span>Subtotal</span>
          <span id="sub-total">₱0.00</span>
        </div>
        <div class="summary-line">
          <span>Service fee</span>
          <span style="color:var(--status-ready);font-weight:600">Free</span>
        </div>
        <div class="summary-total">
          <div class="summary-total-label">Total</div>
          <div class="summary-total-value" id="order-total">₱0.00</div>
        </div>
      </div>
    </div>

    <!-- Checkout form -->
    <div class="card">
      <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-money-bill-transfer"></i> Payment</div>
      </div>
      <div class="card-body">
        <?php
        date_default_timezone_set('Asia/Manila');
        $currentHour = (int)date('G');
        $storeIsOpen = $currentHour >= 7 && $currentHour < 20;
        $orderingAllowed = onlineOrderingEnabled();
        ?>
        <?php if (!$storeIsOpen): ?>
          <div style="text-align:center;padding:var(--space-6) var(--space-4)">
            <div style="font-size:36px;margin-bottom:var(--space-4)">🔒</div>
            <div style="font-size:0.95rem;font-weight:700;color:var(--text-color);margin-bottom:var(--space-3)">
              We're Closed Right Now
            </div>
            <div style="font-size:0.80rem;color:var(--text-muted);line-height:1.6;">
              Orders can only be placed during store hours:<br>
              <strong style="color:var(--text-secondary)">7:00 AM – 8:00 PM</strong>
            </div>
            <div style="margin-top:var(--space-4);background:#fff8e1;border:1px solid #f9a825;border-radius:var(--radius-sm);padding:var(--space-3) var(--space-4);font-size:0.76rem;color:#5d4037;line-height:1.55;text-align:left">
              <i class="fa-solid fa-triangle-exclamation" style="color:#f57f17"></i>
              &nbsp;<strong>Do not send any GCash payment right now.</strong> The store is closed and your payment will not be accepted — you'll just lose your money with nothing to show for it. Wait until the store opens before paying and placing your order.
            </div>
          </div>
        <?php elseif (!$orderingAllowed): ?>
          <div style="text-align:center;padding:var(--space-6) var(--space-4)">
            <div style="font-size:36px;margin-bottom:var(--space-4)"><i class="fa-solid fa-store"></i></div>
            <div style="font-size:0.95rem;font-weight:700;color:var(--text-color);margin-bottom:var(--space-3)">Online Ordering Is Paused</div>
            <div style="font-size:0.80rem;color:var(--text-muted);line-height:1.6">The shop is temporarily not accepting online orders. Please try again later.</div>
          </div>
        <?php else: ?>
          <form id="checkout-form" method="POST">
            <?= csrfField() ?>
            <input type="hidden" name="place_order" value="1">
            <input type="hidden" name="cart_json" id="cart-json">

            <!-- Pickup Time -->
            <div class="pickup-section">
              <label class="pickup-label">
                <i class="fa-solid fa-clock"></i>&nbsp; Pickup Time <span class="req">*</span>
              </label>
              <select name="pickup_time" id="pickup-time" class="pickup-select" required>
                <option value="">— Select pickup time —</option>
                <?php
                date_default_timezone_set('Asia/Manila');
                $now        = time();
                $openH      = 7;
                $closeH     = 20;
                $minAhead   = 50 * 60; // 50 minutes lead time

                // Build slots every 30 min from open to close
                $slotTs = mktime($openH, 0, 0);
                $closeTs = mktime($closeH, 0, 0);

                // ASAP = first slot (always available)
                $asapLabel = 'ASAP (earliest available)';
                echo '<option value="ASAP"' . ($asapRemainingDrinks <= 0 ? ' disabled' : '') . '>' . $asapLabel . '</option>';

                while ($slotTs <= $closeTs) {
                  $slotStr   = date('H:i', $slotTs);       // e.g. "09:30"
                  $slotLabel = date('g:i A', $slotTs);     // e.g. "9:30 AM"
                  $isTaken   = in_array($slotStr, $takenSlots);
                  $isTooEarly = ($slotTs - $now) < $minAhead;

                  if ($isTaken) {
                    echo '<option value="' . $slotStr . '" disabled>' . $slotLabel . ' — Unavailable</option>';
                  } elseif ($isTooEarly) {
                    // skip past/too-soon slots silently
                  } else {
                    echo '<option value="' . $slotStr . '">' . $slotLabel . '</option>';
                  }
                  $slotTs += 30 * 60;
                }
                ?>
              </select>
              <small id="asap-availability-note" class="form-hint">ASAP is limited to <?= (int) asapOrderQuantityLimit() ?> items per order and pauses while the preparation queue is full. Choose a scheduled pickup time when unavailable.</small>

              <div class="pickup-warning" id="pickup-warning" style="display:none">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <div>
                  <strong>⚠️ Important Notice</strong>
                  Please pick up your order at your selected time. If you fail to pick up on time, we cannot be held responsible for any changes in product quality — such as iced drinks losing their chill, or hot drinks and food going cold. <strong>By placing this order, you accept full responsibility.</strong>
                </div>
              </div>
            </div>

            <!-- GCash payment -->
            <input type="hidden" name="payment_method" value="GCash">
            <div style="display:flex;align-items:center;gap:var(--space-3);background:var(--primary-subtle);border:1.5px solid var(--primary-color);border-radius:var(--radius-sm);padding:var(--space-3) var(--space-4);margin-bottom:var(--space-4)">
              <span style="font-size:20px;color:var(--pay-gcash)"><i class="fa-solid fa-mobile-screen-button"></i></span>
              <span style="font-size:0.88rem;font-weight:700;color:var(--pay-gcash)">GCash</span>
              <span style="font-size:0.75rem;color:var(--text-muted);margin-left:auto">Only accepted payment</span>
            </div>

            <div class="form-group">
              <label class="form-label">
                Reference Number <span class="req">*</span>
              </label>
              <input type="text" name="reference_no" id="ref-input" class="form-control"
                required placeholder="e.g. 09123456789" autocomplete="off"
                style="font-family:monospace;letter-spacing:0.04em;font-size:0.88rem">
              <div class="form-hint" id="ref-hint">Enter your GCash reference number</div>
            </div>

            <div class="form-group">
              <label class="form-label">Notes <span style="font-weight:400;color:var(--text-muted)">(optional)</span></label>
              <textarea name="notes" class="form-control" rows="2"
                placeholder="Special instructions, sugar level, etc."></textarea>
            </div>

            <div class="form-group">
              <label class="form-label" for="delivery-location">Delivery location <span class="req">*</span></label>
              <input type="text" name="delivery_location" id="delivery-location" class="form-control" maxlength="255" required placeholder="Building, office, or room">
              <div class="form-hint">Tell us where on campus to deliver your order.</div>
            </div>

            <button type="submit" class="place-btn" id="place-btn" disabled>
              <i class="fa-solid fa-lock"></i>
              Place Order · <span id="btn-total">₱0.00</span>
            </button>

            <div class="id-reminder">
              <i class="fa-solid fa-id-card"></i>
              <div>Show your <strong>order QR code</strong> at the counter to claim your order.</div>
            </div>

          </form>
        <?php endif; ?>
      </div>
    </div>

  </div><!-- /sidebar -->
</div>

<!-- Product image lookup from PHP (for thumbnails in cart) -->
<script>
  <?php
  $imageMap = [];
  foreach ($products as $p) {
    if (!empty($p['image_path']) && file_exists(UPLOAD_DIR . $p['image_path'])) {
      $imageMap[$p['id']] = $imgBase . $p['image_path'];
    }
  }
  ?>
  const productImages = <?= json_encode($imageMap, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>

<script>
  /* ── Cart state ───────────────────────────────── */
  function getCart() {
    return JSON.parse(sessionStorage.getItem('faculty_cart') || '{}');
  }

  function saveCart(c) {
    sessionStorage.setItem('faculty_cart', JSON.stringify(c));
  }

  function changeQty(key, delta) {
    const cart = getCart();
    if (!cart[key]) return;
    cart[key].qty = Math.max(0, cart[key].qty + delta);
    if (cart[key].qty === 0) delete cart[key];
    saveCart(cart);
    renderCart();
  }

  function setQty(key, val) {
    const cart = getCart();
    const qty = parseInt(val, 10);
    if (isNaN(qty) || qty <= 0) delete cart[key];
    else if (cart[key]) cart[key].qty = qty;
    saveCart(cart);
    renderCart();
  }

  function removeItem(key) {
    const cart = getCart();
    delete cart[key];
    saveCart(cart);
    renderCart();
  }

  /* ── Pickup time ──────────────────────────────── */
  const pickupSel = document.getElementById('pickup-time');
  const pickupWarning = document.getElementById('pickup-warning');
  const asapAvailabilityUrl = <?= json_encode(APP_URL . '/api/pickup-slots.php?date=' . date('Y-m-d')) ?>;
  const asapOption = pickupSel ? pickupSel.querySelector('option[value="ASAP"]') : null;
  let asapRemainingDrinks = <?= (int) $asapRemainingDrinks ?>;
  const asapOrderQuantityLimit = <?= (int) asapOrderQuantityLimit() ?>;

  function applyAsapAvailability() {
    if (!asapOption) return;
    const requested = Object.values(getCart()).reduce((sum, item) => sum + (parseInt(item.qty, 10) || 0), 0);
    const tooManyItems = requested > asapOrderQuantityLimit;
    const unavailable = tooManyItems || requested > asapRemainingDrinks;
    asapOption.disabled = unavailable;
    asapOption.textContent = tooManyItems ? 'ASAP — order is over the item limit' : (unavailable ? 'ASAP — busy, choose scheduled pickup' : 'ASAP (earliest available)');
    if (unavailable && pickupSel.value === 'ASAP') {
      pickupSel.value = '';
      pickupSel.classList.remove('selected');
      if (pickupWarning) pickupWarning.style.display = 'none';
    }
  }

  async function refreshAsapAvailability() {
    try {
      const response = await fetch(asapAvailabilityUrl, {
        cache: 'no-store',
        credentials: 'same-origin'
      });
      const slots = await response.json();
      const asap = Array.isArray(slots) ? slots.find(slot => slot.value === 'ASAP') : null;
      if (asap) asapRemainingDrinks = asap.full ? Math.min(0, parseInt(asap.remaining_drinks ?? 0, 10)) : Math.max(0, parseInt(asap.remaining_drinks ?? 0, 10));
      else asapRemainingDrinks = 0;
      applyAsapAvailability();
      updatePlaceBtn();
    } catch (_) {
      // The checkout endpoint remains authoritative if this availability refresh fails.
    }
  }

  function updatePlaceBtn() {
    applyAsapAvailability();
    const cart = getCart();
    const hasItems = Object.keys(cart).length > 0;
    const hasPickup = pickupSel && pickupSel.value !== '';
    const btn = document.getElementById('place-btn');
    if (btn) btn.disabled = !(hasItems && hasPickup);
  }

  if (pickupSel) {
    pickupSel.addEventListener('change', function() {
      if (this.value) {
        this.classList.add('selected');
        if (pickupWarning) pickupWarning.style.display = 'flex';
      } else {
        this.classList.remove('selected');
        if (pickupWarning) pickupWarning.style.display = 'none';
      }
      updatePlaceBtn();
    });
  }

  /* ── Render ───────────────────────────────────── */
  function renderCart() {
    const cart = getCart();
    const keys = Object.keys(cart);
    const el = document.getElementById('cart-display');

    document.getElementById('item-count').textContent =
      keys.length > 0 ? keys.length + (keys.length === 1 ? ' item' : ' items') : '';

    if (keys.length === 0) {
      el.innerHTML =
        '<div class="cart-empty-state">' +
        '<i class="fa-solid fa-cart-shopping"></i>' +
        '<h3>Your cart is empty</h3>' +
        '<p><a href="menu.php" style="color:var(--primary-color);font-weight:600">Browse the menu →</a></p>' +
        '</div>';
      setTotals(0);
      document.getElementById('place-btn').disabled = true;
      document.getElementById('cart-json').value = '[]';
      return;
    }

    let total = 0,
      html = '',
      cartArr = [];
    keys.forEach(key => {
      const item = cart[key];
      const id = item.productId;
      const sub = item.price * item.qty;
      total += sub;
      cartArr.push({
        id,
        qty: item.qty,
        displayed_price: item.price,
        size: item.size || '',
        sugar: item.sugar || '',
        addon_ids: item.addon_ids || [],
        addon_quantities: item.addon_quantities || {},
        custom_note: item.customNote || ''
      });

      const imgSrc = productImages[id];
      const thumb = imgSrc ?
        '<img src="' + imgSrc + '" alt="' + item.name + '">' :
        '<span class="cart-item-thumb-icon"><i class="fa-solid fa-mug-hot"></i></span>';

      const noteHtml = item.note ?
        '<div class="cart-item-note">' + item.note + '</div>' :
        '';
      html +=
        '<div class="cart-item-row" id="row-' + key + '">' +

        /* Col 1 — Image */
        '<div class="cart-item-thumb">' + thumb + '</div>' +

        /* Col 2 — Qty (stacked: + / input / −) */
        '<div class="qty-control">' +
        '<button class="qty-btn" onclick="changeQty(\'' + key + '\',1)" title="Increase">+</button>' +
        '<input class="qty-input" type="number" min="1" max="99" value="' + item.qty + '" ' +
        'onchange="setQty(\'' + key + '\',this.value)" ' +
        'onblur="setQty(\'' + key + '\',this.value)" ' +
        'onclick="this.select()">' +
        '<button class="qty-btn minus" onclick="changeQty(\'' + key + '\',-1)" title="Decrease">−</button>' +
        '</div>' +

        /* Col 3 — Name + note + unit price */
        '<div class="cart-item-info">' +
        '<div class="cart-item-name">' + item.name + '</div>' +
        noteHtml +
        '<div class="cart-item-unit">₱' + parseFloat(item.price).toFixed(2) + ' each</div>' +
        '</div>' +

        /* Col 4 — Subtotal */
        '<div class="cart-item-sub">₱' + sub.toFixed(2) + '</div>' +

        /* Col 5 — Remove */
        '<button class="cart-remove" onclick="removeItem(\'' + key + '\')" title="Remove">' +
        '<i class="fa-solid fa-xmark"></i>' +
        '</button>' +

        '</div>';
    });

    el.innerHTML = '<div style="padding:0">' + html + '</div>';
    setTotals(total);
    document.getElementById('cart-json').value = JSON.stringify(cartArr);
    updatePlaceBtn();
    document.getElementById('btn-total').textContent = '₱' + total.toFixed(2);
  }

  function setTotals(total) {
    document.getElementById('sub-total').textContent = '₱' + total.toFixed(2);
    document.getElementById('order-total').textContent = '₱' + total.toFixed(2);
    document.getElementById('btn-total').textContent = '₱' + total.toFixed(2);
  }

  /* ── Submit ───────────────────────────────────── */
  document.getElementById('checkout-form').addEventListener('submit', function() {
    const cart = getCart();
    const cartArr = Object.entries(cart).map(([key, i]) => ({
      id: i.productId,
      qty: i.qty,
      displayed_price: i.price,
      size: i.size || '',
      sugar: i.sugar || '',
      addon_ids: i.addon_ids || [],
      addon_quantities: i.addon_quantities || {},
      custom_note: i.customNote || ''
    }));
    document.getElementById('cart-json').value = JSON.stringify(cartArr);
    sessionStorage.removeItem('faculty_cart'); // clear immediately before page unloads
  });

  renderCart();
  refreshAsapAvailability();
  window.setInterval(refreshAsapAvailability, 20000);
  // initial button state after pickup listener is set
  updatePlaceBtn();
</script>
<?php layoutFooter(); ?>
