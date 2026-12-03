<?php
// ============================================================
// includes/cart-drawer.php
//
// Shared cart sidebar + toast stack + order-confirmation modal,
// for any logged-in customer page (orders.php, account.php).
// Pairs with assets/css/cart-drawer.css and assets/js/cart-drawer.js.
//
// Requires: APP_URL constant available. Does NOT render the
// guest/signed-out state — only include this on pages that
// already gate access with requireRole(ROLE_STUDENT, ROLE_FACULTY).
// ============================================================
?>
<div class="toast-stack" id="toastStack" aria-live="polite"></div>

<div class="modal-overlay" id="actionConfirmModal" hidden>
  <div class="modal-box" role="alertdialog" aria-modal="true" aria-labelledby="actionConfirmHeading" aria-describedby="actionConfirmMessage">
    <button class="modal-close" type="button" onclick="closeActionConfirmation()" aria-label="Close">&times;</button>
    <div class="confirm-heading" id="actionConfirmHeading">Confirm action</div>
    <p class="confirm-subheading" id="actionConfirmMessage"></p>
    <div class="confirm-actions">
      <button class="btn btn-ghost" type="button" id="actionCancelButton">Cancel</button>
      <button class="btn btn-danger" type="button" id="actionConfirmButton">Confirm</button>
    </div>
  </div>
</div>

<div class="overlay-scrim" id="scrim" onclick="closeCart()"></div>

<aside class="cart-sidebar" id="cartSidebar">
  <div class="cart-sidebar-header">
    <strong>Your Order</strong>
    <button class="modal-close" style="position:static" onclick="closeCart()">&times;</button>
  </div>
  <div class="cart-sidebar-body" id="cartBody"><!-- rendered by JS --></div>
  <div class="cart-sidebar-footer" id="cartFooter">
    <div class="field-label">Pickup Time</div>
    <select class="field-select" id="pickupTime">
      <option value="">Loading available times...</option>
    </select>
    <p id="pickupSlotMessage" class="cart-hint" role="status" style="font-size:12px;color:var(--text-muted);margin:6px 0 0"></p>
    <input class="field-input" id="cartNotes" placeholder="Notes (optional)" style="margin-top:10px">
    <?php if (currentRole() === ROLE_FACULTY): ?>
      <label class="field-label" for="deliveryLocation" style="display:block;margin-top:10px">Delivery location <span aria-hidden="true">*</span></label>
      <input class="field-input" id="deliveryLocation" maxlength="255" placeholder="Building, office, or room" required>
    <?php endif; ?>

    <div class="cart-total-row" style="margin-top:16px">
      <span>Total</span><span id="cartTotal">₱0.00</span>
    </div>
    <button class="btn btn-primary" id="proceedPaymentButton" style="width:100%" onclick="proceedToPayment()" disabled>Proceed to payment</button>
  </div>
</aside>

<div class="modal-overlay" id="paymentModal" hidden>
  <div class="modal-box payment-modal" role="dialog" aria-modal="true" aria-labelledby="paymentHeading">
    <button class="modal-close" onclick="closePaymentModal()" aria-label="Close">&times;</button>
    <div class="confirm-heading" id="paymentHeading">Pay with GCash</div>
    <p class="confirm-subheading">Send the exact amount below, then upload your successful transaction receipt. The cashier will verify it before preparing your order.</p>
    <div class="payment-receipt-reminder" id="paymentReceiptReminder" role="note">
      <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
      <div><strong>Save your GCash receipt</strong><span>After payment succeeds, take a screenshot or download the receipt in GCash. Keep it on your device so you can upload it below.</span></div>
    </div>
    <?php $gcashQrKeyForCart = trim((string) getSetting('gcash_qr_key', ''));
    if ($gcashQrKeyForCart !== ''): ?><div id="gcashQrPayment" class="gcash-qr-payment"><img src="<?= APP_URL ?>/api/gcash-qr.php?v=<?= e(rawurlencode($gcashQrKeyForCart)) ?>" alt="Kapehan ni Amang GCash merchant QR">
        <div class="gcash-qr-actions"><a href="<?= APP_URL ?>/api/gcash-qr.php?download=1&amp;v=<?= e(rawurlencode($gcashQrKeyForCart)) ?>" download="kapehan-gcash-qr.png" class="btn btn-outline"><i class="fa-solid fa-download"></i> Download QR</a><span>Pay by scanning this code. If you’re using one phone, download it and open it in your payment app if it supports QR images.</span></div>
      </div><?php else: ?><p class="confirm-subheading">No QR is set yet. Send the payment to the GCash number shown below.</p><?php endif; ?>
    <div class="confirm-details">
      <div class="confirm-row"><span>Account name</span><strong id="gcashPaymentName" style="text-align:right;overflow-wrap:anywhere"><?= e(gcashPaymentName() ?: 'Name not configured') ?></strong></div>
      <div class="confirm-row"><span>GCash number</span><strong id="gcashPaymentNumber" style="text-align:right;overflow-wrap:anywhere"><?= e(gcashPaymentNumber() ?: 'Number not configured') ?></strong></div>
      <div class="confirm-row total"><span>Amount</span><span id="paymentAmount"></span></div>
    </div>
    <?php if (gcashPaymentNumber() === '' || gcashPaymentName() === ''): ?>
      <p class="cart-hint" style="color:var(--danger-color,#b42318);font-size:13px">The shop's GCash recipient name and number need to be set by an admin (Admin &rarr; Settings) before customers can pay.</p>
    <?php endif; ?>
    <script>
      window.PAYMONGO_ENABLED = <?= paymongoEnabled() ? 'true' : 'false' ?>;
    </script>
    <label class="field-label" for="paymentProofFile">Payment receipt screenshot</label>
    <input class="field-input" id="paymentProofFile" type="file" accept="image/jpeg,image/png,image/webp">
    <small id="paymentProofHint" class="cart-hint" style="display:block;margin-top:6px">After paying, upload the full successful-payment receipt here. This is different from the shop QR above. The system reads the reference number from your receipt; the cashier still verifies the payment.</small>
    <div id="paymentProofPreviewWrap" hidden style="margin-top:10px"><img id="paymentProofPreview" alt="Preview of uploaded GCash transaction screenshot" style="display:block;width:min(100%,360px);max-height:280px;object-fit:contain;margin:auto;border:1px solid var(--border-color);border-radius:10px">
      <div id="paymentProofOcrStatus" class="cart-hint" role="status" style="margin-top:6px;text-align:center"></div>
    </div>
    <div class="confirm-actions payment-actions" style="margin-top:18px">
      <button class="btn btn-ghost" onclick="closePaymentModal()">Back to cart</button>
      <button class="btn btn-primary" id="submitPaymentButton" onclick="submitOrder()" <?= gcashPaymentNumber() !== '' && gcashPaymentName() !== '' ? '' : 'disabled' ?>>Submit order</button>
    </div>
  </div>
</div>

<div class="modal-overlay" id="confirmModal" hidden>
  <div class="modal-box" role="alertdialog" aria-labelledby="confirmHeading">
    <button class="modal-close" onclick="closeConfirmModal()" aria-label="Close">&times;</button>
    <div class="confirm-icon"><i class="fa-solid fa-check"></i></div>
    <div class="confirm-heading" id="confirmHeading">Order placed!</div>
    <div class="confirm-subheading">Show your order QR at the counter to claim it.</div>
    <div class="confirm-details">
      <div class="confirm-row"><span>Order number</span><span id="confOrderNo"></span></div>
      <div class="confirm-row"><span>Pickup</span><span id="confPickup"></span></div>
      <div class="confirm-row"><span>Payment</span><span id="confPayment"></span></div>
      <div class="confirm-row total"><span>Total</span><span id="confTotal"></span></div>
    </div>
    <div class="confirm-actions">
      <button class="btn btn-primary" onclick="window.location.href=APP_URL+'/orders.php'">Track My Order</button>
      <button class="btn btn-ghost" onclick="closeConfirmModal()">Continue Browsing</button>
    </div>
  </div>
</div>