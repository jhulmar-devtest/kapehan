<?php
require_once __DIR__ . '/../../config/init.php';
require_once __DIR__ . '/../../includes/cash-drawer.php';
require_once __DIR__ . '/../../includes/inventory.php';
require_once __DIR__ . '/../../includes/loyalty.php';
require_once __DIR__ . '/../../includes/order-pricing.php';
requireRole(ROLE_CASHIER);
$db = Database::getInstance();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['process_order'])) {
  verifyCsrf();
  $items        = json_decode($_POST['cart_items'] ?? '[]', true);
  $payMethod    = in_array($_POST['pay_method'] ?? '', ['cash', 'GCash']) ? $_POST['pay_method'] : 'cash';
  $cash         = $payMethod === 'cash' ? round((float)($_POST['cash_received'] ?? 0), 2) : 0;
  $gcashRef     = $payMethod === 'GCash' ? trim((string) ($_POST['gcash_reference'] ?? '')) : null;
  $denomsRaw    = json_decode($_POST['denominations'] ?? '{}', true) ?: [];
  $discountType = sanitizeString($_POST['discount_type'] ?? 'none');
  if (!in_array($discountType, ['none', 'pwd', 'senior'])) $discountType = 'none';
  $loyaltyType = sanitizeString($_POST['loyalty_customer_type'] ?? '');
  $loyaltyIdentifier = sanitizeString($_POST['loyalty_customer_identifier'] ?? '', 30);
  $redeemPoints = ($_POST['redeem_points'] ?? '') === '1';
  $redeemProductId = max(0, (int) ($_POST['loyalty_reward_product_id'] ?? 0));
  $redeemGeneralPoints = max(0, (int) ($_POST['redeem_general_points'] ?? 0));
  if ($loyaltyType !== '' && !in_array($loyaltyType, [ROLE_STUDENT, ROLE_FACULTY], true)) $loyaltyType = '';
  if ($loyaltyIdentifier === '') $loyaltyType = '';
  if ($redeemPoints && $loyaltyType === '') {
    flash('global', 'Look up a student or faculty account before redeeming points.', 'error');
    redirect(APP_URL . '/cashier/walkin.php');
  }

  // Validate GCash reference
  if ($payMethod === 'GCash' && empty($gcashRef)) {
    flash('global', 'GCash reference number is required.', 'error');
    redirect(APP_URL . '/cashier/walkin.php');
  }
  if ($payMethod === 'GCash') {
    if ($refError = gcashRefInputError($gcashRef)) {
      flash('global', $refError, 'error');
      redirect(APP_URL . '/cashier/walkin.php');
    }
    $gcashRef = normalizeGcashRef($gcashRef);
    if (gcashRefInUse($db, $gcashRef)) {
      flash('global', 'This GCash reference number was already used for another order.', 'error');
      redirect(APP_URL . '/cashier/walkin.php');
    }
  }

  $validDenoms = [1000, 500, 200, 100, 50, 20, 10, 5, 1, 0.50, 0.25];
  $denoms = [];
  foreach ($validDenoms as $d) {
    $key = (string)$d;
    $qty = max(0, (int)($denomsRaw[$key] ?? 0));
    if ($qty > 0) $denoms[$key] = $qty;
  }

  if (empty($items)) {
    flash('global', 'Cart is empty.', 'error');
    redirect(APP_URL . '/cashier/walkin.php');
  }

  $subtotal = 0;
  $details  = [];
  $allOk    = true;
  foreach ($items as $item) {
    try {
      $line = priceOrderLine($db, is_array($item) ? $item : []);
    } catch (RuntimeException $e) {
      flash('global', $e->getMessage(), 'error');
      $allOk = false;
      break;
    }
    $subtotal += $line['sub'];
    $details[] = $line;
  }

  // Menu prices are VAT-inclusive. For a PWD/Senior sale, remove the included
  // VAT first, then apply the 20% privilege discount to the VAT-exclusive base.
  $subtotalAmount = round($subtotal, 2);
  $includedVat    = round($subtotalAmount * 12 / 112, 2);
  $vatExemption   = $discountType !== 'none' ? $includedVat : 0.0;
  $vatAmount      = $discountType !== 'none' ? 0.0 : $includedVat;
  $vatExclusive   = round($subtotalAmount - $includedVat, 2);
  $discountAmount = $discountType !== 'none' ? round($vatExclusive * 0.20, 2) : 0.0;
  $total          = round($subtotalAmount - $vatExemption - $discountAmount, 2);

  if ($allOk) {
    $gcashRefLockName = null;
    $db->beginTransaction();
    try {
      lockAsapPreparationWorkload($db, date('Y-m-d'));
      if ($payMethod === 'GCash') {
        $gcashRefLockName = gcashRefLock($db, $gcashRef);
        if ($gcashRefLockName === null) throw new RuntimeException('Another order is using this GCash reference. Please try again.');
        if (gcashRefInUse($db, $gcashRef)) throw new RuntimeException('This GCash reference number was already used for another order.');
      }
      $activeDrawer = getOpenCashDrawer($db, true);
      if (!$activeDrawer || $activeDrawer['business_date'] !== date('Y-m-d')) {
        throw new RuntimeException('The drawer day is not open for today. Close any overdue drawer, then open today’s drawer before processing walk-in orders.');
      }
      $drawerDayId = (int)$activeDrawer['id'];
      if (cashDrawerHasPendingHandoff($db, $drawerDayId)) {
        throw new RuntimeException('Walk-in payments are paused until the incoming cashier confirms or disputes the pending handoff.');
      }
      $customer = null;
      $customerId = null;
      if ($loyaltyType !== '') {
        $customer = loyaltyFindAccount($db, $loyaltyType, $loyaltyIdentifier, true);
        if (!$customer) throw new RuntimeException('That student or faculty account could not be found or is inactive. Please look it up again.');
        $customerId = (int) $customer['id'];
      }
      $redemption = ['points' => 0, 'discount' => 0.0];
      if ($redeemPoints) {
        $customerBalance = loyaltyPointsBalance($db, $loyaltyType, $customerId);
        if ($redeemGeneralPoints > 0 && $redeemProductId > 0) throw new RuntimeException('Choose either a drink reward or a points discount for this order.');
        $redemption = $redeemGeneralPoints > 0
          ? loyaltyRedemptionForGeneralDiscount($db, $customerBalance, $redeemGeneralPoints, $total)
          : loyaltyRedemptionForProduct($db, $customerBalance, $redeemProductId, $details, $total);
        if ($redemption['points'] < 1) throw new RuntimeException($redemption['message'] ?? 'That drink reward is no longer available.');
      }
      $total = round($total - $redemption['discount'], 2);
      if ($payMethod === 'GCash') {
        $cash = $total;
        $change = 0;
      } else {
        if ($cash < $total) throw new RuntimeException('Cash received is less than the total after points redemption.');
        $change = round($cash - $total, 2);
      }
      // See api/checkout.php for why this retries: generateOrderNumber()
      // is count-then-insert, which can collide under concurrent cashiers
      // ringing up orders at the same moment — exactly the situation a
      // busy till hits most often. Retrying regenerates a fresh number
      // instead of failing an order the cashier already collected cash for.
      $orderNo = '';
      $maxAttempts = 5;
      for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
        $orderNo = generateOrderNumber();
        try {
          $studentId = $customer && $loyaltyType === ROLE_STUDENT ? $customerId : null;
          $facultyId = $customer && $loyaltyType === ROLE_FACULTY ? $customerId : null;
          $db->prepare("INSERT INTO orders (order_number,order_type,status,walkin_prep_status,cashier_id,student_id,faculty_id,total_amount,subtotal_amount,vat_amount,vat_exemption_amount,discount_type,discount_amount) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
            ->execute([$orderNo, ORDER_WALKIN, STATUS_CLAIMED, 'preparing', currentUserId(), $studentId, $facultyId, $total, $subtotalAmount, $vatAmount, $vatExemption, $discountType, $discountAmount]);
          break; // success
        } catch (\PDOException $e) {
          if ($e->getCode() === '23000' && $attempt < $maxAttempts) {
            continue; // order_number collision — regenerate and retry
          }
          throw $e;
        }
      }
      $orderId = (int)$db->lastInsertId();
      $stmt = $db->prepare("INSERT INTO order_details (order_id,product_id,quantity,price_at_time,subtotal,customization_note,sugar_level,sweetness_percent,sweetness_measure_snapshot) VALUES (?,?,?,?,?,?,?,?,?)");
      foreach ($details as $d) {
        $stmt->execute([$orderId, $d['product_id'], $d['qty'], $d['price'], $d['sub'], $d['note'], $d['sugar_level'], $d['sweetness_percent'], $d['sweetness_measure_snapshot']]);
        $detailId = (int) $db->lastInsertId();
        saveOrderLineAddonSnapshots($db, $detailId, $d['addons']);
        saveOrderLineSweetenerSnapshots($db, $detailId, $d['qty'], $d['sweetener_ingredients']);
      }
      $db->prepare("INSERT INTO payments (order_id,drawer_day_id,payment_method,amount_paid,change_given,reference_number,payment_status,paid_at) VALUES (?,?,?,?,?,?,?,NOW())")
        ->execute([$orderId, $drawerDayId, $payMethod, $cash, $change, $gcashRef, PAY_STATUS_PAID]);
      $paymentId = (int)$db->lastInsertId();

      if ($customer) {
        loyaltyRedeemForOrder($db, $loyaltyType, $customerId, $orderId, $total + $redemption['discount'], $redeemPoints, ROLE_CASHIER, (int) currentUserId(), $redeemProductId, $details, $redeemGeneralPoints);
        loyaltyAwardOrder($db, $orderId, ROLE_CASHIER, (int) currentUserId());
      }

      // A paid walk-in enters preparation immediately, so deduct its recipe
      // quantities as part of the same transaction.
      deductInventoryForOrder($db, $orderId, ROLE_CASHIER, currentUserId());

      // Denominations only apply to cash payments
      if ($payMethod === 'cash' && !empty($denoms)) {
        $dstmt = $db->prepare("INSERT INTO payment_denominations (payment_id,denomination,quantity) VALUES (?,?,?)");
        foreach ($denoms as $d => $qty) $dstmt->execute([$paymentId, (float)$d, $qty]);
      }

      $db->commit();
      gcashRefUnlock($db, $gcashRefLockName);
      $gcashRefLockName = null;
      auditLog(ROLE_CASHIER, currentUserId(), 'create_walkin_order', 'orders', $orderId);
      $_SESSION['last_order_id'] = $orderId;

      if ($payMethod === 'GCash') {
        flash('global', "Order {$orderNo} processed via GCash and added to the preparation queue. Ref: {$gcashRef}", 'success');
      } else {
        flash('global', "Order {$orderNo} processed and added to the preparation queue. Change: " . peso($change), 'success');
      }
      redirect(APP_URL . '/cashier/receipt.php');
    } catch (\Throwable $e) {
      $db->rollBack();
      gcashRefUnlock($db, $gcashRefLockName);
      error_log($e->getMessage());
      flash('global', $e instanceof RuntimeException ? $e->getMessage() : 'Order failed. Please try again.', 'error');
      redirect(APP_URL . '/cashier/walkin.php');
    }
  } else {
    redirect(APP_URL . '/cashier/walkin.php');
  }
}

$loyaltyRules = loyaltyRules($db);
$loyaltyProductRewards = loyaltyProductRewards($db);

// Fetch all products, explicitly selecting parent_id and attaching total_sold via the summary view
$allProducts = $db->query(
  "SELECT p.*, c.name AS cat_name, c.id AS cat_id,
           c.parent_id AS cat_parent, cp.id AS group_id,
           COALESCE(prs.total_sold, 0) AS total_sold,
           CASE WHEN EXISTS (
               SELECT 1 FROM addons a
               WHERE a.status = 'active' AND a.archived_at IS NULL
                 AND EXISTS (SELECT 1 FROM addon_ingredients ai WHERE ai.addon_id = a.id)
           ) THEN 1 ELSE 0 END AS has_addons,
           EXISTS (SELECT 1 FROM product_ingredients pi WHERE pi.product_id = p.id) AS has_inventory
   FROM products p
   JOIN categories c  ON p.category_id = c.id
   LEFT JOIN categories cp ON c.parent_id = cp.id
   LEFT JOIN product_rating_summary prs ON prs.product_id = p.id
   WHERE c.name != 'Add-ons' AND p.archived_at IS NULL AND c.archived_at IS NULL
   ORDER BY c.sort_order, p.name"
)->fetchAll();
$stockAvailability = inventoryProductAvailabilityMap($db, array_column($allProducts, 'id'));
foreach ($allProducts as &$product) {
  if ($product['is_available'] && !($stockAvailability[(int) $product['id']] ?? true)) $product['is_available'] = 0;
}
unset($product);

// Threshold logic: Calculate top-5 best sellers 
$soldCounts = array_column($allProducts, 'total_sold');
rsort($soldCounts);
$bestSellerThreshold = $soldCounts[min(4, count($soldCounts) - 1)] ?? 0;

$allCats = $db->query("SELECT * FROM categories WHERE name != 'Add-ons' AND archived_at IS NULL ORDER BY sort_order")->fetchAll();
$posSizeOptions = $db->query("SELECT label, price_adjustment FROM size_options WHERE is_active = 1 AND archived_at IS NULL ORDER BY sort_order, label")->fetchAll(PDO::FETCH_ASSOC);
$catsByParent = [];
foreach ($allCats as $cat) {
  if ($cat['parent_id']) $catsByParent[$cat['parent_id']][] = $cat;
}
$catGroups     = array_filter($allCats, fn($c) => $c['parent_id'] === null && !empty($catsByParent[$c['id']]));
$catStandalone = array_filter($allCats, fn($c) => $c['parent_id'] === null && empty($catsByParent[$c['id']]));

$imgBase = APP_URL . '/../uploads/products/';
$openDrawer = getOpenCashDrawer($db);
$drawerReady = $openDrawer
  && $openDrawer['business_date'] === date('Y-m-d')
  && !cashDrawerHasPendingHandoff($db, (int)$openDrawer['id']);
layoutHeader('Walk-in POS', '');
?>
<style>
  input::-webkit-outer-spin-button,
  input::-webkit-inner-spin-button {
    -webkit-appearance: none;
    margin: 0;
  }

  input[type=number] {
    appearance: textfield;
    -moz-appearance: textfield;
  }

  :root {
    --pos-cart-w: 410px;
  }

  @media (max-width: 1180px) {
    :root {
      --pos-cart-w: 340px;
    }
  }

  @media (max-width: 900px) {
    :root {
      --pos-cart-w: 300px;
    }
  }

  .pos-wrap {
    margin-right: calc(var(--pos-cart-w) + var(--space-5));
    padding-bottom: var(--space-6);
  }

  .pos-menu {
    display: flex;
    flex-direction: column;
    gap: var(--space-3);
  }

  .pos-menu-head {
    position: sticky;
    top: var(--header-h);
    z-index: 42;
    padding: 8px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    background: var(--surface-color);
    box-shadow: var(--shadow-sm);
  }

  .filter-bar-wrap {
    display: flex;
    flex-direction: column;
    gap: 8px;
    flex-shrink: 0;
    margin-bottom: 8px;
    position: sticky;
    top: calc(var(--header-h) + 76px);
    z-index: 41;
    padding: 6px 8px 8px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    background: var(--surface-color);
    box-shadow: var(--shadow-xs);
  }

  .cat-pills {
    display: flex;
    align-items: center;
    gap: 6px;
    overflow-x: auto;
    scrollbar-width: none;
    flex-wrap: nowrap;
    -webkit-overflow-scrolling: touch;
    padding-bottom: 2px;
    scroll-padding-inline: 12px;
    scroll-snap-type: x proximity;
  }

  .cat-pills::-webkit-scrollbar {
    display: none;
  }

  .cat-pill {
    height: 48px;
    padding: 0 17px;
    border-radius: var(--radius-full);
    font-size: 0.86rem;
    font-weight: 600;
    font-family: inherit;
    cursor: pointer;
    border: 1.5px solid var(--border-color);
    background: var(--surface-color);
    color: var(--text-muted);
    white-space: nowrap;
    transition: all 0.15s;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    touch-action: manipulation;
    scroll-snap-align: start;
  }

  .cat-pill:focus-visible,
  .sub-pill:focus-visible {
    outline: 2px solid var(--primary-color);
    outline-offset: 2px;
  }

  .cat-pill:hover {
    border-color: var(--primary-color);
    color: var(--primary-color);
  }

  .cat-pill.active {
    background: var(--primary-color);
    color: var(--text-on-primary);
    border-color: var(--primary-color);
    box-shadow: var(--shadow-primary);
  }

  .filter-sub {
    padding: 6px 0 0;
    border-top: 1px dashed var(--border-color);
    display: none;
    margin-top: 2px;
  }

  .filter-sub.open {
    display: flex;
  }

  .sub-pill {
    height: 42px;
    padding: 0 15px;
    font-size: 0.78rem;
    background: var(--surface-raised);
    border-color: transparent;
  }

  .pos-search-wrap {
    position: relative;
    flex: 1;
  }

  .pos-search-wrap i {
    position: absolute;
    left: 11px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--text-muted);
    font-size: 13px;
    pointer-events: none;
  }

  .pos-search {
    width: 100%;
    height: 48px;
    padding: 0 14px 0 40px;
    border: 1.5px solid var(--border-color);
    border-radius: var(--radius-sm);
    font-size: 1rem;
    font-family: inherit;
    color: var(--text-color);
    background: var(--surface-color);
    outline: none;
    transition: border-color var(--transition-fast), box-shadow var(--transition-fast);
  }

  .pos-search:focus {
    border-color: var(--primary-color);
    box-shadow: 0 0 0 3px var(--primary-subtle);
  }

  .pos-cart {
    position: fixed;
    top: var(--header-h);
    right: 0;
    width: var(--pos-cart-w);
    height: calc(100vh - var(--header-h));
    background: var(--surface-color);
    border-left: 1.5px solid var(--border-color);
    display: flex;
    flex-direction: column;
    box-shadow: var(--shadow-lg);
    overflow: hidden;
    z-index: 90;
  }

  .pos-cart-close-btn {
    display: none;
    width: 40px;
    height: 40px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-sm);
    background: var(--surface-raised);
    color: var(--text-secondary);
    align-items: center;
    justify-content: center;
    font-size: 15px;
    flex-shrink: 0;
  }

  .pos-cart-close-btn:hover,
  .pos-cart-close-btn:focus-visible {
    background: var(--primary-subtle);
    border-color: var(--primary-color);
    color: var(--primary-color);
  }

  .pos-cart-body {
    min-height: 0;
  }

  .pos-cart-fab.hidden {
    display: none;
  }

  .pos-cart-fab:focus-visible,
  .pos-cart-handle:focus-visible {
    outline: 3px solid var(--primary-color);
    outline-offset: 2px;
  }

  @media (max-width: 1100px) {
    .pos-wrap {
      margin-right: 0;
      padding-bottom: calc(88px + env(safe-area-inset-bottom, 0px));
    }

    .pos-cart {
      top: var(--header-h);
      right: 0;
      bottom: 0;
      width: min(420px, calc(100vw - 16px));
      height: auto;
      max-height: none;
      border-left: 1.5px solid var(--border-color);
      border-top: none;
      border-radius: var(--radius-lg) 0 0 var(--radius-lg);
      transform: translateX(105%);
      transition: transform var(--transition-slow);
      z-index: 120;
    }

    .pos-cart.cart-open {
      transform: translateX(0);
    }

    .pos-cart-handle {
      display: none;
    }

    .pos-cart:not(.cart-open)>* {
      visibility: hidden;
    }

    .pos-cart-close-btn {
      display: flex;
    }

    .pos-cart-backdrop {
      position: fixed;
      inset: var(--header-h) 0 0;
      z-index: 110;
      border: 0;
      background: rgba(24, 18, 14, 0.36);
      opacity: 0;
      pointer-events: none;
      transition: opacity var(--transition-fast);
    }

    .pos-cart-backdrop.visible {
      opacity: 1;
      pointer-events: auto;
    }

    .pos-cart-fab {
      display: flex;
      position: fixed;
      right: 16px;
      bottom: calc(16px + env(safe-area-inset-bottom, 0px));
      z-index: 130;
      max-width: calc(100vw - 32px);
      min-height: 52px;
      padding: 0 18px;
      border: 0;
      border-radius: var(--radius-full);
      background: var(--text-color);
      color: var(--text-on-primary);
      align-items: center;
      justify-content: center;
      gap: 10px;
      font-size: 0.88rem;
      font-weight: 700;
      font-family: inherit;
      white-space: nowrap;
      box-shadow: var(--shadow-xl);
      cursor: pointer;
    }

    .pos-cart-fab:hover {
      background: var(--primary-color);
    }

    .pos-cart-fab-count {
      padding: 2px 8px;
      border-radius: var(--radius-full);
      background: var(--primary-color);
      color: #fff;
      font-size: 0.72rem;
      font-weight: 800;
    }

    .pos-cart-fab-total {
      font-weight: 800;
    }
  }

  @media (max-width: 768px) {
    :root {
      --pos-cart-w: 100vw;
    }

    .pos-cart {
      position: fixed;
      top: auto;
      bottom: 0;
      left: 0;
      right: 0;
      width: 100%;
      height: auto;
      max-height: 75vh;
      border-left: none;
      border-top: 2px solid var(--border-color);
      border-radius: var(--radius-lg) var(--radius-lg) 0 0;
      box-shadow: 0 -8px 32px rgba(24, 18, 14, 0.12);
      transform: translateY(calc(100% - 60px));
      transition: transform var(--transition-slow);
    }

    .pos-cart.cart-open {
      transform: translateY(0);
    }

    .pos-cart-handle {
      display: flex;
      width: 100%;
      min-height: 44px;
      justify-content: center;
      padding: 12px 0 8px;
      flex-shrink: 0;
      cursor: pointer;
      border: 0;
      background: transparent;
    }

    .pos-cart:not(.cart-open)>.pos-cart-handle {
      visibility: visible;
    }

    .pos-cart-footer {
      padding-bottom: calc(16px + env(safe-area-inset-bottom, 0px));
    }

    .pos-cart-handle::before {
      content: '';
      display: block;
      width: 40px;
      height: 5px;
      background: var(--border-strong);
      border-radius: 3px;
    }

    .pos-cart-fab {
      right: auto;
      left: 50%;
      transform: translateX(-50%);
    }
  }

  @media (min-width: 1101px) {

    .pos-cart-handle,
    .pos-cart-close-btn,
    .pos-cart-backdrop,
    .pos-cart-fab {
      display: none;
    }
  }

  .pos-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
    gap: 12px;
  }

  @media (min-width: 540px) {
    .pos-grid {
      grid-template-columns: repeat(auto-fill, minmax(178px, 1fr));
    }
  }

  @media (min-width: 1101px) {
    .pos-grid {
      grid-template-columns: repeat(auto-fill, minmax(185px, 1fr));
    }
  }

  @media (max-width: 1100px) {
    .filter-bar-wrap {
      top: calc(var(--header-h) + 76px);
    }
  }

  @media (max-width: 700px) {
    .pos-grid {
      grid-template-columns: repeat(auto-fill, minmax(145px, 1fr));
      gap: 9px;
    }

    .filter-bar-wrap {
      top: calc(var(--header-h) + 76px);
    }
  }

  .pos-card {
    background: var(--surface-color);
    border: 1.5px solid var(--border-color);
    border-radius: var(--radius-md);
    overflow: hidden;
    cursor: pointer;
    transition: all var(--transition-fast);
    box-shadow: var(--shadow-xs);
    user-select: none;
    position: relative;
    min-height: 100%;
    touch-action: manipulation;
    -webkit-tap-highlight-color: transparent;
  }

  .pos-card:hover {
    border-color: var(--primary-color);
    box-shadow: var(--shadow-md);
    transform: translateY(-2px);
  }

  .pos-card:active {
    transform: scale(0.97);
    box-shadow: var(--shadow-xs);
  }

  .pos-card:focus-visible {
    outline: 2px solid var(--primary-color);
    outline-offset: 2px;
  }

  .pos-card-unavail-overlay {
    position: absolute;
    inset: 0;
    background: rgba(0, 0, 0, 0.45);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 5;
  }

  .pos-card-unavail-badge {
    background: var(--status-cancelled);
    color: var(--text-on-primary);
    font-size: 0.58rem;
    font-weight: 700;
    padding: 3px 8px;
    border-radius: var(--radius-full);
    text-transform: uppercase;
    letter-spacing: 0.06em;
  }

  .pos-card.in-cart {
    border-color: var(--primary-color);
    background: var(--primary-subtle);
  }

  .pos-card.in-cart::after {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: calc(var(--radius-md) - 1px);
    border: 1.5px solid var(--primary-color);
    pointer-events: none;
  }

  .pos-card-img {
    position: relative;
    width: 100%;
    aspect-ratio: 4 / 3;
    background: var(--surface-raised);
    overflow: hidden;
  }

  .pos-card-img>* {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .pos-card-img img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.3s ease;
  }

  .pos-card:hover .pos-card-img img {
    transform: scale(1.05);
  }

  .pos-card-img-icon {
    font-size: 30px;
    color: var(--border-strong);
  }

  .pos-best-seller {
    position: absolute;
    top: 6px;
    left: 6px;
    right: auto;
    bottom: auto;
    background: linear-gradient(135deg, #f59e0b, #d97706);
    color: #fff;
    font-size: 0.62rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    padding: 3px 6px;
    border-radius: var(--radius-sm);
    display: flex;
    align-items: center;
    gap: 3px;
    box-shadow: 0 2px 6px rgba(217, 119, 6, 0.4);
    z-index: 10;
  }

  .pos-qty-badge {
    position: absolute;
    top: 6px;
    right: 6px;
    background: var(--primary-color);
    color: var(--text-on-primary);
    font-size: 0.68rem;
    font-weight: 800;
    width: 22px;
    height: 22px;
    border-radius: var(--radius-full);
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: var(--shadow-primary);
    opacity: 0;
    transform: scale(0.6);
    transition: opacity 0.15s, transform 0.2s cubic-bezier(0.34, 1.4, 0.64, 1);
    z-index: 10;
  }

  .pos-card.in-cart .pos-qty-badge {
    opacity: 1;
    transform: scale(1);
  }

  .pos-card-body {
    padding: 11px 12px 12px;
  }

  .pos-card-name {
    font-size: 0.88rem;
    font-weight: 600;
    color: var(--text-color);
    line-height: 1.3;
    margin-bottom: 8px;
    overflow: hidden;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    -webkit-box-orient: vertical;
  }

  .pos-card-price {
    font-size: 0.98rem;
    font-weight: 800;
    color: var(--primary-color);
  }

  .pos-card-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
  }

  .pos-card-add {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    min-height: 30px;
    padding: 4px 9px;
    border-radius: 999px;
    color: var(--primary-color);
    background: var(--primary-subtle);
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
  }

  .pos-card.in-cart .pos-card-add {
    color: #fff;
    background: var(--primary-color);
  }

  @media (hover: none) {
    .pos-card:hover {
      border-color: var(--border-color);
      box-shadow: var(--shadow-xs);
      transform: none;
    }

    .pos-card:hover .pos-card-img img {
      transform: none;
    }

    .pos-card:active {
      border-color: var(--primary-color);
      background: var(--primary-subtle);
      transform: scale(.99);
    }
  }

  .pos-no-results {
    grid-column: 1/-1;
    text-align: center;
    padding: var(--space-8);
    color: var(--text-muted);
    font-size: 0.84rem;
  }

  .pos-cart-head {
    padding: 16px;
    border-bottom: 1px solid var(--border-color);
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-shrink: 0;
    background: var(--surface-color);
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
    z-index: 2;
  }

  .pos-cart-title {
    font-size: 1rem;
    font-weight: 800;
    color: var(--text-color);
    display: flex;
    align-items: center;
    gap: var(--space-2);
  }

  .pos-cart-title i {
    color: var(--primary-color);
  }

  .pos-item-chip {
    font-size: 0.7rem;
    font-weight: 800;
    background: var(--primary-subtle);
    color: var(--primary-color);
    padding: 4px 11px;
    border-radius: var(--radius-full);
  }

  .pos-cart-clear-btn {
    width: 34px;
    height: 34px;
    background: var(--surface-raised);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-sm);
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    color: var(--text-muted);
    font-size: 13px;
    transition: all var(--transition-fast);
  }

  .pos-cart-clear-btn:hover {
    background: var(--status-cancelled-bg);
    color: var(--status-cancelled);
    border-color: var(--status-cancelled-border);
    transform: scale(1.05);
  }

  .pos-cart-body {
    flex: 1;
    overflow-y: auto;
    overflow-x: hidden;
    display: flex;
    flex-direction: column;
    scrollbar-width: thin;
    scrollbar-color: var(--border-color) transparent;
    background: var(--surface-raised);
  }

  .pos-cart-body::-webkit-scrollbar {
    width: 4px;
  }

  .pos-cart-body::-webkit-scrollbar-thumb {
    background: var(--border-color);
    border-radius: 4px;
  }

  .pos-cart-items {
    flex-shrink: 0;
    padding: 10px;
    display: flex;
    flex-direction: column;
    gap: 10px;
  }

  .pos-cart-empty {
    padding: var(--space-8) var(--space-6);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: var(--space-3);
    color: var(--text-muted);
    height: 100%;
  }

  .pos-cart-empty i {
    font-size: 40px;
    opacity: 0.15;
    margin-bottom: 10px;
  }

  .pos-cart-empty span {
    font-size: 0.9rem;
    font-weight: 600;
  }

  .pos-cart-footer {
    padding: 16px;
    border-bottom: 1px solid var(--border-color);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    background: var(--surface-color);
    box-shadow: 0 -1px 3px rgba(0, 0, 0, 0.02);
    z-index: 2;
  }

  .pos-process-btn {
    background: var(--primary-color);
    color: var(--text-on-primary);
    border: none;
    border-radius: var(--radius-sm);
    width: 100%;
    padding: 15px 18px;
    font-size: 0.98rem;
    font-weight: 700;
    cursor: pointer;
    transition: background var(--transition-fast), transform var(--transition-fast);
    box-shadow: var(--shadow-sm);
  }

  .pos-process-btn:hover:not(:disabled) {
    background: var(--primary-dark);
    transform: translateY(-1px);
    box-shadow: var(--shadow-md);
  }

  .pos-process-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
    filter: grayscale(100%);
  }

  .pos-item {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 14px;
    background: var(--surface-color);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    box-shadow: var(--shadow-xs);
    transition: transform var(--transition-fast), box-shadow var(--transition-fast);
    position: relative;
  }

  .pos-item:hover {
    box-shadow: var(--shadow-sm);
    border-color: rgba(192, 57, 43, 0.3);
  }

  .pos-item-thumb {
    width: 60px;
    height: 60px;
    min-width: 60px;
    min-height: 60px;
    flex-shrink: 0;
    align-self: stretch;
    border-radius: var(--radius-sm);
    background: var(--surface-raised);
    border: 1px solid var(--border-color);
    overflow: hidden;
    position: relative;
  }

  .pos-item-thumb img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100% !important;
    object-fit: cover;
    display: block;
  }

  .pos-item-thumb-icon {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .pos-item-main {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 4px;
  }

  .pos-item-name {
    font-size: 0.95rem;
    font-weight: 700;
    color: var(--text-color);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .pos-item-note {
    font-size: 0.76rem;
    color: var(--text-muted);
    font-style: italic;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  .pos-item-addons {
    display: grid;
    gap: 3px;
    margin: 2px 0;
  }

  .pos-item-addon {
    display: flex;
    align-items: flex-start;
    gap: 5px;
    color: var(--primary-color);
    font-size: 0.75rem;
    line-height: 1.35;
    overflow-wrap: anywhere;
  }

  .pos-item-addon i {
    margin-top: 2px;
    font-size: 0.65rem;
    flex: 0 0 auto;
  }

  .pos-item-unit-price {
    font-size: 0.8rem;
    font-weight: 600;
    color: var(--primary-color);
  }

  .pos-item-right {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 8px;
    flex-shrink: 0;
  }

  .pos-item-sub {
    font-size: 1.02rem;
    font-weight: 800;
    color: var(--text-color);
  }

  .pos-item-stepper {
    display: flex;
    align-items: center;
    gap: 5px;
    background: transparent;
    border: 0;
    border-radius: var(--radius-full);
    padding: 0;
    width: max-content;
  }

  .pos-qty-btn {
    display: grid;
    place-items: center;
    width: 30px;
    height: 30px;
    border: 1px solid var(--border-color);
    border-radius: 9px;
    background: var(--surface-color);
    color: var(--primary-color);
    font-size: 17px;
    font-weight: 700;
    line-height: 1;
    cursor: pointer;
    transition: background var(--transition-fast), border-color var(--transition-fast), color var(--transition-fast), transform var(--transition-fast), opacity var(--transition-fast);
  }

  .pos-qty-btn:hover:not(:disabled) {
    background: var(--primary-color);
    border-color: var(--primary-color);
    color: var(--text-on-primary);
  }

  .pos-qty-btn.minus {
    color: var(--status-cancelled);
  }

  .pos-qty-btn.minus:hover:not(:disabled) {
    background: var(--status-cancelled);
    border-color: var(--status-cancelled);
    color: var(--text-on-primary);
  }

  .pos-qty-btn:active:not(:disabled) {
    transform: scale(.94);
  }

  .pos-qty-btn:disabled {
    background: var(--surface-raised);
    color: var(--text-muted);
    cursor: not-allowed;
    opacity: .5;
  }

  .pos-qty-btn:focus-visible {
    outline: 2px solid var(--primary-color);
    outline-offset: 2px;
  }

  .pos-qty-input {
    width: 46px;
    height: 28px;
    padding: 0 3px;
    text-align: center;
    background: var(--surface-color);
    border: 1px solid var(--border-color);
    border-radius: 6px;
    font-size: 0.85rem;
    font-weight: 800;
    color: var(--text-color);
    outline: none;
  }

  .pos-qty-input:focus-visible {
    border-color: var(--primary-color);
    box-shadow: 0 0 0 2px var(--primary-subtle);
  }

  .pos-item-actions {
    position: absolute;
    top: -8px;
    right: -8px;
    display: flex;
    gap: 4px;
  }

  .pos-item-edit,
  .pos-item-remove {
    width: 22px;
    height: 22px;
    border-radius: 50%;
    background: var(--surface-color);
    border: 1px solid var(--border-color);
    color: var(--text-muted);
    font-size: 10px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all var(--transition-fast);
    box-shadow: var(--shadow-xs);
    opacity: 1;
  }

  .pos-item-edit:hover {
    background: var(--primary-color);
    color: var(--text-on-primary);
    border-color: var(--primary-color);
  }

  .pos-item-remove:hover {
    background: var(--status-cancelled);
    color: #fff;
    border-color: var(--status-cancelled);
  }

  .pos-totals {
    background: var(--surface-color);
    padding: 16px;
    flex-shrink: 0;
    box-shadow: 0 -4px 12px rgba(0, 0, 0, 0.03);
    z-index: 2;
  }

  .pos-totals-line {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 5px 0;
    font-size: 0.88rem;
    color: var(--text-muted);
  }

  .pos-totals-line .lbl {
    font-weight: 600;
  }

  .pos-totals-line .val {
    font-weight: 700;
    color: var(--text-color);
  }

  .pos-totals-line .val.discount {
    color: var(--status-ready);
    background: rgba(5, 150, 105, 0.1);
    padding: 2px 6px;
    border-radius: 4px;
  }

  .pos-totals-line.loyalty-saving .lbl,
  .pos-totals-line.loyalty-saving .val {
    color: #16834b;
  }

  .pos-totals-line.loyalty-saving .val {
    background: #e9f8ef;
  }

  .loyalty-pos-box {
    margin-top: 12px;
    padding: 14px;
    border: 1px solid var(--border-color);
    border-radius: 14px;
    background: var(--surface-raised);
  }

  .loyalty-pos-head {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    margin-bottom: 12px;
  }

  .loyalty-pos-icon {
    display: grid;
    place-items: center;
    flex: 0 0 34px;
    width: 34px;
    height: 34px;
    border-radius: 11px;
    color: #16834b;
    background: #e9f8ef;
  }

  .loyalty-pos-title {
    margin: 0;
    font-size: 13px;
    font-weight: 800;
    color: var(--text-primary);
  }

  .loyalty-pos-subtitle {
    margin: 3px 0 0;
    font-size: 11px;
    line-height: 1.4;
    color: var(--text-muted);
  }

  .loyalty-search-label {
    display: block;
    margin: 0 0 4px;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .04em;
    color: var(--text-muted);
  }

  .loyalty-identity-row {
    display: grid;
    grid-template-columns: 100px minmax(0, 1fr);
    gap: 8px;
  }

  .loyalty-search-actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    margin-top: 8px;
  }

  .loyalty-search-actions .btn {
    min-height: 36px;
    padding: 7px 9px;
  }

  .loyalty-customer-result {
    display: grid;
    grid-template-columns: 28px minmax(0, 1fr) auto;
    align-items: center;
    gap: 8px;
    min-height: 54px;
    margin-top: 10px;
    padding: 9px 10px;
    border: 1px solid var(--border-color);
    border-radius: 11px;
    background: var(--surface-color);
  }

  .loyalty-result-icon {
    display: grid;
    place-items: center;
    width: 28px;
    height: 28px;
    border-radius: 50%;
    color: var(--text-muted);
    background: var(--surface-raised);
  }

  .loyalty-result-copy {
    min-width: 0;
  }

  .loyalty-result-title {
    display: block;
    overflow: hidden;
    color: var(--text-primary);
    font-size: 11px;
    font-weight: 800;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .loyalty-result-detail {
    display: block;
    margin-top: 2px;
    color: var(--text-muted);
    font-size: 10px;
    line-height: 1.35;
  }

  .loyalty-balance-badge {
    padding: 5px 7px;
    border-radius: 999px;
    color: #137443;
    background: #e9f8ef;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
  }

  .loyalty-customer-result[data-state="success"] {
    border-color: #b9e4ca;
    background: #f7fcf8;
  }

  .loyalty-customer-result[data-state="success"] .loyalty-result-icon {
    color: #16834b;
    background: #e9f8ef;
  }

  .loyalty-customer-result[data-state="error"] {
    border-color: #f1c6c3;
    background: #fff9f8;
  }

  .loyalty-customer-result[data-state="error"] .loyalty-result-icon {
    color: var(--primary-color);
    background: var(--primary-subtle);
  }

  .loyalty-redemption-heading {
    margin: 13px 0 7px;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .06em;
    text-transform: uppercase;
    color: var(--text-muted);
  }

  .loyalty-redemption-option {
    padding: 10px;
    border: 1px solid var(--border-color);
    border-radius: 11px;
    background: var(--surface-color);
  }

  .loyalty-redemption-option+.loyalty-redemption-option {
    margin-top: 7px;
  }

  .loyalty-option-label {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 11px;
    font-weight: 800;
    color: var(--text-primary);
    cursor: pointer;
  }

  .loyalty-option-label input {
    flex: 0 0 auto;
    accent-color: #16834b;
  }

  .loyalty-option-help {
    display: block;
    margin: 4px 0 0 23px;
    color: var(--text-muted);
    font-size: 10px;
    line-height: 1.4;
  }

  .loyalty-reward-select {
    margin-top: 8px;
    font-size: 11px;
  }

  .loyalty-redemption-option:has(input:checked) {
    border-color: #95d5ad;
    box-shadow: 0 0 0 2px rgba(22, 131, 75, .08);
  }

  .loyalty-redemption-option:has(input:disabled) {
    opacity: .68;
  }

  .loyalty-points-preview {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    margin-top: 9px;
    padding: 9px 10px;
    border-radius: 10px;
    color: #41604c;
    background: #edf7f0;
    font-size: 10px;
    line-height: 1.45;
  }

  .loyalty-points-preview i {
    margin-top: 1px;
    color: #16834b;
  }

  @media(max-width:480px) {
    .loyalty-identity-row {
      grid-template-columns: 88px minmax(0, 1fr);
    }
  }

  .pos-totals-line.total-final {
    padding: 12px 0 8px;
    border-top: 2px dashed var(--border-color);
    margin-top: 8px;
    align-items: flex-end;
  }

  .pos-totals-line.total-final .lbl {
    font-size: 0.92rem;
    font-weight: 800;
    color: var(--text-secondary);
    text-transform: uppercase;
    letter-spacing: 0.05em;
    margin-bottom: 4px;
  }

  .pos-totals-line.total-final .val {
    font-size: 2.2rem;
    font-weight: 900;
    color: var(--primary-color);
    line-height: 1;
  }

  .discount-row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px;
    border-top: 1px solid var(--border-color);
    margin-top: 12px;
  }

  .discount-label {
    font-size: 0.76rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--text-muted);
  }

  .discount-pills {
    display: flex;
    gap: 6px;
    flex: 1;
  }

  .discount-pill {
    flex: 1;
    height: 40px;
    border-radius: var(--radius-sm);
    font-size: 0.8rem;
    font-weight: 700;
    border: 1px solid var(--border-color);
    background: var(--surface-raised);
    color: var(--text-muted);
    cursor: pointer;
    transition: all var(--transition-fast);
  }

  .discount-pill.active {
    background: var(--text-color);
    color: var(--surface-color);
    border-color: var(--text-color);
    box-shadow: var(--shadow-sm);
  }

  .discount-pill.active.pwd {
    background: #2563eb;
    border-color: #2563eb;
    color: #fff;
  }

  .discount-pill.active.senior {
    background: #059669;
    border-color: #059669;
    color: #fff;
  }

  /* ── Payment modal ── */
  .cash-modal-overlay {
    position: fixed;
    inset: 0;
    z-index: 300;
    background: rgba(0, 0, 0, 0.65);
    backdrop-filter: blur(5px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: var(--space-5);
    opacity: 0;
    pointer-events: none;
    transition: opacity 0.25s ease;
  }

  .cash-modal-overlay.open {
    opacity: 1;
    pointer-events: all;
  }

  .cash-modal {
    background: var(--surface-color);
    border-radius: var(--radius-lg);
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
    width: 100%;
    max-width: 420px;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    transform: scale(0.95) translateY(20px);
    transition: transform 0.3s cubic-bezier(0.34, 1.1, 0.64, 1);
  }

  .cash-modal-overlay.open .cash-modal {
    transform: scale(1) translateY(0);
  }

  .cash-modal-header {
    padding: 20px 24px;
    border-bottom: 1px solid var(--border-color);
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: var(--surface-color);
  }

  .cash-modal-title {
    font-size: 1.1rem;
    font-weight: 800;
    color: var(--text-color);
    display: flex;
    align-items: center;
    gap: 8px;
  }

  .cash-modal-close {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: var(--surface-raised);
    border: none;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    color: var(--text-muted);
    font-size: 14px;
    transition: all var(--transition-fast);
  }

  .cash-modal-close:hover {
    background: var(--status-cancelled-bg);
    color: var(--status-cancelled);
    transform: rotate(90deg);
  }

  .cash-modal-due {
    padding: 20px 24px 0;
  }

  .cash-modal-due-inner {
    background: var(--primary-subtle);
    border: 1px solid rgba(192, 57, 43, 0.2);
    border-radius: var(--radius-md);
    padding: 14px 18px;
    display: flex;
    justify-content: space-between;
    align-items: center;
  }

  .cash-modal-due-lbl {
    font-size: 0.8rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--text-muted);
  }

  .cash-modal-due-val {
    font-size: 2rem;
    font-weight: 900;
    color: var(--primary-color);
  }

  /* Payment method tabs */
  .pay-tabs {
    display: flex;
    gap: 8px;
    padding: 16px 24px 0;
  }

  .pay-tab {
    flex: 1;
    height: 46px;
    border-radius: var(--radius-sm);
    font-size: 0.88rem;
    font-weight: 700;
    font-family: inherit;
    border: 1.5px solid var(--border-color);
    background: var(--surface-raised);
    color: var(--text-muted);
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    transition: all var(--transition-fast);
  }

  .pay-tab:hover {
    border-color: var(--primary-color);
    color: var(--primary-color);
  }

  .pay-tab.active-cash {
    background: var(--primary-color);
    border-color: var(--primary-color);
    color: var(--text-on-primary);
    box-shadow: var(--shadow-primary);
  }

  .pay-tab.active-gcash {
    background: #0052CC;
    border-color: #0052CC;
    color: #fff;
    box-shadow: 0 2px 8px rgba(0, 82, 204, 0.35);
  }

  .cash-modal-body {
    padding: 20px 24px;
    overflow-y: auto;
  }

  .cash-modal-footer {
    padding: 16px 24px 20px;
    border-top: 1px solid var(--border-color);
    background: var(--surface-raised);
  }

  .cash-modal-confirm-btn {
    width: 100%;
    height: 56px;
    background: var(--primary-color);
    color: var(--text-on-primary);
    border: none;
    border-radius: var(--radius-md);
    font-size: 1.08rem;
    font-weight: 800;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    box-shadow: var(--shadow-md);
    transition: all var(--transition-fast);
  }

  .cash-modal-confirm-btn:hover:not(:disabled) {
    background: var(--primary-dark);
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
  }

  .cash-modal-confirm-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
    filter: grayscale(100%);
  }

  .cash-modal-confirm-btn.gcash-btn {
    background: #0052CC;
    box-shadow: 0 2px 8px rgba(0, 82, 204, 0.35);
  }

  .cash-modal-confirm-btn.gcash-btn:hover:not(:disabled) {
    background: #003d99;
  }

  /* Cash panel */
  .cash-input-wrap {
    display: flex;
    flex-direction: column;
    gap: 12px;
  }

  .cash-input-field {
    width: 100%;
    height: 56px;
    border: 2px solid var(--border-color);
    border-radius: var(--radius-md);
    font-size: 1.6rem;
    font-weight: 800;
    font-family: inherit;
    color: var(--text-color);
    background: var(--surface-color);
    padding: 0 16px;
    outline: none;
    transition: border-color var(--transition-fast), box-shadow var(--transition-fast);
    text-align: right;
  }

  .cash-input-field:focus {
    border-color: var(--primary-color);
    box-shadow: 0 0 0 3px var(--primary-subtle);
  }

  .cash-quick-btns {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 8px;
  }

  .cash-quick-btn {
    height: 42px;
    border: 1.5px solid var(--border-color);
    border-radius: var(--radius-sm);
    background: var(--surface-raised);
    font-size: 0.88rem;
    font-weight: 700;
    font-family: inherit;
    color: var(--text-secondary);
    cursor: pointer;
    transition: all var(--transition-fast);
  }

  .cash-quick-btn:hover {
    border-color: var(--primary-color);
    color: var(--primary-color);
    background: var(--primary-subtle);
  }

  .cash-change-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 14px 16px;
    border-radius: var(--radius-md);
    background: var(--surface-raised);
    border: 1px solid var(--border-color);
    transition: all var(--transition-fast);
  }

  .cash-change-row.ok-bg {
    background: rgba(5, 150, 105, 0.08);
    border-color: rgba(5, 150, 105, 0.3);
  }

  .cash-change-row.short-bg {
    background: rgba(192, 57, 43, 0.08);
    border-color: rgba(192, 57, 43, 0.3);
  }

  .cash-change-lbl {
    font-size: 0.75rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.1em;
    color: var(--text-muted);
  }

  .cash-change-val {
    font-size: 1.3rem;
    font-weight: 900;
    color: var(--text-color);
  }

  .cash-change-val.ok {
    color: var(--status-ready);
  }

  .cash-change-val.short {
    color: var(--status-cancelled);
  }

  /* GCash panel */
  .gcash-panel {
    display: flex;
    flex-direction: column;
    gap: 14px;
  }

  .gcash-ref-label {
    font-size: 0.7rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.1em;
    color: var(--text-muted);
    margin-bottom: 6px;
  }

  .gcash-ref-input {
    width: 100%;
    height: 52px;
    border: 2px solid var(--border-color);
    border-radius: var(--radius-md);
    font-size: 1.2rem;
    font-weight: 800;
    font-family: inherit;
    letter-spacing: 0.08em;
    color: var(--text-color);
    background: var(--surface-color);
    padding: 0 16px;
    outline: none;
    transition: border-color var(--transition-fast), box-shadow var(--transition-fast);
  }

  .gcash-ref-input:focus {
    border-color: #0052CC;
    box-shadow: 0 0 0 3px rgba(0, 82, 204, 0.12);
  }

  .gcash-hint {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    background: var(--surface-raised);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-sm);
    padding: 12px 14px;
    font-size: 0.77rem;
    color: var(--text-muted);
    line-height: 1.5;
  }

  .gcash-hint i {
    color: #0052CC;
    font-size: 15px;
    flex-shrink: 0;
    margin-top: 1px;
  }

  .walkin-prep-panel {
    margin-bottom: 16px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg);
    background: var(--surface-color);
    box-shadow: var(--shadow-xs);
    overflow: hidden;
  }

  .walkin-prep-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 13px 16px;
    border-bottom: 1px solid var(--border-color);
  }

  .walkin-prep-title {
    display: flex;
    align-items: center;
    gap: 9px;
    font-size: 13px;
    font-weight: 800;
  }

  .walkin-prep-title i {
    color: var(--primary-color);
  }

  .walkin-prep-count {
    display: inline-flex;
    align-items: center;
    padding: 4px 9px;
    border-radius: 999px;
    color: var(--status-preparing);
    background: var(--status-preparing-bg);
    font-size: 11px;
    font-weight: 800;
  }

  .walkin-prep-list {
    display: grid;
    gap: 0;
  }

  .walkin-prep-ticket {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: 14px;
    padding: 13px 16px;
    border-bottom: 1px solid var(--border-color);
  }

  .walkin-prep-ticket:last-child {
    border-bottom: 0;
  }

  .walkin-prep-ticket-main {
    min-width: 0;
  }

  .walkin-prep-ticket-title {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    font-size: 12px;
    font-weight: 800;
  }

  .walkin-prep-elapsed {
    color: var(--text-muted);
    font-size: 11px;
    font-weight: 600;
  }

  .walkin-prep-items {
    display: grid;
    gap: 7px;
    margin-top: 8px;
    color: var(--text-secondary);
    font-size: 12px;
    line-height: 1.4;
  }

  .walkin-prep-item {
    min-width: 0;
  }

  .walkin-prep-item+.walkin-prep-item {
    padding-top: 7px;
    border-top: 1px solid var(--border-color);
  }

  .walkin-prep-item-name {
    color: var(--text-color);
    font-size: 12px;
    font-weight: 800;
    overflow-wrap: anywhere;
  }

  .walkin-prep-item-options {
    margin: 2px 0 0 14px;
    color: var(--text-muted);
    font-size: 11px;
    overflow-wrap: anywhere;
  }

  .walkin-prep-addons {
    display: grid;
    gap: 2px;
    margin: 3px 0 0 14px;
  }

  .walkin-prep-addon {
    color: var(--primary-color);
    font-size: 11px;
    font-weight: 700;
    overflow-wrap: anywhere;
  }

  .walkin-prep-ticket-total {
    margin-top: 3px;
    color: var(--text-muted);
    font-size: 11px;
  }

  .walkin-prep-complete {
    white-space: nowrap;
  }

  .walkin-prep-empty {
    padding: 14px 16px;
    color: var(--text-muted);
    font-size: 12px;
  }

  @media(max-width:640px) {
    .walkin-prep-ticket {
      grid-template-columns: 1fr;
      gap: 10px;
    }

    .walkin-prep-complete {
      width: 100%;
    }
  }
</style>

<?php showFlash('global'); ?>

<form id="order-form" method="POST" style="display:none">
  <?= csrfField() ?>
  <input type="hidden" name="process_order" value="1">
  <input type="hidden" name="cart_items" id="cart-data">
  <input type="hidden" name="denominations" id="denom-data">
  <input type="hidden" name="cash_received" id="cash-data">
  <input type="hidden" name="discount_type" id="discount-type-data">
  <input type="hidden" name="pay_method" id="pay-method-data">
  <input type="hidden" name="gcash_reference" id="gcash-ref-data">
  <input type="hidden" name="loyalty_customer_type" id="loyalty-type-data">
  <input type="hidden" name="loyalty_customer_identifier" id="loyalty-identifier-data">
  <input type="hidden" name="redeem_points" id="redeem-points-data" value="0">
  <input type="hidden" name="loyalty_reward_product_id" id="loyalty-reward-product-data" value="0">
  <input type="hidden" name="redeem_general_points" id="redeem-general-points-data" value="0">
</form>

<div class="pos-wrap">
  <?php if (!$drawerReady): ?>
    <div class="alert alert-warning mb-4">
      <i class="fa-solid fa-cash-register"></i>
      <div>
        <?php if ($openDrawer && $openDrawer['business_date'] < date('Y-m-d')): ?>
          The previous drawer day is still open. Walk-in payments are paused until it is closed and today’s drawer is opened.
        <?php elseif ($openDrawer && cashDrawerHasPendingHandoff($db, (int)$openDrawer['id'])): ?>
          A drawer handoff is waiting for the incoming cashier to recount and respond. Walk-in payments are paused.
        <?php else: ?>
          The shared drawer has not been opened for today, so walk-in payments are paused.
        <?php endif; ?>
        <a href="<?= APP_URL ?>/cashier/cash-drawer.php" style="font-weight:800;text-decoration:underline">Manage the drawer</a>.
      </div>
    </div>
  <?php else: ?>
    <div class="alert alert-info mb-4" style="padding:8px 14px">
      <i class="fa-solid fa-cash-register"></i>
      <div>Shared drawer is open · Expected cash: <strong><?= peso(cashDrawerExpectedAmount($db, (int)$openDrawer['id'], (float)$openDrawer['opening_amount'])) ?></strong> · <a href="<?= APP_URL ?>/cashier/cash-drawer.php" style="font-weight:800;text-decoration:underline">View drawer</a></div>
    </div>
  <?php endif; ?>

  <section class="walkin-prep-panel" aria-labelledby="walkin-prep-title">
    <div class="walkin-prep-head">
      <div class="walkin-prep-title" id="walkin-prep-title"><i class="fa-solid fa-mug-hot" aria-hidden="true"></i> Walk-in preparation</div>
      <div style="display:flex;align-items:center;gap:9px">
        <span class="walkin-prep-count" id="walkin-prep-count" aria-live="polite">Loading…</span>
        <button type="button" class="btn btn-ghost btn-sm" id="walkin-prep-refresh" onclick="refreshWalkinPrepQueue(true)" aria-label="Refresh walk-in preparation queue"><i class="fa-solid fa-rotate-right"></i></button>
      </div>
    </div>
    <div class="walkin-prep-list" id="walkin-prep-list">
      <div class="walkin-prep-empty">Checking active walk-in tickets…</div>
    </div>
  </section>

  <div class="pos-menu">
    <div class="pos-menu-head">
      <div class="pos-search-wrap">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input class="pos-search" id="pos-search" type="search" placeholder="Search products…" autocomplete="off">
      </div>
    </div>

    <div class="filter-bar-wrap" id="c">
      <div class="cat-pills" id="tier-1">
        <button class="cat-pill active" data-type="all" data-id="all">
          All <span class="cat-pill-count"><?= count($allProducts) ?></span>
        </button>
        <?php foreach ($catGroups as $group): ?>
          <button class="cat-pill" data-type="group" data-id="<?= $group['id'] ?>">
            <?php if (!empty($group['icon'])): ?><i class="fa-solid <?= e($group['icon']) ?>"></i><?php endif; ?>
            <?= e($group['name']) ?> <i class="fa-solid fa-chevron-down" style="font-size:10px; opacity:0.6; margin-left:2px"></i>
          </button>
        <?php endforeach; ?>
        <?php foreach ($catStandalone as $cat): ?>
          <button class="cat-pill" data-type="cat" data-id="<?= $cat['id'] ?>">
            <?= e($cat['name']) ?>
          </button>
        <?php endforeach; ?>
      </div>
      <?php if (!empty($catsByParent)): ?>
        <div class="filter-sub cat-pills" id="tier-2">
          <?php foreach ($catsByParent as $parentId => $children): ?>
            <?php foreach ($children as $subCat): ?>
              <button class="cat-pill sub-pill" data-parent="<?= $parentId ?>" data-id="<?= $subCat['id'] ?>" style="display:none;">
                <?= e($subCat['name']) ?>
              </button>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="pos-grid" id="pos-grid">
      <?php foreach ($allProducts as $p): ?>
        <div class="pos-card <?= !$p['is_available'] ? 'unavail' : '' ?>"
          id="pcard-<?= $p['id'] ?>"
          data-id="<?= $p['id'] ?>"
          data-cat="<?= $p['cat_id'] ?>"
          data-parent="<?= $p['cat_parent'] ?>"
          data-name="<?= strtolower(e($p['name'])) ?>"
          data-avail="<?= $p['is_available'] ? '1' : '0' ?>"
          data-product-name="<?= e($p['name']) ?>"
          data-price="<?= number_format((float) $p['price'], 2, '.', '') ?>"
          data-image-path="<?= e($p['image_path'] ?? '') ?>"
          data-has-sizes="<?= (int) $p['has_sizes'] ?>"
          data-has-sugar="<?= (int) $p['has_sugar'] ?>"
          data-has-addons="<?= (int) $p['has_addons'] ?>"
          <?php if ($p['is_available']):
            $hasOptions = $p['has_sizes'] || $p['has_sugar'] || $p['has_addons'];
            $onclick = "openPosModal({$p['id']}, " . htmlspecialchars(json_encode($p['name'])) . ", {$p['price']}, " . htmlspecialchars(json_encode($p['image_path'] ?? '')) . ", " . (int)$p['has_sizes'] . ", " . (int)$p['has_sugar'] . ", " . (int)$p['has_addons'] . ")";
          ?>
          role="button"
          tabindex="0"
          aria-label="<?= $hasOptions || $p['has_inventory'] ? 'Customize ' . e($p['name']) : 'Choose quantity for ' . e($p['name']) ?>, <?= peso($p['price']) ?>"
          onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"
          onclick="<?= $onclick ?>"
          <?php endif; ?>>

          <div class="pos-card-img">
            <?php if (!empty($p['image_path']) && file_exists(UPLOAD_DIR . $p['image_path'])): ?>
              <img src="<?= $imgBase . e($p['image_path']) ?>" alt="<?= e($p['name']) ?>" loading="lazy">
            <?php else: ?>
              <span class="pos-card-img-icon"><i class="fa-solid fa-mug-hot"></i></span>
            <?php endif; ?>

            <?php if ($p['total_sold'] >= $bestSellerThreshold && $p['total_sold'] > 0): ?>
              <div class="pos-best-seller"><i class="fa-solid fa-fire"></i> Best Seller</div>
            <?php endif; ?>

            <?php if (!$p['is_available']): ?>
              <div class="pos-card-unavail-overlay">
                <span class="pos-card-unavail-badge">Unavailable</span>
              </div>
            <?php endif; ?>
            <div class="pos-qty-badge" id="pbadge-<?= $p['id'] ?>">0</div>
          </div>

          <div class="pos-card-body">
            <div class="pos-card-name"><?= e($p['name']) ?></div>
            <div class="pos-card-footer">
              <div class="pos-card-price"><?= peso($p['price']) ?></div>
              <span class="pos-card-add"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?= ($p['has_sizes'] || $p['has_sugar'] || $p['has_addons'] || $p['has_inventory']) ? 'Choose' : 'Add' ?></span>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
      <div id="pos-no-results" class="pos-no-results" style="display:none">
        <i class="fa-solid fa-magnifying-glass" style="font-size:24px;opacity:0.2;display:block;margin-bottom:8px"></i>
        No products found
      </div>
    </div>
  </div>

  <div class="pos-cart" id="pos-cart">
    <button type="button" class="pos-cart-handle" onclick="toggleMobileCart()" aria-label="Open order panel" aria-controls="pos-cart" aria-expanded="false"></button>
    <div class="pos-cart-head">
      <div class="pos-cart-title"><i class="fa-solid fa-receipt"></i> Current Order</div>
      <div style="display:flex;align-items:center;gap:var(--space-2)">
        <span class="pos-item-chip" id="pos-item-chip">Empty</span>
        <button class="pos-cart-clear-btn" onclick="clearCart()" title="Clear order"><i class="fa-solid fa-trash"></i></button>
        <button type="button" class="pos-cart-close-btn" id="pos-cart-close-btn" onclick="toggleMobileCart()" aria-label="Close order panel"><i class="fa-solid fa-xmark"></i></button>
      </div>
    </div>

    <div class="pos-cart-body">
      <div class="pos-cart-items" id="pos-cart-items">
        <div class="pos-cart-empty" id="pos-empty-msg">
          <i class="fa-solid fa-mug-hot"></i>
          <span>Tap products to add</span>
        </div>
      </div>
      <div class="pos-totals" id="pos-totals-block" style="display:none">
        <div class="pos-totals-line">
          <span class="lbl">Subtotal</span>
          <span class="val" id="tot-subtotal">₱0.00</span>
        </div>
        <div class="pos-totals-line">
          <span class="lbl">VAT (12%, incl.)</span>
          <span class="val" id="tot-vat">₱0.00</span>
        </div>
        <div class="pos-totals-line" id="tot-vat-exemption-row" style="display:none">
          <span class="lbl">VAT exemption</span>
          <span class="val discount" id="tot-vat-exemption">−₱0.00</span>
        </div>
        <div class="pos-totals-line" id="tot-discount-row" style="display:none">
          <span class="lbl" id="tot-discount-lbl">Discount (20%)</span>
          <span class="val discount" id="tot-discount">−₱0.00</span>
        </div>
        <div class="pos-totals-line loyalty-saving" id="tot-loyalty-row" style="display:none">
          <span class="lbl" id="tot-loyalty-lbl">Loyalty discount</span>
          <span class="val discount" id="tot-loyalty">−₱0.00</span>
        </div>
        <div class="pos-totals-line total-final">
          <span class="lbl">Total</span>
          <span class="val" id="pos-total">₱0.00</span>
        </div>
      </div>
      <div class="discount-row">
        <span class="discount-label">Discount</span>
        <div class="discount-pills">
          <button class="discount-pill active" data-dtype="none" onclick="setDiscount('none')">None</button>
          <button class="discount-pill pwd" data-dtype="pwd" onclick="setDiscount('pwd')">PWD</button>
          <button class="discount-pill senior" data-dtype="senior" onclick="setDiscount('senior')">Senior</button>
        </div>
      </div>
      <section class="loyalty-pos-box" aria-labelledby="loyalty-pos-heading">
        <div class="loyalty-pos-head">
          <span class="loyalty-pos-icon"><i class="fa-solid fa-award" aria-hidden="true"></i></span>
          <div>
            <h3 class="loyalty-pos-title" id="loyalty-pos-heading">Loyalty</h3>
            <p class="loyalty-pos-subtitle">Scan the customer’s QR or find their account to link this sale and use points.</p>
          </div>
        </div>
        <div class="loyalty-identity-row">
          <div>
            <label class="loyalty-search-label" for="loyalty-customer-type">Account</label>
            <select id="loyalty-customer-type" class="form-control">
              <option value="student">Student</option>
              <option value="faculty">Faculty</option>
            </select>
          </div>
          <div>
            <label class="loyalty-search-label" for="loyalty-customer-identifier">School ID</label>
            <input id="loyalty-customer-identifier" class="form-control" placeholder="Enter ID number" maxlength="30" autocomplete="off">
          </div>
        </div>
        <div class="loyalty-search-actions">
          <button type="button" class="btn btn-secondary" id="loyalty-lookup-button" onclick="lookupLoyaltyCustomer()"><i class="fa-solid fa-magnifying-glass"></i> Find account</button>
          <button type="button" class="btn btn-ghost" onclick="openLoyaltyQrScanner()"><i class="fa-solid fa-qrcode"></i> Scan QR</button>
        </div>
        <div id="loyalty-customer-result" class="loyalty-customer-result" data-state="idle" role="status" aria-live="polite">
          <span class="loyalty-result-icon"><i class="fa-solid fa-user" aria-hidden="true"></i></span>
          <span class="loyalty-result-copy"><strong class="loyalty-result-title" id="loyalty-result-title">No account linked</strong><small class="loyalty-result-detail" id="loyalty-result-detail">Loyalty is optional for walk-in orders.</small></span>
          <span class="loyalty-balance-badge" id="loyalty-balance-badge" hidden></span>
        </div>
        <div class="loyalty-redemption-heading">Use points</div>
        <div class="loyalty-redemption-option">
          <label class="loyalty-option-label" for="pos-redeem-general">
            <input type="checkbox" id="pos-redeem-general" disabled>
            <span>Discount this bill</span>
          </label>
          <small class="loyalty-option-help" id="pos-general-redemption-hint">Find an account to check available points.</small>
        </div>
        <div class="loyalty-redemption-option">
          <label class="loyalty-option-label" for="pos-loyalty-reward-product"><i class="fa-solid fa-mug-hot" aria-hidden="true"></i><span>Apply a drink reward</span></label>
          <input type="checkbox" id="pos-redeem-points" disabled hidden>
          <select id="pos-loyalty-reward-product" class="form-control loyalty-reward-select" disabled aria-label="Choose an eligible drink reward">
            <option value="">Find an account and add an eligible drink</option>
          </select>
          <small class="loyalty-option-help" style="margin-top:6px">Choose a reward already in this order. Selecting it applies the points automatically.</small>
        </div>
        <div class="loyalty-points-preview" id="loyalty-points-preview" role="status" aria-live="polite">
          <i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Choose a points option to preview the savings before payment.</span>
        </div>
      </section>
    </div>

    <div class="pos-cart-footer">
      <button class="pos-process-btn" id="pos-process-btn" disabled <?= !$drawerReady ? 'title="Resolve the drawer status before processing orders"' : '' ?> onclick="openCashModal()">
        <i class="fa-solid fa-money-bill-wave"></i> Enter Payment &amp; Process
      </button>
    </div>
  </div>
</div>

<button type="button" class="pos-cart-fab hidden" id="pos-cart-fab" onclick="toggleMobileCart()" aria-label="Open order panel" aria-controls="pos-cart" aria-expanded="false">
  <i class="fa-solid fa-receipt"></i>
  <span id="fab-label">Order</span>
  <span id="fab-chip" class="pos-cart-fab-count">0 items</span>
  <span id="fab-total" class="pos-cart-fab-total">₱0.00</span>
</button>

<button type="button" class="pos-cart-backdrop" id="pos-cart-backdrop" aria-label="Close order panel" tabindex="-1" onclick="toggleMobileCart()"></button>

<!-- Payment Modal -->
<div class="cash-modal-overlay" id="cash-modal-overlay">
  <div class="cash-modal">
    <div class="cash-modal-header">
      <div class="cash-modal-title"><i class="fa-solid fa-coins"></i> Payment</div>
      <button class="cash-modal-close" onclick="closeCashModal()"><i class="fa-solid fa-xmark"></i></button>
    </div>

    <div class="cash-modal-due">
      <div class="cash-modal-due-inner">
        <span class="cash-modal-due-lbl">Amount Due</span>
        <span class="cash-modal-due-val" id="cash-modal-due-val">₱0.00</span>
      </div>
    </div>

    <!-- Payment method tabs -->
    <div class="pay-tabs">
      <button class="pay-tab active-cash" id="pay-tab-cash" onclick="switchPayTab('cash')">
        <i class="fa-solid fa-money-bill-wave"></i> Cash
      </button>
      <button class="pay-tab" id="pay-tab-gcash" onclick="switchPayTab('GCash')">
        <i class="fa-solid fa-mobile-screen-button"></i> GCash
      </button>
    </div>

    <!-- Cash panel -->
    <div class="cash-modal-body" id="pay-panel-cash">
      <div class="cash-input-wrap">
        <input
          type="number"
          id="cash-input"
          class="cash-input-field"
          placeholder="0.00"
          min="0"
          step="0.01"
          autocomplete="off"
          oninput="calcChange()"
          onclick="this.select()">
        <div class="cash-quick-btns" id="cash-quick-btns"></div>
        <div class="cash-change-row" id="cash-change-row">
          <span class="cash-change-lbl">Change</span>
          <span class="cash-change-val" id="pos-change-amount">—</span>
        </div>
      </div>
    </div>

    <!-- GCash panel -->
    <div class="cash-modal-body" id="pay-panel-gcash" style="display:none">
      <div class="gcash-panel">
        <div>
          <div class="gcash-ref-label">GCash Reference Number</div>
          <input
            type="text"
            id="gcash-ref-input"
            class="gcash-ref-input"
            inputmode="numeric"
            pattern="[0-9]{<?= (int) GCASH_REF_DIGITS ?>}"
            placeholder="<?= (int) GCASH_REF_DIGITS ?>-digit reference no."
            maxlength="<?= (int) GCASH_REF_DIGITS ?>"
            autocomplete="off"
            oninput="onGcashRefInput()"
            onclick="this.select()">
        </div>
        <div class="gcash-hint">
          <i class="fa-solid fa-circle-info"></i>
          <span>Ask the customer to show their GCash transaction screenshot and type the reference number shown.</span>
        </div>
      </div>
    </div>

    <div class="cash-modal-footer">
      <button type="button" class="cash-modal-confirm-btn" id="cash-confirm-btn" disabled onclick="submitOrder()">
        <i class="fa-solid fa-check-circle"></i> <span id="confirm-btn-label">Process Order</span>
      </button>
    </div>
  </div>
</div>

<div class="modal-overlay hidden" id="loyalty-qr-modal" style="z-index:410" role="dialog" aria-modal="true" aria-labelledby="loyaltyQrTitle">
  <div class="modal" style="max-width:480px">
    <div class="modal-header">
      <div class="modal-title" id="loyaltyQrTitle"><i class="fa-solid fa-qrcode"></i> Scan loyalty QR</div>
      <button type="button" class="modal-close" onclick="closeLoyaltyQrScanner()" aria-label="Close scanner"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="modal-body">
      <p class="text-muted" style="font-size:13px">Ask the customer to open their loyalty QR from Account, then hold it in front of the camera.</p>
      <div style="position:relative;overflow:hidden;border-radius:12px;background:#111;min-height:220px;display:flex;align-items:center;justify-content:center">
        <div id="loyaltyQrPlaceholder" style="color:#ddd;text-align:center;padding:24px"><i class="fa-solid fa-camera" style="font-size:2rem;display:block;margin-bottom:9px"></i>Camera is off</div>
        <video id="loyaltyQrVideo" autoplay playsinline muted style="display:none;width:100%;max-height:55vh;object-fit:cover"></video>
        <canvas id="loyaltyQrCanvas" hidden></canvas>
      </div>
      <div id="loyaltyQrStatus" class="alert alert-info" role="status" style="margin-top:12px">Starting camera…</div>
      <div style="display:flex;gap:8px;margin-top:12px">
        <button type="button" class="btn btn-primary flex-1" id="loyaltyQrStart" onclick="startLoyaltyQrCamera()"><i class="fa-solid fa-camera"></i> Start Camera</button>
        <button type="button" class="btn btn-ghost flex-1" id="loyaltyQrStop" onclick="stopLoyaltyQrCamera()" hidden><i class="fa-solid fa-stop"></i> Stop Camera</button>
      </div>
    </div>
  </div>
</div>

<script src="<?= APP_URL ?>/../assets/js/jsQR.min.js"></script>
<script>
  const POS_APP_URL = '<?= APP_URL ?>';
  const posProductImages = <?php
                            $images = [];
                            foreach ($allProducts as $p) {
                              if (!empty($p['image_path']) && file_exists(UPLOAD_DIR . $p['image_path'])) {
                                $images[$p['id']] = $imgBase . e($p['image_path']);
                              }
                            }
                            echo json_encode($images, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                            ?>;
  const cashDrawerOpen = <?= $drawerReady ? 'true' : 'false' ?>;
  const POS_LOYALTY_PRODUCT_REWARDS = <?= json_encode($loyaltyProductRewards, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const POS_LOYALTY_REDEMPTION_RULES = <?= json_encode(['points_step' => (int) loyaltyRules($db)['redemption_points_step'], 'discount_amount' => (float) loyaltyRules($db)['redemption_discount_amount']]) ?>;
</script>

<script>
  function e(str) {
    if (!str) return '';
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
  }

  let walkinPrepQueueLoading = false;

  function formatWalkinPrepElapsed(seconds) {
    const totalMinutes = Math.floor(Math.max(0, Number(seconds) || 0) / 60);
    if (totalMinutes < 1) return 'Just started';
    if (totalMinutes < 60) return `${totalMinutes} min in prep`;
    const hours = Math.floor(totalMinutes / 60);
    const minutes = totalMinutes % 60;
    return minutes ? `${hours} hr ${minutes} min in prep` : `${hours} hr in prep`;
  }

  function renderWalkinPrepQueue(orders) {
    const list = document.getElementById('walkin-prep-list');
    const count = document.getElementById('walkin-prep-count');
    if (!list || !count) return;
    count.textContent = `${orders.length} in prep`;
    list.replaceChildren();
    if (!orders.length) {
      const empty = document.createElement('div');
      empty.className = 'walkin-prep-empty';
      empty.textContent = 'No walk-in orders are being prepared.';
      list.appendChild(empty);
      return;
    }
    orders.forEach(order => {
      const ticket = document.createElement('article');
      ticket.className = 'walkin-prep-ticket';
      const main = document.createElement('div');
      main.className = 'walkin-prep-ticket-main';
      const title = document.createElement('div');
      title.className = 'walkin-prep-ticket-title';
      const number = document.createElement('span');
      number.textContent = order.order_number;
      const elapsed = document.createElement('span');
      elapsed.className = 'walkin-prep-elapsed';
      elapsed.textContent = formatWalkinPrepElapsed(order.elapsed_seconds);
      title.append(number, elapsed);
      const items = document.createElement('div');
      items.className = 'walkin-prep-items';
      (Array.isArray(order.items) ? order.items : []).forEach(item => {
        const line = document.createElement('div');
        line.className = 'walkin-prep-item';
        const name = document.createElement('div');
        name.className = 'walkin-prep-item-name';
        name.textContent = `${Number(item.quantity || 0)}× ${item.name || 'Item'}`;
        line.appendChild(name);
        if (item.customization) {
          const options = document.createElement('div');
          options.className = 'walkin-prep-item-options';
          options.textContent = item.customization;
          line.appendChild(options);
        }
        if (Array.isArray(item.addons) && item.addons.length) {
          const addons = document.createElement('div');
          addons.className = 'walkin-prep-addons';
          item.addons.forEach(addon => {
            const detail = document.createElement('div');
            detail.className = 'walkin-prep-addon';
            const amount = Number(addon.measurement_amount || 0) * Number(addon.quantity_per_product || 1);
            const formattedAmount = amount.toLocaleString(undefined, {
              maximumFractionDigits: 3
            });
            detail.textContent = `+ ${addon.name} · ${formattedAmount} ${addon.unit} per drink`;
            addons.appendChild(detail);
          });
          line.appendChild(addons);
        }
        items.appendChild(line);
      });
      if (!items.childElementCount) items.textContent = 'Items unavailable';
      const total = document.createElement('div');
      total.className = 'walkin-prep-ticket-total';
      total.textContent = `Paid · ₱${Number(order.total_amount || 0).toFixed(2)}`;
      main.append(title, items, total);
      const complete = document.createElement('button');
      complete.type = 'button';
      complete.className = 'btn btn-success btn-sm walkin-prep-complete';
      complete.innerHTML = '<i class="fa-solid fa-check"></i> Complete &amp; serve';
      complete.addEventListener('click', () => completeWalkinPrepTicket(Number(order.id), complete));
      ticket.append(main, complete);
      list.appendChild(ticket);
    });
  }

  async function refreshWalkinPrepQueue() {
    if (walkinPrepQueueLoading) return;
    const refresh = document.getElementById('walkin-prep-refresh');
    walkinPrepQueueLoading = true;
    if (refresh) refresh.disabled = true;
    try {
      const response = await fetch(`${POS_APP_URL}/api/walkin-prep-queue.php`, {
        headers: {
          'Accept': 'application/json'
        }
      });
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error(data.message || 'Could not load active walk-in tickets.');
      renderWalkinPrepQueue(data.orders || []);
    } catch (error) {
      const count = document.getElementById('walkin-prep-count');
      const list = document.getElementById('walkin-prep-list');
      if (count) count.textContent = 'Unavailable';
      if (list) list.textContent = error.message || 'Could not load the preparation queue.';
    } finally {
      walkinPrepQueueLoading = false;
      if (refresh) refresh.disabled = false;
    }
  }

  async function completeWalkinPrepTicket(orderId, button) {
    if (!orderId || button.disabled) return;
    const oldLabel = button.innerHTML;
    button.disabled = true;
    button.textContent = 'Completing…';
    try {
      const response = await fetch(`${POS_APP_URL}/api/walkin-prep-queue.php`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || ''
        },
        body: JSON.stringify({
          order_id: orderId
        })
      });
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error(data.message || 'Could not complete this ticket.');
      await refreshWalkinPrepQueue();
    } catch (error) {
      button.disabled = false;
      button.innerHTML = oldLabel;
      alertModal(error.message || 'Could not complete this ticket.', {
        title: 'Preparation ticket',
        icon: 'fa-circle-exclamation',
        iconColor: 'warning'
      });
    }
  }

  refreshWalkinPrepQueue();
  window.setInterval(() => {
    if (document.visibilityState === 'visible') refreshWalkinPrepQueue();
  }, 15000);
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') refreshWalkinPrepQueue();
  });

  let cart = {};
  let _discountType = 'none';
  let _payMethod = 'cash'; // 'cash' or 'GCash'
  let _loyaltyCustomer = null;
  let loyaltyQrStream = null;
  let loyaltyQrFrame = null;
  let loyaltyQrBusy = false;
  const loyaltyQrVideo = document.getElementById('loyaltyQrVideo');
  const loyaltyQrCanvas = document.getElementById('loyaltyQrCanvas');
  const loyaltyQrContext = loyaltyQrCanvas.getContext('2d', {
    willReadFrequently: true
  });

  function getSubtotal() {
    return Object.values(cart).reduce((s, i) => s + i.price * i.qty, 0);
  }

  function posProductStockCap(productId) {
    const caps = Object.values(cart)
      .filter(item => Number(item.productId) === Number(productId) && item.stockMax !== null && item.stockMax !== undefined && Number.isFinite(Number(item.stockMax)))
      .map(item => Number(item.stockMax));
    return caps.length ? Math.min(...caps) : null;
  }

  function posProductQuantity(productId) {
    return Object.values(cart).filter(item => Number(item.productId) === Number(productId)).reduce((sum, item) => sum + Number(item.qty || 0), 0);
  }

  function posLineMax(item) {
    const cap = posProductStockCap(item.productId);
    return cap === null ? 999 : Math.max(1, cap - posProductQuantity(item.productId) + Number(item.qty || 0));
  }

  function posCanIncrement(item) {
    const cap = posProductStockCap(item.productId);
    return cap === null || posProductQuantity(item.productId) < cap;
  }

  function getFinancials(subtotal) {
    const includedVat = Math.round(subtotal * 12 / 112 * 100) / 100;
    const vatExemption = _discountType !== 'none' ? includedVat : 0;
    const vat = _discountType !== 'none' ? 0 : includedVat;
    const vatExcl = Math.round((subtotal - includedVat) * 100) / 100;
    const discount = _discountType !== 'none' ? Math.round(vatExcl * 0.20 * 100) / 100 : 0;
    const afterPrivilege = Math.round((subtotal - vatExemption - discount) * 100) / 100;
    const redeemBox = document.getElementById('pos-redeem-points');
    const generalBox = document.getElementById('pos-redeem-general');
    const rewardProductId = Number(document.getElementById('pos-loyalty-reward-product')?.value || 0);
    const reward = POS_LOYALTY_PRODUCT_REWARDS.find(item => Number(item.product_id) === rewardProductId);
    const rewardInCart = Object.values(cart).some(item => Number(item.productId) === rewardProductId && Number(item.price) >= Number(reward?.discount_amount || 0));
    const pointsStep = Number(POS_LOYALTY_REDEMPTION_RULES.points_step);
    const discountStep = Number(POS_LOYALTY_REDEMPTION_RULES.discount_amount);
    const generalBlocks = Math.min(Math.floor(Number(_loyaltyCustomer?.balance || 0) / pointsStep), Math.floor((afterPrivilege + 0.001) / discountStep));
    const generalEligible = generalBlocks > 0;
    const eligible = !generalBox?.checked && !!reward && rewardInCart && (_loyaltyCustomer?.balance || 0) >= Number(reward.points_required) && afterPrivilege >= Number(reward.discount_amount);
    const generalPoints = generalBox?.checked && generalEligible ? generalBlocks * pointsStep : 0;
    const generalDiscount = generalPoints ? generalBlocks * discountStep : 0;
    const loyaltyPoints = generalPoints || (redeemBox?.checked && eligible ? Number(reward.points_required) : 0);
    const loyaltyDiscount = generalDiscount || (loyaltyPoints ? Number(reward.discount_amount) : 0);
    const total = Math.round((afterPrivilege - loyaltyDiscount) * 100) / 100;
    return {
      subtotal,
      vat,
      vatExemption,
      discount,
      loyaltyPoints,
      loyaltyDiscount,
      loyaltyRewardName: generalPoints ? 'General points discount' : (loyaltyPoints ? reward.name : ''),
      loyaltyRewardProductId: loyaltyPoints && !generalPoints ? rewardProductId : 0,
      loyaltyGeneralPoints: generalPoints,
      total
    };
  }

  function setLoyaltyStatus(title, detail, state = 'idle', balance = null) {
    const result = document.getElementById('loyalty-customer-result');
    result.dataset.state = state;
    document.getElementById('loyalty-result-title').textContent = title;
    document.getElementById('loyalty-result-detail').textContent = detail;
    const badge = document.getElementById('loyalty-balance-badge');
    badge.hidden = balance === null;
    badge.textContent = balance === null ? '' : `${Number(balance).toLocaleString()} pts`;
  }

  async function lookupLoyaltyCustomer() {
    const button = document.getElementById('loyalty-lookup-button');
    const type = document.getElementById('loyalty-customer-type').value;
    const identifier = document.getElementById('loyalty-customer-identifier').value.trim();
    const redeem = document.getElementById('pos-redeem-points');
    const redeemGeneral = document.getElementById('pos-redeem-general');
    if (!identifier) {
      setLoyaltyStatus('School ID needed', 'Enter the customer ID or scan their loyalty QR.', 'error');
      return;
    }
    button.disabled = true;
    button.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Finding…';
    setLoyaltyStatus('Finding account…', 'Checking account and points balance.', 'loading');
    _loyaltyCustomer = null;
    redeem.checked = false;
    redeem.disabled = true;
    redeemGeneral.checked = false;
    redeemGeneral.disabled = true;
    renderCart();
    try {
      const response = await fetch(`${POS_APP_URL}/api/loyalty-customer-lookup.php`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || ''
        },
        body: JSON.stringify({
          customer_type: type,
          identifier
        })
      });
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error(data.message || 'Account lookup failed.');
      applyLoyaltyCustomer(data.account);
    } catch (error) {
      setLoyaltyStatus('Account not found', error.message || 'Check the account type and ID, then try again.', 'error');
    } finally {
      button.disabled = false;
      button.innerHTML = '<i class="fa-solid fa-magnifying-glass"></i> Find account';
      renderCart();
    }
  }

  function applyLoyaltyCustomer(account) {
    _loyaltyCustomer = account;
    document.getElementById('loyalty-customer-type').value = account.type;
    document.getElementById('loyalty-customer-identifier').value = account.identifier;
    setLoyaltyStatus(account.name, `${account.type === 'faculty' ? 'Faculty' : 'Student'} account · ${account.identifier}`, 'success', account.balance);
    const redeem = document.getElementById('pos-redeem-points');
    const redeemGeneral = document.getElementById('pos-redeem-general');
    redeem.checked = false;
    redeemGeneral.checked = false;
    redeem.disabled = account.balance < Math.min(...POS_LOYALTY_PRODUCT_REWARDS.map(item => Number(item.points_required)), Infinity);
    redeem.title = redeem.disabled ? 'This account does not have enough points for an active drink reward.' : '';
    redeemGeneral.disabled = account.balance < Number(POS_LOYALTY_REDEMPTION_RULES.points_step);
    document.getElementById('pos-general-redemption-hint').textContent = `${POS_LOYALTY_REDEMPTION_RULES.discount_amount} off per ${POS_LOYALTY_REDEMPTION_RULES.points_step} points; use up to your balance and order total.`;
    renderCart();
  }

  function setLoyaltyQrStatus(message, type = 'info') {
    const status = document.getElementById('loyaltyQrStatus');
    status.className = `alert alert-${type}`;
    status.textContent = message;
  }

  function openLoyaltyQrScanner() {
    document.getElementById('loyalty-qr-modal').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    setLoyaltyQrStatus('Starting camera…');
    startLoyaltyQrCamera();
  }

  function closeLoyaltyQrScanner() {
    stopLoyaltyQrCamera();
    loyaltyQrBusy = false;
    document.getElementById('loyalty-qr-modal').classList.add('hidden');
    document.body.style.overflow = '';
  }

  document.getElementById('loyalty-qr-modal').addEventListener('click', event => {
    if (event.target.id === 'loyalty-qr-modal') closeLoyaltyQrScanner();
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !document.getElementById('loyalty-qr-modal').classList.contains('hidden')) closeLoyaltyQrScanner();
  });

  async function startLoyaltyQrCamera() {
    if (loyaltyQrStream) return;
    if (!navigator.mediaDevices?.getUserMedia || typeof jsQR !== 'function') {
      setLoyaltyQrStatus('Camera scanning is not available in this browser. Enter the customer ID manually instead.', 'danger');
      return;
    }
    setLoyaltyQrStatus('Requesting camera access…');
    try {
      loyaltyQrStream = await navigator.mediaDevices.getUserMedia({
        video: {
          facingMode: {
            ideal: 'environment'
          },
          width: {
            ideal: 1280
          }
        }
      });
      loyaltyQrVideo.srcObject = loyaltyQrStream;
      await new Promise((resolve, reject) => {
        if (loyaltyQrVideo.readyState >= 1) return resolve();
        loyaltyQrVideo.onloadedmetadata = resolve;
        loyaltyQrVideo.onerror = reject;
        setTimeout(() => reject(new Error('Camera did not start in time.')), 10000);
      });
      await loyaltyQrVideo.play();
      document.getElementById('loyaltyQrPlaceholder').hidden = true;
      loyaltyQrVideo.style.display = 'block';
      document.getElementById('loyaltyQrStart').hidden = true;
      document.getElementById('loyaltyQrStop').hidden = false;
      setLoyaltyQrStatus('Scanning… hold the customer’s loyalty QR in front of the camera.');
      loyaltyQrFrame = requestAnimationFrame(scanLoyaltyQrFrame);
    } catch (error) {
      stopLoyaltyQrCamera();
      const message = error.name === 'NotAllowedError' ? 'Camera permission was denied. Allow camera access and try again.' : error.name === 'NotFoundError' ? 'No camera was found on this device.' : (error.message || 'Could not start the camera.');
      setLoyaltyQrStatus(message, 'danger');
    }
  }

  function stopLoyaltyQrCamera() {
    if (loyaltyQrFrame) cancelAnimationFrame(loyaltyQrFrame);
    loyaltyQrFrame = null;
    if (loyaltyQrStream) loyaltyQrStream.getTracks().forEach(track => track.stop());
    loyaltyQrStream = null;
    if (loyaltyQrVideo) {
      loyaltyQrVideo.pause();
      loyaltyQrVideo.srcObject = null;
      loyaltyQrVideo.style.display = 'none';
    }
    document.getElementById('loyaltyQrPlaceholder').hidden = false;
    document.getElementById('loyaltyQrStop').hidden = true;
    document.getElementById('loyaltyQrStart').hidden = false;
  }

  function scanLoyaltyQrFrame() {
    if (!loyaltyQrStream) return;
    if (!loyaltyQrBusy && loyaltyQrVideo.readyState >= 2 && loyaltyQrVideo.videoWidth > 0) {
      loyaltyQrCanvas.width = loyaltyQrVideo.videoWidth;
      loyaltyQrCanvas.height = loyaltyQrVideo.videoHeight;
      loyaltyQrContext.drawImage(loyaltyQrVideo, 0, 0, loyaltyQrCanvas.width, loyaltyQrCanvas.height);
      const pixels = loyaltyQrContext.getImageData(0, 0, loyaltyQrCanvas.width, loyaltyQrCanvas.height);
      const code = jsQR(pixels.data, pixels.width, pixels.height, {
        inversionAttempts: 'attemptBoth'
      });
      if (code?.data) {
        loyaltyQrBusy = true;
        stopLoyaltyQrCamera();
        lookupLoyaltyCustomerByQr(code.data);
        return;
      }
    }
    loyaltyQrFrame = requestAnimationFrame(scanLoyaltyQrFrame);
  }

  async function lookupLoyaltyCustomerByQr(qrData) {
    setLoyaltyQrStatus('QR detected. Looking up the loyalty account…');
    try {
      const response = await fetch(`${POS_APP_URL}/api/loyalty-customer-lookup.php`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || ''
        },
        body: JSON.stringify({
          qr_data: qrData
        })
      });
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error(data.message || 'Loyalty QR lookup failed.');
      applyLoyaltyCustomer(data.account);
      closeLoyaltyQrScanner();
    } catch (error) {
      loyaltyQrBusy = false;
      setLoyaltyQrStatus(error.message || 'Could not read this loyalty QR. Try again or enter the ID manually.', 'danger');
    }
  }

  window.addEventListener('beforeunload', stopLoyaltyQrCamera);

  document.getElementById('loyalty-customer-identifier').addEventListener('keydown', event => {
    if (event.key === 'Enter') {
      event.preventDefault();
      lookupLoyaltyCustomer();
    }
  });

  document.getElementById('loyalty-customer-identifier').addEventListener('input', () => {
    _loyaltyCustomer = null;
    const redeem = document.getElementById('pos-redeem-points');
    const redeemGeneral = document.getElementById('pos-redeem-general');
    redeem.checked = false;
    redeem.disabled = true;
    redeemGeneral.checked = false;
    redeemGeneral.disabled = true;
    setLoyaltyStatus('Account needs confirmation', 'Find the account again after changing its ID.', 'idle');
    renderCart();
  });
  document.getElementById('loyalty-customer-type').addEventListener('change', () => {
    _loyaltyCustomer = null;
    const redeem = document.getElementById('pos-redeem-points');
    const redeemGeneral = document.getElementById('pos-redeem-general');
    redeem.checked = false;
    redeem.disabled = true;
    redeemGeneral.checked = false;
    redeemGeneral.disabled = true;
    setLoyaltyStatus('Account needs confirmation', 'Find the account again after changing account type.', 'idle');
    renderCart();
  });
  document.getElementById('pos-loyalty-reward-product').addEventListener('change', () => {
    const rewardId = Number(document.getElementById('pos-loyalty-reward-product').value || 0);
    document.getElementById('pos-redeem-points').checked = rewardId > 0;
    if (rewardId > 0) document.getElementById('pos-redeem-general').checked = false;
    renderCart();
    if (_payMethod === 'cash') calcChange();
    else onGcashRefInput();
  });
  document.getElementById('pos-redeem-general').addEventListener('change', () => {
    if (document.getElementById('pos-redeem-general').checked) {
      document.getElementById('pos-redeem-points').checked = false;
      document.getElementById('pos-loyalty-reward-product').value = '';
    }
    renderCart();
    if (_payMethod === 'cash') calcChange();
    else onGcashRefInput();
  });

  function setDiscount(type) {
    _discountType = type;
    document.querySelectorAll('.discount-pill').forEach(p => p.classList.toggle('active', p.dataset.dtype === type));
    renderCart();
    if (_payMethod === 'cash') calcChange();
    else onGcashRefInput();
  }

  // ── Payment tab switching ──────────────────────────────────────────────────
  function switchPayTab(method) {
    _payMethod = method;

    const tabCash = document.getElementById('pay-tab-cash');
    const tabGcash = document.getElementById('pay-tab-gcash');
    const panelCash = document.getElementById('pay-panel-cash');
    const panelGcash = document.getElementById('pay-panel-gcash');
    const confirmBtn = document.getElementById('cash-confirm-btn');
    const confirmLbl = document.getElementById('confirm-btn-label');

    if (method === 'cash') {
      tabCash.className = 'pay-tab active-cash';
      tabGcash.className = 'pay-tab';
      panelCash.style.display = '';
      panelGcash.style.display = 'none';
      confirmBtn.classList.remove('gcash-btn');
      calcChange();
      setTimeout(() => document.getElementById('cash-input').focus(), 80);
    } else {
      tabCash.className = 'pay-tab';
      tabGcash.className = 'pay-tab active-gcash';
      panelCash.style.display = 'none';
      panelGcash.style.display = '';
      confirmBtn.classList.add('gcash-btn');
      onGcashRefInput();
      setTimeout(() => document.getElementById('gcash-ref-input').focus(), 80);
    }
  }

  // ── GCash reference validation ─────────────────────────────────────────────
  function onGcashRefInput() {
    const refInput = document.getElementById('gcash-ref-input');
    const digits = refInput.value.replace(/\D/g, '').slice(0, <?= (int) GCASH_REF_DIGITS ?>);
    if (refInput.value !== digits) refInput.value = digits;
    const ref = refInput.value;
    const confirmBtn = document.getElementById('cash-confirm-btn');
    const confirmLbl = document.getElementById('confirm-btn-label');
    const valid = /^\d{<?= (int) GCASH_REF_DIGITS ?>}$/.test(ref);
    confirmBtn.disabled = !valid;
    confirmLbl.textContent = valid ?
      'Confirm GCash Payment' :
      'Enter Reference Number';
  }

  // ── Render cart ────────────────────────────────────────────────────────────
  function renderCart() {
    const keys = Object.keys(cart);
    const el = document.getElementById('pos-cart-items');

    const qtyById = {};
    Object.values(cart).forEach(item => {
      qtyById[item.productId] = (qtyById[item.productId] || 0) + item.qty;
    });
    document.querySelectorAll('.pos-card').forEach(card => {
      const qty = qtyById[card.dataset.id] || 0;
      const badge = document.getElementById('pbadge-' + card.dataset.id);
      if (badge) badge.textContent = qty;
      card.classList.toggle('in-cart', qty > 0);
    });

    const chip = document.getElementById('pos-item-chip');
    chip.textContent = keys.length > 0 ? keys.length + (keys.length === 1 ? ' item' : ' items') : 'Empty';

    if (keys.length === 0) {
      el.innerHTML = '<div class="pos-cart-empty"><i class="fa-solid fa-mug-hot"></i><span>Tap products to add</span></div>';
      const rewardSelect = document.getElementById('pos-loyalty-reward-product');
      rewardSelect.replaceChildren(new Option('Add an eligible drink to the order', ''));
      rewardSelect.disabled = true;
      document.getElementById('pos-redeem-points').checked = false;
      document.getElementById('pos-redeem-points').disabled = true;
      document.getElementById('pos-redeem-general').checked = false;
      document.getElementById('pos-redeem-general').disabled = true;
      document.getElementById('loyalty-points-preview').innerHTML = '<i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Add items to the order to check reward eligibility.</span>';
      document.getElementById('pos-totals-block').style.display = 'none';
      document.getElementById('pos-total').textContent = '₱0.00';
      document.getElementById('pos-process-btn').disabled = true;
      updateCartFab();
      return;
    }

    let html = '';
    keys.forEach(key => {
      const item = cart[key];
      const sub = item.price * item.qty;
      const posImg = posProductImages[item.productId];
      const thumbHtml = posImg ?
        '<img src="' + posImg + '" alt="" style="width:100%;height:100%;object-fit:cover;display:block;">' :
        '<span class="pos-item-thumb-icon"><i class="fa-solid fa-mug-hot"></i></span>';
      const noteHtml = item.note ? '<div class="pos-item-note">' + e(item.note) + '</div>' : '';
      const addonsHtml = (item.addonDetails || []).length ?
        '<div class="pos-item-addons" aria-label="Selected add-ons">' + item.addonDetails.map(addon => {
          const amount = Number(addon.measurementAmount || 0).toLocaleString(undefined, {
            maximumFractionDigits: 3
          });
          return '<div class="pos-item-addon"><i class="fa-solid fa-plus" aria-hidden="true"></i><span>' + e(addon.name) + ' · ' + e(amount) + ' ' + e(addon.unit) + ' per drink</span></div>';
        }).join('') + '</div>' : '';

      html +=
        '<div class="pos-item" id="posrow-' + key + '">' +
        '<div class="pos-item-thumb">' + thumbHtml + '</div>' +
        '<div class="pos-item-main">' +
        '<div class="pos-item-name">' + e(item.name) + '</div>' + noteHtml +
        addonsHtml +
        '<div class="pos-item-unit-price">₱' + item.price.toFixed(2) + ' each</div>' +
        '<div class="pos-item-stepper">' +
        '<button type="button" class="pos-qty-btn minus" aria-label="Decrease quantity" ' + (item.qty <= 1 ? 'disabled' : '') + ' onclick="updateQty(\'' + key + '\',-1)">−</button>' +
        '<input class="pos-qty-input" type="number" min="1" step="1" max="' + posLineMax(item) + '" value="' + item.qty + '" ' +
        'aria-label="Quantity for ' + e(item.name) + '" onchange="setQty(\'' + key + '\',this.value)" onkeydown="if(event.key===\'Enter\')this.blur()" onclick="this.select()">' +
        '<button type="button" class="pos-qty-btn plus" aria-label="Increase quantity" ' + (posCanIncrement(item) ? '' : 'disabled') + ' onclick="updateQty(\'' + key + '\',1)">+</button>' +
        '</div>' +
        '</div>' +
        '<div class="pos-item-right">' +
        '<div class="pos-item-sub">₱' + sub.toFixed(2) + '</div>' +
        '<div class="pos-item-actions">' +
        '<button type="button" class="pos-item-edit" onclick="editPosItem(\'' + key + '\')" aria-label="Edit ' + e(item.name) + '" title="Edit"><i class="fa-solid fa-pen"></i></button>' +
        '<button type="button" class="pos-item-remove" onclick="removeItem(\'' + key + '\')" aria-label="Remove ' + e(item.name) + '" title="Remove"><i class="fa-solid fa-xmark"></i></button>' +
        '</div>' +
        '</div>' +
        '</div>';
    });
    el.innerHTML = html;

    const rewardSelect = document.getElementById('pos-loyalty-reward-product');
    const rewardCheckbox = document.getElementById('pos-redeem-points');
    const previousRewardId = rewardSelect.value;
    const productIdsInCart = new Set(Object.values(cart).map(item => Number(item.productId)));
    const rewardChoices = POS_LOYALTY_PRODUCT_REWARDS.filter(item =>
      productIdsInCart.has(Number(item.product_id)) &&
      Object.values(cart).some(line => Number(line.productId) === Number(item.product_id) && Number(line.price) >= Number(item.discount_amount)) &&
      Number(_loyaltyCustomer?.balance || 0) >= Number(item.points_required)
    );
    rewardSelect.replaceChildren(new Option(rewardChoices.length ? 'Choose a drink reward' : 'Add an eligible drink to the order', ''));
    rewardChoices.forEach(item => rewardSelect.add(new Option(`${item.name} · ${item.points_required} pts for ₱${Number(item.discount_amount).toFixed(2)} off`, String(item.product_id))));
    if (rewardChoices.some(item => String(item.product_id) === previousRewardId)) rewardSelect.value = previousRewardId;
    rewardSelect.disabled = rewardChoices.length === 0;
    rewardCheckbox.disabled = rewardChoices.length === 0;
    if (!rewardSelect.value) rewardCheckbox.checked = false;

    let fin = getFinancials(getSubtotal());
    const generalCheckbox = document.getElementById('pos-redeem-general');
    const generalHint = document.getElementById('pos-general-redemption-hint');
    const beforePoints = Math.round((fin.subtotal - fin.vatExemption - fin.discount) * 100) / 100;
    const generalBlocks = Math.min(Math.floor(Number(_loyaltyCustomer?.balance || 0) / Number(POS_LOYALTY_REDEMPTION_RULES.points_step)), Math.floor((beforePoints + 0.001) / Number(POS_LOYALTY_REDEMPTION_RULES.discount_amount)));
    generalCheckbox.disabled = !_loyaltyCustomer || generalBlocks < 1;
    if (generalCheckbox.checked && generalBlocks < 1) {
      generalCheckbox.checked = false;
      fin = getFinancials(getSubtotal());
    }
    if (_loyaltyCustomer && generalHint) {
      generalHint.textContent = generalCheckbox.checked && generalBlocks > 0 ?
        `Using ${generalBlocks * Number(POS_LOYALTY_REDEMPTION_RULES.points_step)} pts · saves ₱${(generalBlocks * Number(POS_LOYALTY_REDEMPTION_RULES.discount_amount)).toFixed(2)}.` :
        generalBlocks > 0 ?
        `Available now: ${generalBlocks * Number(POS_LOYALTY_REDEMPTION_RULES.points_step)} pts for ₱${(generalBlocks * Number(POS_LOYALTY_REDEMPTION_RULES.discount_amount)).toFixed(2)} off.` :
        `₱${Number(POS_LOYALTY_REDEMPTION_RULES.discount_amount).toFixed(2)} off per ${Number(POS_LOYALTY_REDEMPTION_RULES.points_step)} pts; points and order total limit redemption.`;
    }
    const redeemControl = document.getElementById('pos-redeem-points');
    if (redeemControl.checked && fin.loyaltyPoints < 1) {
      redeemControl.checked = false;
      fin = getFinancials(getSubtotal());
    }
    const pointsPreview = document.getElementById('loyalty-points-preview');
    if (fin.loyaltyPoints > 0) {
      pointsPreview.innerHTML = '<i class="fa-solid fa-circle-check" aria-hidden="true"></i><span></span>';
      pointsPreview.querySelector('span').textContent = `Applying ${fin.loyaltyPoints.toLocaleString()} points · saves ₱${fin.loyaltyDiscount.toFixed(2)}.`;
    } else if (_loyaltyCustomer) {
      pointsPreview.innerHTML = '<i class="fa-solid fa-circle-info" aria-hidden="true"></i><span></span>';
      pointsPreview.querySelector('span').textContent = `${Number(_loyaltyCustomer.balance || 0).toLocaleString()} points available. Select a discount or eligible drink reward to use them.`;
    } else {
      pointsPreview.innerHTML = '<i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Find an account to see available points and rewards.</span>';
    }
    document.getElementById('pos-totals-block').style.display = '';
    document.getElementById('tot-subtotal').textContent = '₱' + fin.subtotal.toFixed(2);
    document.getElementById('tot-vat').textContent = '₱' + fin.vat.toFixed(2);
    const vatExemptionRow = document.getElementById('tot-vat-exemption-row');
    vatExemptionRow.style.display = fin.vatExemption > 0 ? '' : 'none';
    document.getElementById('tot-vat-exemption').textContent = '−₱' + fin.vatExemption.toFixed(2);

    const discRow = document.getElementById('tot-discount-row');
    if (fin.discount > 0) {
      discRow.style.display = '';
      document.getElementById('tot-discount-lbl').textContent = _discountType === 'pwd' ? 'PWD Discount (20%)' : 'Senior Discount (20%)';
      document.getElementById('tot-discount').textContent = '−₱' + fin.discount.toFixed(2);
    } else {
      discRow.style.display = 'none';
    }
    const loyaltyRow = document.getElementById('tot-loyalty-row');
    loyaltyRow.style.display = fin.loyaltyDiscount > 0 ? '' : 'none';
    document.getElementById('tot-loyalty-lbl').textContent = `${fin.loyaltyRewardName || 'Loyalty discount'} (${fin.loyaltyPoints} points)`;
    document.getElementById('tot-loyalty').textContent = '−₱' + fin.loyaltyDiscount.toFixed(2);
    document.getElementById('pos-total').textContent = '₱' + fin.total.toFixed(2);
    document.getElementById('pos-process-btn').disabled = !cashDrawerOpen;

    const dueEl = document.getElementById('cash-modal-due-val');
    if (dueEl) dueEl.textContent = '₱' + fin.total.toFixed(2);

    calcChange();
    updateCartFab();
  }

  function updateQty(key, delta) {
    if (!cart[key]) return;
    if (delta > 0 && !posCanIncrement(cart[key])) return;
    const nextQty = cart[key].qty + delta;
    if (nextQty <= 0) {
      confirmRemoveItem(key);
      return;
    }
    cart[key].qty = nextQty;
    renderCart();
  }

  function setQty(key, val) {
    const qty = parseInt(val, 10);
    if (!cart[key]) return;
    if (isNaN(qty) || qty <= 0) {
      confirmRemoveItem(key);
      return;
    }
    cart[key].qty = Math.min(qty, posLineMax(cart[key]));
    renderCart();
  }

  function removeItem(key) {
    confirmRemoveItem(key);
  }

  function editPosItem(key) {
    const item = cart[key];
    const card = item ? document.getElementById('pcard-' + item.productId) : null;
    if (!item || !card) {
      if (typeof window.showToast === 'function') showToast('warning', 'This product is no longer available to edit.');
      return;
    }
    openPosModal(
      item.productId,
      card.dataset.productName,
      Number(card.dataset.price),
      card.dataset.imagePath,
      card.dataset.hasSizes === '1',
      card.dataset.hasSugar === '1',
      card.dataset.hasAddons === '1',
      key
    );
  }

  function confirmRemoveItem(key) {
    const item = cart[key];
    if (!item) return;
    const remove = function() {
      delete cart[key];
      renderCart();
    };
    if (typeof window.showLayoutConfirmation !== 'function') {
      remove();
      return;
    }
    window.showLayoutConfirmation({
      title: 'Remove this item?',
      message: 'Remove ' + item.name + ' from this order?',
      confirmLabel: 'Remove item',
      onConfirm: remove
    });
  }

  function clearCart() {
    const itemCount = Object.keys(cart).length;
    if (!itemCount) return;
    window.showLayoutConfirmation({
      title: 'Clear the entire order?',
      message: 'Remove all ' + itemCount + (itemCount === 1 ? ' item' : ' items') + ' from this order?',
      confirmLabel: 'Clear order',
      onConfirm: clearCartNow
    });
  }

  function clearCartNow() {
    cart = {};
    document.getElementById('cash-input').value = '';
    document.getElementById('gcash-ref-input').value = '';
    calcChange();
    renderCart();
  }

  // ── Cash change calculator ─────────────────────────────────────────────────
  function calcChange() {
    const fin = getFinancials(getSubtotal());
    const orderTotal = fin.total;
    const cashInput = document.getElementById('cash-input');
    const cash = parseFloat(cashInput.value) || 0;
    const changeEl = document.getElementById('pos-change-amount');
    const changeRow = document.getElementById('cash-change-row');
    const confirmBtn = document.getElementById('cash-confirm-btn');
    const confirmLbl = document.getElementById('confirm-btn-label');

    if (_payMethod !== 'cash') return;

    if (cash > 0 && Object.keys(cart).length > 0) {
      const diff = Math.round((cash - orderTotal) * 100) / 100;
      if (diff >= 0) {
        changeEl.textContent = '₱' + diff.toFixed(2);
        changeEl.className = 'cash-change-val ok';
        changeRow.className = 'cash-change-row ok-bg';
        confirmBtn.disabled = false;
        confirmBtn.classList.remove('gcash-btn');
        confirmLbl.textContent = 'Process Order — Change ₱' + diff.toFixed(2);
      } else {
        changeEl.textContent = '−₱' + Math.abs(diff).toFixed(2);
        changeEl.className = 'cash-change-val short';
        changeRow.className = 'cash-change-row short-bg';
        confirmBtn.disabled = true;
        confirmLbl.textContent = 'Short ₱' + Math.abs(diff).toFixed(2);
      }
    } else {
      changeEl.textContent = '—';
      changeEl.className = 'cash-change-val';
      changeRow.className = 'cash-change-row';
      confirmBtn.disabled = true;
      confirmLbl.textContent = 'Enter Cash Amount';
    }

    const processEl = document.getElementById('pos-process-btn');
    if (processEl) processEl.disabled = !cashDrawerOpen || Object.keys(cart).length === 0;
  }

  // ── Open / close payment modal ─────────────────────────────────────────────
  function openCashModal() {
    if (!cashDrawerOpen || Object.keys(cart).length === 0) return;
    const fin = getFinancials(getSubtotal());
    const total = fin.total;
    document.getElementById('cash-modal-due-val').textContent = '₱' + total.toFixed(2);

    // Reset both panels
    document.getElementById('cash-input').value = '';
    document.getElementById('gcash-ref-input').value = '';

    // Default to cash tab
    switchPayTab('cash');

    // Build quick-amount buttons
    const bills = [20, 50, 100, 200, 500, 1000];
    const quickAmounts = [Math.ceil(total)];
    bills.forEach(b => {
      if (b > total && quickAmounts.length < 4) quickAmounts.push(b);
    });
    let next = Math.ceil(total / 100) * 100;
    while (quickAmounts.length < 4) {
      if (!quickAmounts.includes(next)) quickAmounts.push(next);
      next += 100;
    }
    document.getElementById('cash-quick-btns').innerHTML = quickAmounts.slice(0, 4).map(amt =>
      `<button type="button" class="cash-quick-btn" onclick="document.getElementById('cash-input').value='${amt}';calcChange();">₱${amt.toFixed(0)}</button>`
    ).join('');

    calcChange();
    document.getElementById('cash-modal-overlay').classList.add('open');
    document.body.style.overflow = 'hidden';
    setTimeout(() => document.getElementById('cash-input').focus(), 100);
  }

  function closeCashModal() {
    document.getElementById('cash-modal-overlay').classList.remove('open');
    document.body.style.overflow = '';
  }

  document.getElementById('cash-modal-overlay').addEventListener('click', function(e) {
    if (e.target === this) closeCashModal();
  });

  // ── Submit order ───────────────────────────────────────────────────────────
  let orderSubmitting = false;

  function submitOrder() {
    if (Object.keys(cart).length === 0) return;
    // A fast double-tap here — easy to do on a touchscreen, or while
    // waiting on a slow connection — would submit this form twice and
    // create two real orders for one payment. Lock it once validation
    // passes and we're actually about to submit (not before — a failed
    // validation below must leave the button usable again).
    if (orderSubmitting) return;

    const fin = getFinancials(getSubtotal());
    const items = Object.values(cart).map(item => ({
      product_id: item.productId,
      qty: item.qty,
      displayed_price: item.price,
      size: item.size || '',
      sugar: item.sugar || '',
      sweetness_percent: item.sweetness_percent ?? null,
      addon_ids: item.addonIds || [],
      addon_quantities: item.addonQuantities || {},
      note: item.customNote || ''
    }));

    if (_payMethod === 'cash') {
      const cash = parseFloat(document.getElementById('cash-input').value) || 0;
      if (cash < fin.total) return;
      document.getElementById('cash-data').value = cash;
      document.getElementById('denom-data').value = JSON.stringify({});
    } else {
      const ref = document.getElementById('gcash-ref-input').value.trim();
      if (!ref) return;
      document.getElementById('cash-data').value = fin.total; // backend uses this for GCash
      document.getElementById('denom-data').value = JSON.stringify({});
      document.getElementById('gcash-ref-data').value = ref;
    }

    orderSubmitting = true;
    const btn = document.getElementById('cash-confirm-btn');
    if (btn) btn.disabled = true;
    document.getElementById('confirm-btn-label').textContent = 'Processing…';

    document.getElementById('cart-data').value = JSON.stringify(items);
    document.getElementById('pay-method-data').value = _payMethod;
    document.getElementById('discount-type-data').value = _discountType;
    document.getElementById('loyalty-type-data').value = _loyaltyCustomer?.type || '';
    document.getElementById('loyalty-identifier-data').value = _loyaltyCustomer?.identifier || '';
    document.getElementById('redeem-points-data').value = (document.getElementById('pos-redeem-points').checked || document.getElementById('pos-redeem-general').checked) ? '1' : '0';
    document.getElementById('loyalty-reward-product-data').value = fin.loyaltyRewardProductId;
    document.getElementById('redeem-general-points-data').value = fin.loyaltyGeneralPoints;

    closeCashModal();
    document.getElementById('order-form').submit();
  }

  // ── Mobile cart toggle ─────────────────────────────────────────────────────
  function toggleMobileCart() {
    const cart = document.getElementById('pos-cart');
    const isOpen = cart.classList.toggle('cart-open');
    document.querySelector('.pos-wrap').classList.toggle('cart-is-open', isOpen);
    updateCartFab();
    if (window.innerWidth <= 1100) {
      const focusTarget = isOpen ? document.getElementById('pos-cart-close-btn') : document.getElementById('pos-cart-fab');
      if (focusTarget && !focusTarget.classList.contains('hidden')) focusTarget.focus();
    }
  }

  function updateCartFab() {
    const fab = document.getElementById('pos-cart-fab');
    if (!fab) return;
    const cartEl = document.getElementById('pos-cart');
    const cartOpen = cartEl.classList.contains('cart-open');
    const compactLayout = window.innerWidth <= 1100;
    const quantity = Object.values(cart).reduce((sum, item) => sum + item.qty, 0);
    const total = quantity > 0 ? getFinancials(getSubtotal()).total : 0;
    const countLabel = quantity + (quantity === 1 ? ' item' : ' items');
    const totalLabel = '₱' + total.toFixed(2);

    document.getElementById('fab-chip').textContent = countLabel;
    document.getElementById('fab-total').textContent = totalLabel;
    fab.setAttribute('aria-label', `Open order panel, ${countLabel}, ${totalLabel}`);
    fab.setAttribute('aria-expanded', cartOpen ? 'true' : 'false');

    const handle = document.querySelector('.pos-cart-handle');
    if (handle) {
      handle.setAttribute('aria-label', cartOpen ? 'Close order panel' : 'Open order panel');
      handle.setAttribute('aria-expanded', cartOpen ? 'true' : 'false');
    }

    const backdrop = document.getElementById('pos-cart-backdrop');
    if (backdrop) backdrop.classList.toggle('visible', compactLayout && cartOpen);

    if (!compactLayout) {
      cartEl.classList.remove('cart-open');
      document.querySelector('.pos-wrap').classList.remove('cart-is-open');
      fab.setAttribute('aria-expanded', 'false');
      if (handle) {
        handle.setAttribute('aria-label', 'Open order panel');
        handle.setAttribute('aria-expanded', 'false');
      }
      if (backdrop) backdrop.classList.remove('visible');
    }
    fab.classList.toggle('hidden', !compactLayout || cartOpen);
  }
  window.addEventListener('resize', updateCartFab);
  document.addEventListener('keydown', event => {
    const paymentOpen = document.getElementById('cash-modal-overlay').classList.contains('open');
    const productOptionsOpen = document.getElementById('pos-modal').classList.contains('open');
    if (event.key === 'Escape' && !paymentOpen && !productOptionsOpen && window.innerWidth <= 1100 && document.getElementById('pos-cart').classList.contains('cart-open')) {
      toggleMobileCart();
    }
  });
  updateCartFab();

  // ── Category filter ────────────────────────────────────────────────────────
  let activeType = '';
  let activeId = '';
  let searchQuery = '';

  document.getElementById('tier-1').addEventListener('click', e => {
    const pill = e.target.closest('.cat-pill');
    if (!pill) return;

    document.querySelectorAll('#tier-1 .cat-pill').forEach(p => p.classList.remove('active'));
    pill.classList.add('active');
    activeType = pill.dataset.type;
    activeId = pill.dataset.id;

    const subPills = document.querySelectorAll('.sub-pill');
    const subContainer = document.getElementById('tier-2');
    subPills.forEach(sp => sp.classList.remove('active'));

    if (activeType === 'group') {
      let hasChildren = false;
      subPills.forEach(sp => {
        if (sp.dataset.parent === activeId) {
          sp.style.display = 'inline-flex';
          hasChildren = true;
        } else sp.style.display = 'none';
      });
      subContainer.classList.toggle('open', hasChildren);
    } else {
      subContainer.classList.remove('open');
      subPills.forEach(sp => sp.style.display = 'none');
    }
    applyFilter();
  });

  document.getElementById('tier-2').addEventListener('click', e => {
    const pill = e.target.closest('.sub-pill');
    if (!pill) return;
    document.querySelectorAll('.sub-pill').forEach(p => p.classList.remove('active'));

    if (activeId === pill.dataset.id && activeType === 'subcat') {
      activeType = 'group';
      activeId = pill.dataset.parent;
    } else {
      pill.classList.add('active');
      activeType = 'subcat';
      activeId = pill.dataset.id;
    }
    applyFilter();
  });

  document.getElementById('pos-search').addEventListener('input', e => {
    searchQuery = e.target.value.trim().toLowerCase();
    applyFilter();
  });

  activeType = 'all';
  activeId = 'all';
  applyFilter();

  function applyFilter() {
    let visible = 0;
    document.querySelectorAll('#pos-grid .pos-card').forEach(card => {
      let catMatch = false;
      if (activeType === 'all') catMatch = true;
      else if (activeType === 'group') catMatch = card.dataset.parent === activeId;
      else if (activeType === 'cat' || activeType === 'subcat') catMatch = card.dataset.cat === activeId;

      const show = catMatch && (searchQuery === '' || card.dataset.name.includes(searchQuery));
      card.style.display = show ? '' : 'none';
      if (show) visible++;
    });
    document.getElementById('pos-no-results').style.display = visible === 0 ? '' : 'none';
  }
</script>

<style>
  .pm-overlay {
    position: fixed;
    inset: 0;
    z-index: 400;
    background: rgba(0, 0, 0, 0.55);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: var(--space-5);
    opacity: 0;
    pointer-events: none;
    transition: opacity 0.2s;
  }

  .pm-overlay.open {
    opacity: 1;
    pointer-events: all;
  }

  .pm-dialog {
    background: var(--surface-color);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-xl);
    width: 100%;
    max-width: 460px;
    max-height: 90vh;
    display: flex;
    flex-direction: column;
    transform: scale(0.94) translateY(12px);
    transition: transform 0.22s cubic-bezier(0.34, 1.1, 0.64, 1);
    overflow: hidden;
  }

  .pm-overlay.open .pm-dialog {
    transform: scale(1) translateY(0);
  }

  .pm-header {
    display: flex;
    align-items: center;
    gap: var(--space-3);
    padding: var(--space-4) var(--space-5);
    border-bottom: 1px solid var(--border-color);
    flex-shrink: 0;
  }

  .pm-thumb {
    width: 58px;
    height: 58px;
    border-radius: var(--radius-sm);
    background: var(--surface-raised);
    border: 1px solid var(--border-color);
    overflow: hidden;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .pm-thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }

  .pm-thumb-icon {
    font-size: 19px;
    color: var(--border-strong);
  }

  .pm-header-text {
    flex: 1;
    min-width: 0;
  }

  .pm-product-name {
    font-size: 1.04rem;
    font-weight: 800;
    color: var(--text-color);
  }

  .pm-base-price {
    font-size: 0.8rem;
    color: var(--text-muted);
    margin-top: 2px;
  }

  .pm-close-btn {
    width: 28px;
    height: 28px;
    border-radius: var(--radius-full);
    background: var(--surface-raised);
    border: 1px solid var(--border-color);
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    color: var(--text-muted);
    font-size: 12px;
    transition: all var(--transition-fast);
    flex-shrink: 0;
  }

  .pm-close-btn:hover {
    background: var(--status-cancelled-bg);
    color: var(--status-cancelled);
  }

  .pm-body {
    flex: 1;
    overflow-y: auto;
    padding: var(--space-4) var(--space-5);
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
  }

  .pm-section-label {
    font-size: 0.72rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.11em;
    color: var(--text-muted);
    margin-bottom: var(--space-2);
  }

  .pm-size-group {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: var(--space-2);
  }

  .pm-size-btn {
    border: 1.5px solid var(--border-color);
    border-radius: var(--radius-sm);
    padding: var(--space-2);
    text-align: center;
    cursor: pointer;
    background: var(--surface-color);
    transition: all var(--transition-fast);
    font-family: inherit;
  }

  .pm-size-btn:hover,
  .pm-size-btn.active {
    border-color: var(--primary-color);
    background: var(--primary-subtle);
  }

  .pm-size-name {
    font-size: 0.88rem;
    font-weight: 700;
    color: var(--text-color);
    display: block;
  }

  .pm-size-adj {
    font-size: 0.74rem;
    color: var(--text-muted);
    display: block;
    margin-top: 2px;
  }

  .pm-size-btn.active .pm-size-name,
  .pm-size-btn.active .pm-size-adj {
    color: var(--primary-color);
  }

  .pm-sugar-group {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 9px;
  }

  .pm-sugar-btn {
    min-height: 58px;
    height: auto;
    padding: 10px 12px;
    border-radius: var(--radius-sm);
    border: 1.5px solid var(--border-color);
    background: var(--surface-color);
    font-size: 0.88rem;
    font-weight: 600;
    color: var(--text-muted);
    cursor: pointer;
    transition: all var(--transition-fast);
    font-family: inherit;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 4px;
    text-align: center;
    white-space: normal;
  }

  .pm-sugar-btn .sweetness-option-detail {
    font-size: .74rem;
    line-height: 1.35;
    font-weight: 500;
  }

  .pm-sugar-btn:hover {
    border-color: var(--primary-color);
    color: var(--primary-color);
  }

  .pm-sugar-btn.active {
    background: var(--primary-color);
    color: var(--text-on-primary);
    border-color: var(--primary-color);
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--primary-color) 18%, transparent);
  }

  .pm-addon-grid {
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
  }

  .pm-addon-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    transition: all var(--transition-fast);
  }

  .pm-addon-row:hover,
  .pm-addon-row:has(input:checked) {
    border-color: var(--primary-color);
    background: var(--primary-subtle);
  }

  .pm-addon-select:focus-visible {
    outline: 3px solid color-mix(in srgb, var(--primary-color) 28%, transparent);
    outline-offset: 2px;
    border-radius: var(--radius-sm);
  }

  .pm-addon-row input {
    display: none;
  }

  .pm-addon-check {
    width: 22px;
    height: 22px;
    border-radius: 7px;
    border: 1.5px solid var(--border-color);
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 10px;
    color: transparent;
    transition: all var(--transition-fast);
  }

  .pm-addon-row:has(input:checked) .pm-addon-check {
    background: var(--primary-color);
    border-color: var(--primary-color);
    color: var(--text-on-primary);
  }

  .pm-addon-name {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 3px;
    min-width: 0;
    color: var(--text-color);
  }

  .pm-addon-name strong {
    font-size: .88rem;
    font-weight: 700;
    line-height: 1.25;
  }

  .pm-addon-meta {
    color: var(--text-muted);
    font-size: .74rem;
    font-weight: 500;
    line-height: 1.35;
  }

  .pm-addon-select {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    min-width: 0;
    padding: 0;
    border: 0;
    background: transparent;
    color: inherit;
    font: inherit;
    text-align: left;
    cursor: pointer;
  }

  .pm-addon-qty {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    flex: none;
    padding: 3px;
    border: 1px solid var(--border-color);
    border-radius: 11px;
    background: var(--surface-color);
    box-shadow: var(--shadow-xs);
  }

  .pm-addon-qty-label {
    padding: 0 4px 0 6px;
    color: var(--text-muted);
    font-size: .66rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .04em;
  }

  .pm-addon-qty button {
    display: grid;
    place-items: center;
    width: 34px;
    height: 34px;
    padding: 0;
    border: 0;
    border-radius: 8px;
    background: var(--surface-raised);
    color: var(--text-color);
    font-size: 1.15rem;
    line-height: 1;
    cursor: pointer;
    transition: background-color .15s ease, color .15s ease;
  }

  .pm-addon-qty button:hover {
    background: var(--primary-subtle);
    color: var(--primary-color);
  }

  .pm-addon-qty b {
    min-width: 22px;
    color: var(--text-color);
    font-size: .9rem;
    font-variant-numeric: tabular-nums;
    text-align: center;
  }

  @media(max-width:480px) {
    .pm-addon-row {
      grid-template-columns: minmax(0, 1fr);
      gap: 8px;
    }

    .pm-addon-qty {
      justify-self: start;
      margin-left: 32px;
    }
  }

  .pm-addon-price {
    font-size: 0.85rem;
    font-weight: 700;
    color: var(--primary-color);
  }

  .pm-no-addons {
    font-size: 0.82rem;
    color: var(--text-muted);
    font-style: italic;
  }

  .pm-notes {
    width: 100%;
    padding: var(--space-3) var(--space-3);
    border: 1.5px solid var(--border-color);
    border-radius: var(--radius-sm);
    font-size: 0.9rem;
    font-family: inherit;
    color: var(--text-color);
    background: var(--surface-color);
    outline: none;
    resize: none;
    transition: border-color var(--transition-fast);
  }

  .pm-notes:focus {
    border-color: var(--primary-color);
  }

  .pm-notes::placeholder {
    color: var(--text-placeholder);
  }

  .pm-footer {
    padding: 12px 20px 16px;
    border-top: 1px solid var(--border-color);
    display: flex;
    flex-direction: column;
    align-items: stretch;
    gap: 9px;
    flex-shrink: 0;
    background: var(--surface-color);
  }

  .pm-footer-main {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    align-items: center;
    gap: 12px;
  }

  .pm-footer-actions {
    display: grid;
    min-width: 0;
    gap: 8px;
  }

  .pm-split-help {
    display: block;
    padding: 0;
    color: var(--text-muted);
    font-size: .72rem;
    line-height: 1.4;
  }

  .pm-combination-help {
    max-width: 62ch;
  }

  .pm-split-btn {
    width: 100%;
    min-height: 40px;
    padding: 8px 12px;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-sm);
    background: var(--surface-color);
    color: var(--text-secondary);
    font: inherit;
    font-size: .8rem;
    font-weight: 700;
    line-height: 1.25;
    cursor: pointer;
    transition: background-color .15s ease, border-color .15s ease, color .15s ease;
  }

  .pm-split-btn:hover:not(:disabled) {
    border-color: var(--primary-color);
    background: var(--primary-subtle);
    color: var(--primary-color);
  }

  .pm-split-btn:disabled {
    cursor: not-allowed;
    opacity: .5;
  }

  .pm-split-btn[hidden],
  .pm-split-help[hidden],
  #pm-add-another-btn[hidden] {
    display: none !important;
  }

  .pm-qty-ctrl {
    display: flex;
    align-items: center;
    gap: 7px;
    border: 0;
    border-radius: var(--radius-full);
    padding: 0;
    background: transparent;
    flex-shrink: 0;
  }

  .pm-qty-btn {
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    border: 1px solid var(--border-color);
    border-radius: 50%;
    background: var(--surface-color);
    color: var(--primary-color);
    font-size: 18px;
    font-weight: 700;
    font-family: inherit;
    cursor: pointer;
    line-height: 1;
    box-shadow: var(--shadow-xs);
    transition: background var(--transition-fast), border-color var(--transition-fast), color var(--transition-fast), transform var(--transition-fast), opacity var(--transition-fast);
  }

  .pm-qty-btn:hover:not(:disabled) {
    background: var(--primary-color);
    border-color: var(--primary-color);
    color: var(--text-on-primary);
  }

  .pm-qty-btn.minus {
    color: var(--status-cancelled);
  }

  .pm-qty-btn.minus:hover:not(:disabled) {
    background: var(--status-cancelled);
    border-color: var(--status-cancelled);
    color: var(--text-on-primary);
  }

  .pm-qty-btn:active:not(:disabled) {
    transform: scale(.94);
  }

  .pm-qty-btn:disabled {
    background: var(--surface-raised);
    color: var(--text-muted);
    box-shadow: none;
    cursor: not-allowed;
    opacity: .45;
  }

  .pm-qty-btn:focus-visible {
    outline: 2px solid var(--primary-color);
    outline-offset: 2px;
  }

  .pm-qty-num {
    width: 48px;
    height: 38px;
    padding: 0 3px;
    text-align: center;
    border: 1px solid var(--border-color);
    border-radius: 9px;
    background: var(--surface-color);
    font-size: 0.88rem;
    font-weight: 700;
    font-family: inherit;
    color: var(--text-color);
    outline: none;
  }

  .pm-qty-num:focus-visible {
    border-color: var(--primary-color);
    box-shadow: 0 0 0 2px var(--primary-subtle);
  }

  .pm-add-btn {
    width: 100%;
    min-width: 0;
    height: 48px;
    background: var(--primary-color);
    color: var(--text-on-primary);
    border: none;
    border-radius: var(--radius-sm);
    font-size: 0.95rem;
    font-weight: 700;
    font-family: inherit;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: var(--space-3);
    box-shadow: var(--shadow-primary);
    transition: all var(--transition-fast);
  }

  .pm-add-btn:hover {
    background: var(--primary-dark);
  }

  .pm-price-col {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    line-height: 1.2;
  }

  @media(max-width:520px) {
    .pm-footer {
      padding: 10px 14px 14px;
      gap: 8px;
    }

    .pm-footer-main {
      grid-template-columns: 1fr;
      gap: 8px;
    }

    .pm-qty-ctrl {
      justify-content: center;
    }

    .pm-combination-help {
      max-width: none;
    }
  }

  .pm-unit-lbl {
    font-size: 0.68rem;
    opacity: 0.75;
  }

  .pm-total-lbl {
    font-size: 1rem;
    font-weight: 800;
  }
</style>

<div class="pm-overlay" id="pos-modal">
  <div class="pm-dialog">
    <div class="pm-header">
      <div class="pm-thumb">
        <img id="pm-img" src="" alt="" style="display:none">
        <span id="pm-icon" class="pm-thumb-icon"><i class="fa-solid fa-mug-hot"></i></span>
      </div>
      <div class="pm-header-text">
        <div class="pm-section-label" id="pm-mode-label">Customize order</div>
        <div class="pm-product-name" id="pm-name"></div>
        <div class="pm-base-price">Base: <span id="pm-base"></span></div>
      </div>
      <button class="pm-close-btn" onclick="closePosModal()"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="pm-body">
      <div id="pm-stock-info" role="status" aria-live="polite" style="display:none;padding:10px 12px;border-radius:10px;font-size:.8rem;font-weight:700"></div>
      <div id="pm-section-size">
        <div class="pm-section-label">Size</div>
        <div class="pm-size-group">
          <?php foreach ($posSizeOptions as $sizeOption): $sz = $sizeOption['label']; ?>
            <button class="pm-size-btn" onclick="document.querySelectorAll('.pm-size-btn').forEach(b=>b.classList.remove('active'));this.classList.add('active');posRecalc();if(_pos.hasSugar)posLoadSweetnessOptions(_pos.sweetnessPercent);else posUpdateStockEstimate();">
              <span class="pm-size-name"><?= $sz ?></span>
              <span class="pm-size-adj">₱0.00</span>
            </button>
          <?php endforeach; ?>
        </div>
      </div>
      <div id="pm-section-sugar">
        <div class="pm-section-label">Sweetness</div>
        <div class="pm-sugar-group" id="pm-sweetness-options"></div>
      </div>
      <div id="pm-section-addons">
        <div class="pm-section-label">Add-ons</div>
        <div style="font-size:11px;color:var(--text-muted);margin:-5px 0 8px">Choose any add-ons to include with this group.</div>
        <div id="pm-addons-container">
          <div class="pm-no-addons">No add-ons available.</div>
        </div>
      </div>
      <div>
        <div class="pm-section-label">Special Instructions</div>
        <textarea id="pm-notes" class="pm-notes" rows="2" placeholder="extra hot, no whip, etc."></textarea>
      </div>
    </div>
    <div class="pm-footer">
      <small class="pm-split-help pm-combination-help" id="pm-combination-help">These options apply to every drink in this group. Add this group to the order, then choose different options for another group.</small>
      <div class="pm-footer-main">
        <div class="pm-qty-ctrl">
          <button type="button" class="pm-qty-btn minus" id="pm-qty-minus" aria-label="Decrease quantity" onclick="posChangeQty(-1)">−</button>
          <input type="number" id="pm-qty" class="pm-qty-num" aria-label="Quantity to add" value="1" min="1" max="99" step="1" inputmode="numeric" oninput="posRecalc()" onclick="this.select()">
          <button type="button" class="pm-qty-btn plus" id="pm-qty-plus" aria-label="Increase quantity" onclick="posChangeQty(1)">+</button>
        </div>
        <div class="pm-footer-actions">
          <small class="pm-split-help" id="pm-split-help" hidden>Split moves this quantity to a new line; the remaining drinks keep their current options.</small>
          <button type="button" class="pm-split-btn" id="pm-split-btn" onclick="posAddToCart(true)" hidden>Split selected quantity into separate line</button>
          <button type="button" class="pm-split-btn" id="pm-add-another-btn" onclick="posAddToCart(false,true)"><i class="fa-solid fa-layer-group" aria-hidden="true"></i> Add this group &amp; customize another</button>
          <button class="pm-add-btn" id="pm-add-btn" onclick="posAddToCart()">
            <i class="fa-solid fa-cart-plus" id="pm-add-icon"></i> <span id="pm-add-label">Add to Order</span>
            <div class="pm-price-col">
              <span class="pm-unit-lbl">each <span id="pm-unit"></span></span>
              <span class="pm-total-lbl" id="pm-total"></span>
            </div>
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
  const POS_SIZES = <?= json_encode(array_map(static fn($s) => ['label' => $s['label'], 'adj' => (float) $s['price_adjustment']], $posSizeOptions), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const POS_LEGACY_SWEETNESS = {
    'No Sugar': 0,
    '50% Sugar': 50,
    'Less Sugar': 75,
    'Full Sugar': 100
  };

  let _posStockRequest = 0;
  let _posSweetnessRequest = 0;
  let _posModalRequest = 0;
  let _posSplitSequence = 0;
  let _pos = {
    id: null,
    name: null,
    basePrice: 0,
    imgPath: null,
    hasSizes: false,
    hasSugar: false,
    sweetnessOptions: [],
    sweetnessPercent: null,
    sweetnessLoading: false,
    sweetnessError: false,
    hasAddons: false,
    addons: [],
    stockEstimate: null,
    stockLoading: false,
    stockRequest: 0,
    maxToAdd: null
  };

  function openPosModal(id, name, basePrice, imgPath, hasSizes, hasSugar, hasAddons, editKey = null) {
    const modalRequest = ++_posModalRequest;
    const existingItem = editKey && cart[editKey] ? cart[editKey] : null;
    _pos = {
      id,
      name,
      basePrice: parseFloat(basePrice),
      imgPath,
      hasSizes: !!hasSizes,
      hasSugar: !!hasSugar,
      sweetnessOptions: [],
      sweetnessPercent: existingItem?.sweetness_percent ?? POS_LEGACY_SWEETNESS[existingItem?.sugar] ?? null,
      sweetnessLoading: !!hasSugar,
      sweetnessError: false,
      hasAddons: !!hasAddons,
      addons: [],
      addonQuantities: existingItem ? {
        ...(existingItem.addonQuantities || {})
      } : {},
      editKey: existingItem ? editKey : null,
      selectedAddonIds: existingItem ? [...(existingItem.addonIds || [])].map(Number) : [],
      stockEstimate: null,
      stockLoading: true,
      stockRequest: 0,
      maxToAdd: null
    };

    document.getElementById('pm-section-size').style.display = _pos.hasSizes ? '' : 'none';
    document.getElementById('pm-section-sugar').style.display = 'none';
    document.getElementById('pm-sweetness-options').innerHTML = hasSugar ? '<span class="pm-no-addons">Loading options…</span>' : '';
    document.getElementById('pm-section-addons').style.display = hasAddons ? '' : 'none';

    document.getElementById('pm-name').textContent = name;
    document.getElementById('pm-base').textContent = '₱' + parseFloat(basePrice).toFixed(2);
    document.getElementById('pm-mode-label').textContent = existingItem ? 'Edit order item' : 'Customize order';
    document.getElementById('pm-add-label').textContent = existingItem ? 'Save Changes' : 'Add to Order';
    document.getElementById('pm-add-icon').className = existingItem ? 'fa-solid fa-check' : 'fa-solid fa-cart-plus';
    document.getElementById('pm-add-another-btn').hidden = !!existingItem;
    document.getElementById('pm-combination-help').hidden = !!existingItem;
    const splitAllowed = !!existingItem && Number(existingItem.qty) > 1;
    document.getElementById('pm-split-btn').hidden = !splitAllowed;
    document.getElementById('pm-split-help').hidden = !splitAllowed;

    const imgEl = document.getElementById('pm-img');
    const iconEl = document.getElementById('pm-icon');
    if (imgPath) {
      imgEl.src = '<?php echo $imgBase; ?>' + imgPath;
      imgEl.style.display = '';
      iconEl.style.display = 'none';
    } else {
      imgEl.style.display = 'none';
      iconEl.style.display = '';
    }

    const selectedSize = existingItem ? POS_SIZES.findIndex(size => size.label === existingItem.size) : 0;
    document.querySelectorAll('.pm-size-btn').forEach((b, i) => b.classList.toggle('active', i === Math.max(0, selectedSize)));
    document.getElementById('pm-notes').value = existingItem?.customNote || '';
    document.getElementById('pm-qty').value = existingItem ? existingItem.qty : 1;

    document.getElementById('pm-addons-container').innerHTML = `
      <div style="text-align:center;padding:1rem;color:var(--text-muted)">
        <i class="fa-solid fa-circle-notch fa-spin" style="font-size:1.2rem"></i>
        <div style="margin-top:0.5rem;font-size:0.8rem">Loading...</div>
      </div>`;

    if (hasAddons) {
      fetch(`<?= APP_URL ?>/api/get_product_addons.php?product_id=${id}`)
        .then(r => r.json())
        .then(data => {
          if (Number(_pos.id) !== Number(id)) return;
          if (data.success && data.addons.length > 0) {
            _pos.addons = data.addons;
            renderAddonsList(data.addons);
            posUpdateStockEstimate();
          } else {
            document.getElementById('pm-section-addons').style.display = 'none';
          }
        })
        .catch(() => {
          document.getElementById('pm-section-addons').style.display = 'none';
        });
    }

    posRecalc();
    document.getElementById('pos-modal').classList.add('open');
    document.body.style.overflow = 'hidden';
    if (hasSugar) posLoadSweetnessOptions(existingItem?.sweetness_percent ?? POS_LEGACY_SWEETNESS[existingItem?.sugar] ?? null, modalRequest);
    else posUpdateStockEstimate();
  }

  async function posLoadSweetnessOptions(preferredPercent = null, modalRequest = _posModalRequest) {
    const sweetnessRequest = ++_posSweetnessRequest;
    _pos.sweetnessLoading = true;
    _pos.sweetnessError = false;
    _pos.stockLoading = true;
    document.getElementById('pm-section-sugar').style.display = 'none';
    posRecalc();
    try {
      const sizeIdx = [...document.querySelectorAll('.pm-size-btn')].findIndex(button => button.classList.contains('active'));
      const sizeLabel = _pos.hasSizes ? (POS_SIZES[sizeIdx]?.label || '') : '';
      const params = new URLSearchParams({
        product_id: String(_pos.id),
        size_label: sizeLabel
      });
      const response = await fetch(`${POS_APP_URL}/api/sweetness-options.php?${params}`);
      const data = await response.json();
      if (modalRequest !== _posModalRequest || sweetnessRequest !== _posSweetnessRequest) return;
      if (!response.ok || !data.success) throw new Error(data.error || 'Could not load sweetness options.');
      _pos.sweetnessOptions = Array.isArray(data.options) ? data.options : [];
      const wanted = Number(preferredPercent);
      const selected = _pos.sweetnessOptions.find(option => Number(option.percent) === wanted) ||
        _pos.sweetnessOptions.find(option => Number(option.percent) === 100) ||
        _pos.sweetnessOptions[0];
      _pos.sweetnessPercent = selected ? Number(selected.percent) : null;
      const container = document.getElementById('pm-sweetness-options');
      container.innerHTML = _pos.sweetnessOptions.map(option => {
        const details = Array.isArray(option.details) ? option.details : [];
        return `<button type="button" class="pm-sugar-btn ${Number(option.percent) === _pos.sweetnessPercent ? 'active' : ''}" data-percent="${Number(option.percent)}" aria-pressed="${Number(option.percent) === _pos.sweetnessPercent}" onclick="posPickSweetness(${Number(option.percent)})"><span>${e(option.label)}</span>${details.length ? `<small class="sweetness-option-detail">${details.map(e).join(' · ')}</small>` : ''}</button>`;
      }).join('');
      _pos.sweetnessLoading = false;
      document.getElementById('pm-section-sugar').style.display = _pos.sweetnessOptions.length ? '' : 'none';
      posUpdateStockEstimate();
    } catch (error) {
      if (modalRequest !== _posModalRequest || sweetnessRequest !== _posSweetnessRequest) return;
      _pos.sweetnessLoading = false;
      _pos.sweetnessError = true;
      document.getElementById('pm-section-sugar').style.display = '';
      document.getElementById('pm-sweetness-options').textContent = 'Could not load sweetness options. Close and reopen this item to try again.';
      posRecalc();
    }
  }

  function posPickSweetness(percent) {
    _pos.sweetnessPercent = Number(percent);
    document.querySelectorAll('.pm-sugar-btn').forEach(button => {
      const active = Number(button.dataset.percent) === _pos.sweetnessPercent;
      button.classList.toggle('active', active);
      button.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    posRecalc();
    posUpdateStockEstimate();
  }

  function renderAddonsList(addons) {
    const container = document.getElementById('pm-addons-container');
    if (!addons.length) {
      container.innerHTML = '<div class="pm-no-addons">No add-ons available for this product.</div>';
      return;
    }
    _pos.selectedAddonIds.forEach(id => {
      if (!_pos.addonQuantities[id]) _pos.addonQuantities[id] = 1;
    });
    const draw = group => group.map(addon => {
      const id = Number(addon.id),
        selected = _pos.selectedAddonIds.includes(id),
        count = Number(_pos.addonQuantities[id] || 1);
      const measurement = `${Number(addon.default_quantity || 1).toLocaleString(undefined,{maximumFractionDigits:3})} ${e(addon.measurement_unit || 'serving')}`;
      return `<div class="pm-addon-row"><input type="checkbox" class="pm-addon-cb" data-id="${id}" ${selected?'checked':''} tabindex="-1" aria-hidden="true"><button type="button" class="pm-addon-select" data-addon-select="${id}" role="checkbox" aria-checked="${selected?'true':'false'}" aria-label="Select ${e(addon.name)}, ₱${Number(addon.price).toFixed(2)} each" onclick="posToggleAddonAndRefocus(${id})"><span class="pm-addon-check" aria-hidden="true"><i class="fa-solid fa-check"></i></span><span class="pm-addon-name"><strong>${e(addon.name)}</strong>${addon.description?`<small class="pm-addon-meta">${e(addon.description)}</small>`:''}<small class="pm-addon-meta">${measurement} · ₱${Number(addon.price).toFixed(2)} each</small></span></button>${selected ? `<span class="pm-addon-qty" role="group" aria-label="Quantity of ${e(addon.name)}"><span class="pm-addon-qty-label">Qty</span><button type="button" data-addon-qty-btn="${id}-minus" onclick="posChangeAddonQtyAndRefocus(${id},-1)" aria-label="Remove one ${e(addon.name)}">−</button><b aria-live="polite">${count}</b><button type="button" data-addon-qty-btn="${id}-plus" onclick="posChangeAddonQtyAndRefocus(${id},1)" aria-label="Add one ${e(addon.name)}">+</button></span>` : ''}</div>`;
    }).join('');
    const recommended = addons.filter(a => a.is_recommended),
      explore = addons.filter(a => !a.is_recommended);
    container.innerHTML = (recommended.length ? `<strong class="pm-section-label">⭐ Recommended Add-ons</strong>${draw(recommended)}` : '') + (explore.length ? `<strong class="pm-section-label" style="display:block;margin-top:12px">Explore More Add-ons</strong>${draw(explore)}` : '');
  }

  function posToggleAddon(id) {
    const index = _pos.selectedAddonIds.indexOf(Number(id));
    if (index < 0) {
      _pos.selectedAddonIds.push(Number(id));
      _pos.addonQuantities[id] = 1;
    } else {
      _pos.selectedAddonIds.splice(index, 1);
      delete _pos.addonQuantities[id];
    }
    renderAddonsList(_pos.addons);
    posRecalc();
    posUpdateStockEstimate();
  }

  function posToggleAddonAndRefocus(id) {
    posToggleAddon(id);
    document.querySelector(`[data-addon-select="${id}"]`)?.focus({
      preventScroll: true
    });
  }

  function posChangeAddonQtyAndRefocus(id, delta) {
    posChangeAddonQty(id, delta);
    document.querySelector(`[data-addon-qty-btn="${id}-${delta < 0 ? 'minus' : 'plus'}"]`)?.focus({
      preventScroll: true
    });
  }

  function posChangeAddonQty(id, delta) {
    _pos.addonQuantities[id] = Math.max(1, Math.min(20, Number(_pos.addonQuantities[id] || 1) + delta));
    renderAddonsList(_pos.addons);
    posRecalc();
    posUpdateStockEstimate();
  }

  function posCurrentProductQty() {
    return posProductQuantity(_pos.id) - Number(cart[_pos.editKey]?.qty || 0);
  }

  function posModalMaxQty() {
    return _pos.maxToAdd === null ? 99 : Math.max(0, Math.min(99, _pos.maxToAdd));
  }

  function posChangeQty(delta) {
    const input = document.getElementById('pm-qty');
    const max = posModalMaxQty();
    input.value = Math.max(1, Math.min(max || 1, (parseInt(input.value, 10) || 1) + delta));
    posRecalc();
  }

  function posCartLineKey(productId, size, sugar, addonLabels, notes) {
    const parts = [productId];
    if (size) parts.push(size);
    if (sugar) parts.push(sugar);
    if (addonLabels.length) parts.push(addonLabels.join(','));
    if (notes) parts.push(notes.toLocaleLowerCase());
    if (!size && !sugar && !addonLabels.length) parts.push('plain');
    return parts.join('|');
  }

  function posUniqueSplitLineKey(baseKey) {
    let candidate;
    do {
      _posSplitSequence++;
      candidate = `${baseKey}|split-${Date.now().toString(36)}-${_posSplitSequence}`;
    } while (Object.prototype.hasOwnProperty.call(cart, candidate));
    return candidate;
  }

  function posCurrentCartLineKey() {
    const sizeIndex = [...document.querySelectorAll('.pm-size-btn')].findIndex(button => button.classList.contains('active'));
    const size = _pos.hasSizes ? (POS_SIZES[sizeIndex]?.label ?? 'Medium') : null;
    const sugar = _pos.sweetnessPercent === null ? null : String(_pos.sweetnessPercent);
    const addonLabels = [];
    document.querySelectorAll('.pm-addon-cb:checked').forEach(checkbox => {
      const addon = _pos.addons.find(item => Number(item.id) === Number(checkbox.dataset.id));
      const quantity = Number(_pos.addonQuantities[checkbox.dataset.id] || 1);
      addonLabels.push(`${addon?.name || ''} ${quantity} ${addon?.measurement_unit || 'serving'}`);
    });
    const notes = document.getElementById('pm-notes').value.trim();
    return posCartLineKey(_pos.id, size, sugar, addonLabels, notes);
  }

  async function posUpdateStockEstimate() {
    const box = document.getElementById('pm-stock-info');
    const addButton = document.getElementById('pm-add-btn');
    if (!_pos.id || !box || !addButton) return;
    if (_pos.sweetnessLoading) {
      _pos.stockLoading = true;
      addButton.disabled = true;
      return;
    }
    if (_pos.sweetnessError) {
      _pos.stockLoading = false;
      addButton.disabled = true;
      box.style.display = '';
      box.textContent = 'Sweetness options could not be loaded. Close and reopen this item to try again.';
      return;
    }
    const requestId = ++_posStockRequest;
    _pos.stockRequest = requestId;
    _pos.stockLoading = true;
    _pos.stockEstimate = null;
    _pos.maxToAdd = null;
    box.style.display = '';
    box.style.background = 'var(--surface-raised)';
    box.style.color = 'var(--text-muted)';
    box.textContent = 'Checking available quantity…';
    addButton.disabled = true;
    const params = new URLSearchParams({
      product_id: _pos.id
    });
    if (_pos.hasSizes) {
      const sizeIdx = [...document.querySelectorAll('.pm-size-btn')].findIndex(button => button.classList.contains('active'));
      if (POS_SIZES[sizeIdx]?.label) params.set('size_label', POS_SIZES[sizeIdx].label);
    }
    if (_pos.sweetnessPercent !== null) params.set('sweetness_percent', String(_pos.sweetnessPercent));
    document.querySelectorAll('.pm-addon-cb:checked').forEach(cb => {
      params.append('addon_ids[]', cb.dataset.id);
      params.append(`addon_quantities[${cb.dataset.id}]`, _pos.addonQuantities[cb.dataset.id] || 1);
    });
    try {
      const response = await fetch(`${POS_APP_URL}/api/product-stock-estimate.php?${params.toString()}`);
      const result = await response.json();
      if (requestId !== _posStockRequest) return;
      if (!response.ok || !result.success) throw new Error(result.error || 'Stock estimate unavailable.');
      _pos.stockLoading = false;
      _pos.stockEstimate = result;
      if (!result.tracked) {
        box.style.display = 'none';
        _pos.maxToAdd = null;
      } else {
        const currentQty = posCurrentProductQty();
        _pos.maxToAdd = Math.max(0, Number(result.max_quantity || 0) - currentQty);
        Object.values(cart).filter(item => Number(item.productId) === Number(_pos.id)).forEach(item => {
          item.stockMax = Number(result.max_quantity || 0);
        });
        if (Object.keys(cart).length) renderCart();
        box.style.display = '';
        if (result.max_quantity < 1) {
          box.style.background = 'var(--status-cancelled-bg, #fce8e6)';
          box.style.color = 'var(--status-cancelled, #b42318)';
          box.textContent = 'Unavailable — estimated quantity: 0';
        } else if (result.low_stock) {
          box.style.background = 'var(--status-warning-bg, #fff4d6)';
          box.style.color = 'var(--status-warning, #8a5a00)';
          box.textContent = `Low stock — estimated quantity available: ${result.max_quantity}${currentQty ? ` total; ${_pos.maxToAdd} more can be added` : ''}`;
        } else {
          box.style.background = 'var(--surface-raised)';
          box.style.color = 'var(--text-muted)';
          box.textContent = `Estimated quantity available: ${result.max_quantity}${currentQty ? ` total; ${_pos.maxToAdd} more can be added` : ''}`;
        }
      }
      const input = document.getElementById('pm-qty');
      input.max = posModalMaxQty() || 1;
      input.value = Math.max(1, Math.min(parseInt(input.value, 10) || 1, posModalMaxQty() || 1));
      posRecalc();
    } catch (error) {
      if (requestId !== _posStockRequest) return;
      _pos.stockLoading = false;
      _pos.maxToAdd = 0;
      box.style.display = '';
      box.style.background = 'var(--status-cancelled-bg, #fce8e6)';
      box.style.color = 'var(--status-cancelled, #b42318)';
      box.textContent = error.message;
      posRecalc();
    }
  }

  function closePosModal() {
    _posStockRequest++;
    _posModalRequest++;
    _posSweetnessRequest++;
    document.getElementById('pos-modal').classList.remove('open');
    document.body.style.overflow = '';
  }
  document.getElementById('pos-modal').addEventListener('click', function(e) {
    if (e.target === this) closePosModal();
  });

  function posRecalc() {
    const sizeIdx = [...document.querySelectorAll('.pm-size-btn')].findIndex(b => b.classList.contains('active'));
    const sizeAdj = _pos.hasSizes ? (POS_SIZES[sizeIdx]?.adj ?? 0) : 0;
    document.querySelectorAll('.pm-size-btn').forEach((button, index) => {
      const priceLabel = button.querySelector('.pm-size-adj');
      if (priceLabel) priceLabel.textContent = '\u20b1' + (_pos.basePrice + (POS_SIZES[index]?.adj ?? 0)).toFixed(2);
    });
    let addonTotal = 0;
    if (_pos.hasAddons && _pos.addons.length > 0)
      document.querySelectorAll('.pm-addon-cb:checked').forEach(cb => {
        const addon = _pos.addons.find(a => Number(a.id) === Number(cb.dataset.id));
        addonTotal += Number(addon?.price || 0) * Number(_pos.addonQuantities[cb.dataset.id] || 1);
      });
    const unitPrice = _pos.basePrice + sizeAdj + addonTotal;
    const qtyInput = document.getElementById('pm-qty');
    const qty = Math.max(1, Math.min(posModalMaxQty() || 1, parseInt(qtyInput.value) || 1));
    qtyInput.value = qty;
    qtyInput.max = posModalMaxQty() || 1;
    document.getElementById('pm-unit').textContent = '₱' + unitPrice.toFixed(2);
    document.getElementById('pm-total').textContent = '₱' + (unitPrice * qty).toFixed(2);
    document.getElementById('pm-qty-plus').disabled = _pos.stockLoading || qty >= posModalMaxQty();
    document.getElementById('pm-qty-minus').disabled = qty <= 1;
    const cannotAdd = _pos.stockLoading || _pos.sweetnessLoading || _pos.sweetnessError || _pos.maxToAdd === 0 || qty > posModalMaxQty();
    document.getElementById('pm-add-btn').disabled = cannotAdd;
    document.getElementById('pm-add-another-btn').disabled = cannotAdd;
    const splitButton = document.getElementById('pm-split-btn');
    const originalLine = _pos.editKey ? cart[_pos.editKey] : null;
    const primaryLabel = document.getElementById('pm-add-label');
    const originalBaseKey = originalLine?.lineBaseKey || _pos.editKey;
    const willAutoSplit = !!originalLine && qty < Number(originalLine.qty) && posCurrentCartLineKey() !== originalBaseKey;
    if (primaryLabel && _pos.editKey) {
      primaryLabel.textContent = willAutoSplit ? `Split ${qty} from ${originalLine.qty}` : 'Save Changes';
    }
    if (splitButton && !splitButton.hidden) {
      splitButton.disabled = cannotAdd || !originalLine || qty >= Number(originalLine.qty) || qty > posModalMaxQty();
      splitButton.textContent = `Split ${qty} drink${qty === 1 ? '' : 's'} into separate line`;
      splitButton.title = originalLine && qty >= Number(originalLine.qty) ?
        'Set a quantity smaller than the existing line to split off part of it.' :
        '';
    }
  }

  function posAddToCart(splitSelectedQuantity = false, addAnother = false) {
    const sizeIdx = [...document.querySelectorAll('.pm-size-btn')].findIndex(b => b.classList.contains('active'));
    const size = _pos.hasSizes ? (POS_SIZES[sizeIdx]?.label ?? null) : null;
    const sizeAdj = _pos.hasSizes ? (POS_SIZES[sizeIdx]?.adj ?? 0) : 0;
    const sweetnessPercent = _pos.sweetnessPercent;
    const sugar = _pos.sweetnessOptions.find(option => Number(option.percent) === Number(sweetnessPercent))?.label || null;
    const qty = Math.max(1, parseInt(document.getElementById('pm-qty').value) || 1);
    if (_pos.stockLoading || _pos.sweetnessLoading || _pos.sweetnessError || _pos.maxToAdd === 0 || (_pos.maxToAdd !== null && qty > _pos.maxToAdd)) return;
    const originalLine = _pos.editKey ? cart[_pos.editKey] : null;
    if (splitSelectedQuantity && (!originalLine || qty >= Number(originalLine.qty))) return;
    const notes = document.getElementById('pm-notes').value.trim();

    const chosenAddons = [];
    const chosenAddonIds = [];
    const addonDetails = [];
    let addonTotal = 0;
    let invalidAddonPrice = false;
    if (_pos.hasAddons && _pos.addons.length > 0) {
      document.querySelectorAll('.pm-addon-cb:checked').forEach(cb => {
        const addon = _pos.addons.find(a => Number(a.id) === Number(cb.dataset.id));
        const addonQty = Number(_pos.addonQuantities[cb.dataset.id] || 1);
        const addonPrice = Number(addon?.price);
        if (!addon || !Number.isFinite(addonPrice) || addonPrice < 0) {
          invalidAddonPrice = true;
          return;
        }
        chosenAddons.push(`${addon?.name || ''} ${addonQty} ${addon?.measurement_unit || 'serving'}`);
        chosenAddonIds.push(parseInt(cb.dataset.id, 10));
        addonDetails.push({
          name: addon.name,
          measurementAmount: Number(addon.default_quantity || 1) * addonQty,
          unit: addon.measurement_unit || 'serving'
        });
        addonTotal += addonPrice * addonQty;
      });
    }
    if (invalidAddonPrice) {
      if (typeof window.showToast === 'function') showToast('warning', 'A selected add-on price is unavailable. Remove it and try again.');
      return;
    }

    const finalPrice = _pos.basePrice + sizeAdj + addonTotal;
    const key = posCartLineKey(_pos.id, size, sweetnessPercent === null ? null : String(sweetnessPercent), chosenAddons, notes);
    const originalBaseKey = originalLine?.lineBaseKey || _pos.editKey;
    const shouldSplit = splitSelectedQuantity || (!!originalLine && qty < Number(originalLine.qty) && key !== originalBaseKey);
    if (shouldSplit && (!originalLine || qty >= Number(originalLine.qty))) return;
    const targetKey = shouldSplit ? posUniqueSplitLineKey(key) : key;

    const noteParts = [];
    if (size) noteParts.push(size);
    if (sugar) noteParts.push(sugar);
    if (notes) noteParts.push('"' + notes + '"');
    const note = noteParts.join(' · ');

    const updatedItem = {
      productId: _pos.id,
      name: _pos.name,
      price: finalPrice,
      note,
      customNote: notes,
      size,
      sugar,
      sweetness_percent: sweetnessPercent,
      addonIds: chosenAddonIds,
      addonQuantities: {
        ..._pos.addonQuantities
      },
      addonDetails,
      lineBaseKey: key,
      stockMax: _pos.stockEstimate?.tracked ? Number(_pos.stockEstimate.max_quantity) : null,
      qty
    };
    if (shouldSplit) {
      originalLine.qty -= qty;
      cart[targetKey] = updatedItem;
      if (typeof window.showToast === 'function') {
        showToast('success', `${qty} drink${qty === 1 ? '' : 's'} split into a separate cart line. ${originalLine.qty} remain with the previous options.`);
      }
    } else if (_pos.editKey) {
      if (!cart[_pos.editKey]) {
        if (typeof window.showToast === 'function') showToast('warning', 'This cart item is no longer available to edit.');
        closePosModal();
        return;
      }
      delete cart[_pos.editKey];
      if (cart[key]) cart[key].qty += qty;
      else cart[key] = updatedItem;
    } else if (cart[key]) {
      cart[key].qty += qty;
    } else {
      cart[key] = updatedItem;
    }

    const nextCombination = addAnother && !_pos.editKey ? {
      id: _pos.id,
      name: _pos.name,
      basePrice: _pos.basePrice,
      imgPath: _pos.imgPath,
      hasSizes: _pos.hasSizes,
      hasSugar: _pos.hasSugar,
      hasAddons: _pos.hasAddons
    } : null;
    const card = document.getElementById('pcard-' + _pos.id);
    if (card) {
      card.style.transition = 'transform 0.12s';
      card.style.transform = 'scale(0.94)';
      setTimeout(() => {
        card.style.transform = '';
      }, 120);
    }

    renderCart();
    closePosModal();
    if (nextCombination) {
      if (typeof window.showToast === 'function') showToast('success', 'Added. Choose options for the next group.');
      openPosModal(nextCombination.id, nextCombination.name, nextCombination.basePrice, nextCombination.imgPath, nextCombination.hasSizes, nextCombination.hasSugar, nextCombination.hasAddons);
    }
  }
</script>

<?php layoutFooter(); ?>