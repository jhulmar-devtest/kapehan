<?php
require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../includes/loyalty.php';
require_once __DIR__ . '/../includes/paymongo.php';
requireRole(ROLE_STUDENT, ROLE_FACULTY);

$db = Database::getInstance();
$role = currentRole();
$loyaltyReady = loyaltyLedgerAvailable($db);
$loyaltyRules = loyaltyRules($db);
$loyaltyProductRewards = $loyaltyReady ? loyaltyProductRewards($db) : [];
$loyaltyBalance = loyaltyPointsBalance($db, $role, (int) currentUserId());
$storeOpen = getSetting('store_open_time', '07:00');
$storeClose = getSetting('store_close_time', '20:00');
$onlineOrderingOpen = onlineOrderingEnabled();
$asapQuantityLimit = asapOrderQuantityLimit();
$gcashQrKeyForCheckout = trim((string) getSetting('gcash_qr_key', ''));
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= csrfToken() ?>">
  <title>Checkout — <?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;0,9..40,800&family=Instrument+Serif:ital@0;1&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/../assets/css/variables.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/../assets/css/components.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/../assets/css/cart-drawer.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/cart-drawer.css') ?>">
  <link rel="stylesheet" href="<?= APP_URL ?>/../assets/css/checkout.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/checkout.css') ?>">
</head>

<body class="checkout-page">
  <div class="toast-stack" id="toastStack" aria-live="polite"></div>
  <header class="checkout-header">
    <div class="checkout-header-inner">
      <a class="checkout-brand" href="<?= APP_URL ?>/menu.php">
        <img src="<?= APP_URL ?>/../assets/images/logo.png" alt="<?= APP_NAME ?>" onerror="this.style.display='none'">
        <span class="checkout-brand-copy"><strong><?= APP_NAME ?></strong><small>EARIST Cavite Campus</small></span>
      </a>
      <div class="checkout-header-actions">
        <a class="checkout-back-link" href="<?= APP_URL ?>/menu.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to menu</a>
      </div>
    </div>
  </header>
  <main class="checkout-main">
    <div class="checkout-heading">
      <div class="checkout-eyebrow"><i class="fa-solid fa-mug-hot" aria-hidden="true"></i> Freshly made for you</div>
      <h1>Your next coffee break <em>starts here.</em></h1>
      <p>Take a final look at your order, then choose when you’d like to pick it up.</p>
      <div class="checkout-progress" aria-label="Checkout progress">
        <div class="checkout-progress-step is-active" id="checkoutProgressOrder" aria-current="step"><span>01</span><strong>Your order</strong></div>
        <span class="checkout-progress-rule" aria-hidden="true"></span>
        <div class="checkout-progress-step" id="checkoutProgressPayment"><span>02</span><strong>Payment</strong></div>
      </div>
    </div>
    <div class="checkout-layout">
      <section class="checkout-card checkout-items-card" id="cartSidebar" aria-labelledby="checkoutItemsHeading">
        <div class="checkout-card-heading">
          <div><span class="checkout-step">1</span>
            <h2 id="checkoutItemsHeading">Your order</h2>
          </div><a href="<?= APP_URL ?>/menu.php">Add more items</a>
        </div>
        <div class="cart-sidebar-body checkout-cart-body" id="cartBody"></div>
        <div class="checkout-options">
          <label class="field-label" for="pickupTime">Pickup time</label>
          <select class="field-select" id="pickupTime">
            <option value="">Loading available times...</option>
          </select>
          <p id="pickupSlotMessage" class="cart-hint checkout-hint" role="status"></p>
          <label class="field-label" for="cartNotes">Order note <span class="checkout-optional">Optional</span></label>
          <input class="field-input" id="cartNotes" maxlength="500" placeholder="Anything the café should know?">
          <?php if ($role === ROLE_FACULTY): ?>
            <label class="field-label" for="deliveryLocation">Delivery location <span aria-hidden="true">*</span></label>
            <input class="field-input" id="deliveryLocation" maxlength="255" placeholder="Building, office, or room" required>
          <?php endif; ?>
          <div class="loyalty-cart checkout-loyalty" id="loyaltyCart">
            <div class="loyalty-cart-head"><i class="fa-solid fa-star" aria-hidden="true"></i><strong>Your points</strong><span class="loyalty-cart-balance" id="loyaltyCartBalance"><?= number_format($loyaltyBalance) ?> pts</span></div>
            <div class="loyalty-reward-list" id="loyaltyRewardList"></div>
            <p class="cart-hint" id="loyaltyCartHint"><?= $loyaltyReady ? 'Use points for a general order discount or choose a reward drink.' : 'Points will be available after the loyalty database migration is applied.' ?></p>
            <input type="checkbox" id="redeemLoyaltyCheckbox" hidden tabindex="-1" aria-hidden="true">
            <input type="checkbox" id="redeemLoyaltyGeneralCheckbox" hidden tabindex="-1" aria-hidden="true">
            <select id="loyaltyRewardProduct" hidden tabindex="-1" aria-hidden="true">
              <option value=""></option>
            </select>
          </div>
        </div>
        <div class="checkout-summary" id="cartFooter">
          <div class="cart-total-row loyalty-subtotal-row" id="cartSubtotalRow"><span>Subtotal</span><span id="cartSubtotal">₱0.00</span></div>
          <div class="cart-total-row loyalty-discount-row" id="cartLoyaltyDiscountRow" hidden><span>Points discount</span><span id="cartLoyaltyDiscount">−₱0.00</span></div>
          <div class="cart-total-row checkout-total"><span>Total</span><span id="cartTotal">₱0.00</span></div>
          <p id="checkoutHint" class="cart-checkout-hint" role="status" hidden></p>
          <button class="btn btn-primary" id="proceedPaymentButton" type="button" onclick="proceedToPayment()" disabled>Continue to payment</button>
          <p class="checkout-hours">Today’s shop hours <?= e(date('g:i A', strtotime($storeOpen))) ?>–<?= e(date('g:i A', strtotime($storeClose))) ?></p>
        </div>
      </section>
      <aside class="checkout-aside">
        <div class="checkout-card checkout-security-card"><span class="checkout-aside-icon"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></span>
          <h2>Secure checkout</h2>
          <p>Online orders are paid by GCash. Your order is sent to the café after payment is completed.</p>
        </div>
        <div class="checkout-card checkout-help-card"><strong>Need to change an item?</strong>
          <p>Use the edit button beside any item, or return to the menu to add another drink.</p><a href="<?= APP_URL ?>/menu.php">Return to menu <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
        </div>
      </aside>
    </div>
    <section class="checkout-card checkout-payment-step" id="paymentModal" hidden aria-labelledby="paymentHeading">
      <div class="checkout-card-heading">
        <div><span class="checkout-step">2</span>
          <h2 id="paymentHeading">Pay with GCash</h2>
        </div><button class="checkout-text-button" type="button" onclick="closePaymentModal()">Back to order</button>
      </div>
      <p class="confirm-subheading">Send the exact amount below, then upload your successful transaction receipt. The cashier will verify it before preparing your order.</p>
      <div class="payment-receipt-reminder" id="paymentReceiptReminder" role="note">
        <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
        <div><strong>Save your GCash receipt</strong><span>After payment succeeds, take a screenshot or download the receipt in GCash. Keep it on your device so you can upload it below.</span></div>
      </div>
      <?php if ($gcashQrKeyForCheckout !== ''): ?><div id="gcashQrPayment" class="gcash-qr-payment"><img src="<?= APP_URL ?>/api/gcash-qr.php?v=<?= e(rawurlencode($gcashQrKeyForCheckout)) ?>" alt="Kapehan ni Amang GCash merchant QR">
          <div class="gcash-qr-actions"><a href="<?= APP_URL ?>/api/gcash-qr.php?download=1&amp;v=<?= e(rawurlencode($gcashQrKeyForCheckout)) ?>" download="kapehan-gcash-qr.png" class="btn btn-outline"><i class="fa-solid fa-download"></i> Download QR</a><span>Pay by scanning this code. If you’re using one phone, download it and open it in your payment app if it supports QR images.</span></div>
        </div><?php else: ?><p class="confirm-subheading">No QR is set yet. Send the payment to the GCash number shown below.</p><?php endif; ?>
      <div class="confirm-details">
        <div class="confirm-row"><span>Account name</span><strong id="gcashPaymentName"><?= e(gcashPaymentName() ?: 'Name not configured') ?></strong></div>
        <div class="confirm-row"><span>GCash number</span><strong id="gcashPaymentNumber"><?= e(gcashPaymentNumber() ?: 'Number not configured') ?></strong></div>
        <div class="confirm-row total"><span>Amount</span><span id="paymentAmount"></span></div>
        <div class="confirm-row" id="paymentLoyaltyRow" hidden><span>Points discount</span><span id="paymentLoyaltyDiscount"></span></div>
      </div>
      <?php if (gcashPaymentNumber() === '' || gcashPaymentName() === ''): ?><p class="cart-hint checkout-payment-warning">The shop's GCash recipient name and number need to be set by an admin before customers can pay.</p><?php endif; ?>
      <label class="field-label" for="paymentProofFile">Payment receipt screenshot</label><input class="field-input" id="paymentProofFile" type="file" accept="image/jpeg,image/png,image/webp">
      <small id="paymentProofHint" class="cart-hint checkout-proof-hint">After paying, upload the full successful-payment receipt. The system reads its reference number; the cashier still verifies the payment.</small>
      <div id="paymentProofPreviewWrap" hidden class="checkout-proof-preview"><img id="paymentProofPreview" alt="Preview of uploaded GCash transaction screenshot">
        <div id="paymentProofOcrStatus" class="cart-hint" role="status"></div>
      </div>
      <div class="checkout-payment-actions"><button class="btn btn-primary" id="submitPaymentButton" type="button" onclick="submitOrder()" <?= gcashPaymentNumber() !== '' && gcashPaymentName() !== '' ? '' : 'disabled' ?>>Submit order</button></div>
    </section>
  </main>
  <div class="modal-overlay" id="actionConfirmModal" hidden>
    <div class="modal-box" role="alertdialog" aria-modal="true" aria-labelledby="actionConfirmHeading" aria-describedby="actionConfirmMessage"><button class="modal-close" type="button" onclick="closeActionConfirmation()" aria-label="Close">&times;</button>
      <div class="confirm-heading" id="actionConfirmHeading">Confirm action</div>
      <p class="confirm-subheading" id="actionConfirmMessage"></p>
      <div class="confirm-actions"><button class="btn btn-ghost" type="button" id="actionCancelButton">Cancel</button><button class="btn btn-danger" type="button" id="actionConfirmButton">Confirm</button></div>
    </div>
  </div>
  <div class="modal-overlay" id="confirmModal" hidden>
    <div class="modal-box" role="alertdialog" aria-labelledby="confirmHeading"><button class="modal-close" onclick="closeConfirmModal()" aria-label="Close">&times;</button>
      <div class="confirm-icon"><i class="fa-solid fa-check"></i></div>
      <div class="confirm-heading" id="confirmHeading">Order placed!</div>
      <div class="confirm-subheading" id="confirmSubheading">Show your order QR at the counter to claim it.</div>
      <div class="confirm-details">
        <div class="confirm-row"><span>Order number</span><span id="confOrderNo"></span></div>
        <div class="confirm-row"><span>Pickup</span><span id="confPickup"></span></div>
        <div class="confirm-row"><span>Payment</span><span id="confPayment"></span></div>
        <div class="confirm-row" id="confPointsRedeemedRow" hidden><span>Points redeemed</span><span id="confPointsRedeemed"></span></div>
        <div class="confirm-row" id="confPointsEarnedRow" hidden><span>Points after pickup</span><span id="confPointsEarned"></span></div>
        <div class="confirm-row total"><span>Total</span><span id="confTotal"></span></div>
      </div>
      <div class="confirm-actions"><button class="btn btn-primary" onclick="window.location.href=APP_URL+'/orders.php'">Track My Order</button><button class="btn btn-ghost" onclick="window.location.href=APP_URL+'/menu.php'">Continue Browsing</button></div>
    </div>
  </div>
  <script>
    const APP_URL = <?= json_encode(APP_URL) ?>;
    const CSRF_TOKEN = <?= json_encode(csrfToken()) ?>;
    window.CHECKOUT_PAGE = true;
    window.editCartItem = function(lineId) {
      window.location.assign(APP_URL + '/menu.php?edit_line=' + encodeURIComponent(lineId) + '&return_to=checkout');
    };
    window.ONLINE_ORDERING_ENABLED = <?= $onlineOrderingOpen ? 'true' : 'false' ?>;
    window.ASAP_ORDER_QUANTITY_LIMIT = <?= (int) $asapQuantityLimit ?>;
    window.LOYALTY_BALANCE = <?= (int) $loyaltyBalance ?>;
    window.LOYALTY_PRODUCT_REWARDS = <?= json_encode($loyaltyProductRewards, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    window.LOYALTY_REDEMPTION_RULES = <?= json_encode(['points_step' => (int) $loyaltyRules['redemption_points_step'], 'discount_amount' => (float) $loyaltyRules['redemption_discount_amount']]) ?>;
    window.LOYALTY_READY = <?= $loyaltyReady ? 'true' : 'false' ?>;
    window.PAYMONGO_ENABLED = <?= paymongoEnabled() ? 'true' : 'false' ?>;
    window.GCASH_REF_DIGITS = <?= (int) GCASH_REF_DIGITS ?>;
  </script>
  <script src="<?= APP_URL ?>/../assets/js/cart-drawer.js?v=<?= (int) filemtime(__DIR__ . '/../assets/js/cart-drawer.js') ?>"></script>
</body>

</html>