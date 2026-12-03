<?php
// ============================================================
// public/payment-return.php
//
// Customer order confirmation page for manual GCash and loyalty-paid orders.
// ============================================================

require_once __DIR__ . '/../config/init.php';
requireRole(ROLE_STUDENT, ROLE_FACULTY);

$db       = Database::getInstance();
$role     = currentRole();
$userId   = (int) currentUserId();
$fkColumn = $role === ROLE_STUDENT ? 'student_id' : 'faculty_id';

$orderNo = sanitizeString($_GET['order'] ?? $_POST['order'] ?? '', 20);

$loadOrder = function () use ($db, $fkColumn, $orderNo, $userId) {
  $stmt = $db->prepare(
    "SELECT o.id, o.order_number, o.status, o.total_amount, o.pickup_date, o.pickup_time,
            p.payment_status, p.payment_method, p.amount_paid, p.gateway
       FROM orders o LEFT JOIN payments p ON p.order_id = o.id
      WHERE o.order_number = ? AND o.{$fkColumn} = ? LIMIT 1"
  );
  $stmt->execute([$orderNo, $userId]);
  return $stmt->fetch(PDO::FETCH_ASSOC);
};

$order = $loadOrder();
if (!$order) redirect(APP_URL . '/orders.php');

$cancelled = $order['status'] === STATUS_CANCELLED;
$paymentConfirmed = ($order['payment_status'] ?? '') === PAY_STATUS_PAID;
$paidAmount = (float) ($order['amount_paid'] ?? 0);
$pickupDateLabel = $order['pickup_date'] ? date('D, M j', strtotime((string) $order['pickup_date'])) : 'To be confirmed';
$pickupTime = (string) ($order['pickup_time'] ?? '');
$pickupTimeLabel = strtoupper($pickupTime) === 'ASAP'
  ? 'ASAP'
  : ($pickupTime !== '' ? date('g:i A', strtotime($pickupTime)) : 'To be confirmed');
$paymentLabel = $paymentConfirmed
  ? ($paidAmount <= 0 ? 'Paid with loyalty points' : 'Payment verified')
  : (($order['gateway'] ?? '') === 'paymongo' ? 'Legacy online payment needs review' : 'Awaiting cashier verification');
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Order confirmation · <?= e(APP_NAME) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700;9..40,800&family=Instrument+Serif:ital@0;1&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="<?= e(APP_URL) ?>/../assets/css/variables.css">
  <link rel="stylesheet" href="<?= e(APP_URL) ?>/../assets/css/components.css">
  <link rel="stylesheet" href="<?= e(APP_URL) ?>/../assets/css/checkout.css">
  <style>
    .order-confirmation {
      width: min(100%, 660px);
      margin: 34px auto 0;
    }

    .order-confirmation-card {
      padding: clamp(24px, 6vw, 42px);
      text-align: center;
    }

    .order-confirmation-icon {
      display: grid;
      place-items: center;
      width: 64px;
      height: 64px;
      margin: 0 auto 17px;
      border-radius: 50%;
      color: var(--status-ready, #278558);
      background: var(--status-ready-bg, #e8f5ed);
      font-size: 27px;
    }

    .order-confirmation-icon.is-cancelled {
      color: var(--color-danger, #b42318);
      background: var(--color-danger-bg, #fff0ed);
    }

    .order-confirmation-eyebrow {
      color: var(--primary-color);
      font-size: 11px;
      font-weight: 800;
      letter-spacing: .12em;
      text-transform: uppercase;
    }

    .order-confirmation h1 {
      margin: 7px 0 8px;
      font-family: "Instrument Serif", serif;
      font-size: clamp(34px, 7vw, 48px);
      font-weight: 400;
    }

    .order-confirmation-lead {
      max-width: 48ch;
      margin: 0 auto 22px;
      color: var(--text-muted);
      line-height: 1.6;
    }

    .order-confirmation-summary {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 12px;
      margin: 22px 0;
      padding: 17px;
      border: 1px solid var(--border-color);
      border-radius: var(--radius-md);
      background: var(--surface-raised);
      text-align: left;
    }

    .order-confirmation-summary div {
      min-width: 0;
    }

    .order-confirmation-summary dt {
      margin-bottom: 5px;
      color: var(--text-muted);
      font-size: 11px;
    }

    .order-confirmation-summary dd {
      margin: 0;
      color: var(--text-primary);
      font-size: 14px;
      font-weight: 800;
      overflow-wrap: anywhere;
    }

    .order-confirmation-summary .order-confirmation-total {
      grid-column: 1/-1;
      padding-top: 12px;
      border-top: 1px solid var(--border-color);
    }

    .order-confirmation-note {
      display: flex;
      gap: 11px;
      padding: 14px 16px;
      border: 1px solid var(--color-warning-border);
      border-radius: var(--radius-md);
      background: var(--color-warning-bg);
      color: var(--color-warning);
      text-align: left;
    }

    .order-confirmation-note[hidden] {
      display: none;
    }

    .order-confirmation-note.is-success {
      border-color: var(--color-success-border, var(--border-color));
      background: var(--color-success-bg, var(--surface-raised));
      color: var(--status-ready, #278558);
    }

    .order-confirmation-note i {
      flex: 0 0 auto;
      margin-top: 2px;
    }

    .order-confirmation-note span {
      font-size: 12px;
      line-height: 1.5;
    }

    .order-confirmation-actions {
      display: flex;
      justify-content: center;
      flex-wrap: wrap;
      gap: 10px;
      margin-top: 22px;
    }

    @media(max-width:480px) {
      .order-confirmation {
        margin-top: 12px;
      }

      .order-confirmation-summary {
        grid-template-columns: 1fr;
      }

      .order-confirmation-summary .order-confirmation-total {
        grid-column: auto;
      }

      .order-confirmation-actions>* {
        width: 100%;
      }
    }
  </style>
</head>

<body class="checkout-page">
  <header class="checkout-header">
    <div class="checkout-header-inner">
      <a class="checkout-brand" href="<?= e(APP_URL) ?>/menu.php"><img src="<?= e(APP_URL) ?>/../assets/images/logo.png" alt="<?= e(APP_NAME) ?>"><span class="checkout-brand-copy"><strong><?= e(APP_NAME) ?></strong><small>EARIST Cavite Campus</small></span></a>
      <div class="checkout-header-actions"><a class="checkout-back-link" href="<?= e(APP_URL) ?>/orders.php">My Orders</a></div>
    </div>
  </header>
  <main class="checkout-main">
    <section class="checkout-card order-confirmation order-confirmation-card" aria-labelledby="confirmationTitle">
      <div class="order-confirmation-icon <?= $cancelled ? 'is-cancelled' : '' ?>"><i class="fa-solid <?= $cancelled ? 'fa-xmark' : 'fa-check' ?>" aria-hidden="true"></i></div>
      <div class="order-confirmation-eyebrow"><?= $cancelled ? 'Order update' : 'Order confirmation' ?></div>
      <h1 id="confirmationTitle"><?= $cancelled ? 'Order cancelled' : 'Your order is placed!' ?></h1>
      <p class="order-confirmation-lead"><?= $cancelled ? 'This order was cancelled. If you already paid, please contact the cashier and share your order number.' : 'Your order has been sent to the café. You can follow its progress in My Orders.' ?></p>
      <dl class="order-confirmation-summary">
        <div>
          <dt>Order number</dt>
          <dd><?= e($order['order_number']) ?></dd>
        </div>
        <div>
          <dt>Payment</dt>
          <dd id="confirmationPaymentStatus" data-order-id="<?= (int) $order['id'] ?>"><?= e($cancelled ? 'Cancelled' : $paymentLabel) ?></dd>
        </div>
        <div>
          <dt>Pickup date</dt>
          <dd><?= e($pickupDateLabel) ?></dd>
        </div>
        <div>
          <dt>Pickup time</dt>
          <dd><?= e($pickupTimeLabel) ?></dd>
        </div>
        <div class="order-confirmation-total">
          <dt>Total</dt>
          <dd><?= peso($order['total_amount']) ?></dd>
        </div>
      </dl>
      <?php if (!$cancelled && strtolower((string) ($order['payment_method'] ?? '')) === 'gcash'): ?>
        <div class="order-confirmation-note" id="confirmationWaitingNote" role="status" <?= $paymentConfirmed ? 'hidden' : '' ?>><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span><?= ($order['gateway'] ?? '') === 'paymongo' ? 'This is an older online-payment order. Please contact the café to confirm its payment status.' : 'Your receipt was submitted. A cashier will verify the GCash payment before the café begins preparing your order.' ?></span></div>
        <div class="order-confirmation-note is-success" id="confirmationVerifiedNote" role="status" <?= !$paymentConfirmed ? 'hidden' : '' ?>><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>Payment is confirmed. Check My Orders for updates; when the drink is ready, show your order QR to the cashier to claim it.</span></div>
      <?php elseif (!$cancelled && $paymentConfirmed): ?>
        <div class="order-confirmation-note is-success" role="status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>Your order is paid with loyalty points. Check My Orders for updates; when the drink is ready, show your order QR to the cashier to claim it.</span></div>
      <?php endif; ?>
      <div class="order-confirmation-actions"><a class="btn btn-primary" href="<?= e(APP_URL) ?>/orders.php">View My Orders</a><a class="btn btn-outline" href="<?= e(APP_URL) ?>/menu.php">Back to menu</a></div>
    </section>
  </main>
  <?php if (!$cancelled && !$paymentConfirmed && strtolower((string) ($order['payment_method'] ?? '')) === 'gcash'): ?>
    <script>
      (() => {
        const status = document.getElementById('confirmationPaymentStatus');
        const waitingNote = document.getElementById('confirmationWaitingNote');
        const verifiedNote = document.getElementById('confirmationVerifiedNote');
        if (!status || !waitingNote || !verifiedNote) return;
        const orderId = status.dataset.orderId;
        let checking = false;
        const refreshPaymentStatus = async () => {
          if (checking || document.hidden) return;
          checking = true;
          try {
            const response = await fetch('<?= e(APP_URL) ?>/api/order-status.php?ids=' + encodeURIComponent(orderId), {
              headers: {
                'X-Requested-With': 'XMLHttpRequest'
              },
              cache: 'no-store',
              credentials: 'same-origin'
            });
            if (!response.ok) return;
            const data = await response.json();
            const order = data.orders?.find((item) => String(item.id) === String(orderId));
            if (!order) return;
            if (order.payment_status === 'paid') {
              status.textContent = 'Payment verified';
              waitingNote.hidden = true;
              verifiedNote.hidden = false;
              window.clearInterval(pollTimer);
            } else if (order.proof_review_status === 'rejected') {
              status.textContent = 'Receipt needs attention';
              waitingNote.querySelector('span').textContent = 'The cashier needs a clearer or corrected receipt. Open My Orders to review the note and upload a replacement.';
            }
          } catch (error) {
            // Keep the last known state and try again on the next interval.
          } finally {
            checking = false;
          }
        };
        const pollTimer = window.setInterval(refreshPaymentStatus, 5000);
        refreshPaymentStatus();
      })();
    </script>
  <?php endif; ?>
</body>

</html>
<?php
exit;
