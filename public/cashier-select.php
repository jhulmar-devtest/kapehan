<?php
// ============================================================
// public/cashier-select.php
//
// This IS the cashier login — not a second step after some other
// login. A cashier taps their own profile, enters their password,
// and is taken straight into the POS. No username field, because
// on a shared shop terminal, picking your face is faster and less
// error-prone than typing a username under pressure during a rush.
//
// Adding a new cashier profile requires an admin to type their own
// credentials inline, right here (item 11) — that IS the approval
// step, no separate admin panel visit required.
// ============================================================

require_once __DIR__ . '/../config/init.php';

if (isLoggedIn()) {
  redirectByRole();
}

$db       = Database::getInstance();
$cashiers = $db->query(
  "SELECT id, full_name FROM cashiers WHERE is_active = 1 AND deleted_at IS NULL ORDER BY full_name"
)->fetchAll();

$loginError = $_SESSION['pos_login_error'] ?? '';
unset($_SESSION['pos_login_error']);
$addError   = $_SESSION['pos_add_error'] ?? '';
unset($_SESSION['pos_add_error']);
$addSuccess = $_SESSION['pos_add_success'] ?? '';
unset($_SESSION['pos_add_success']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Cashier Sign In — <?= APP_NAME ?></title>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Instrument+Serif:ital@0;1&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/../assets/css/variables.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/../assets/css/staff-auth.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/staff-auth.css') ?>">
  <link rel="stylesheet" href="<?= APP_URL ?>/../assets/css/password-toggle.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/password-toggle.css') ?>">
  <script src="<?= APP_URL ?>/../assets/js/password-toggle.js?v=<?= (int) filemtime(__DIR__ . '/../assets/js/password-toggle.js') ?>" defer></script>

</head>

<body class="staff-auth-page staff-auth-cashier">
  <div class="staff-auth-layout">
    <aside class="staff-auth-brand">
      <a class="staff-auth-brand-link" href="<?= APP_URL ?>/menu.php">
        <img src="<?= APP_URL ?>/../assets/images/logo.png" alt="">
        <span class="staff-auth-brand-name"><strong><?= e(APP_NAME) ?></strong><span>EARIST Cavite Campus</span></span>
      </a>
      <div class="staff-auth-brand-copy">
        <p class="staff-auth-eyebrow">Point of sale</p>
        <h2>Ready for the next order.</h2>
        <p>Choose your cashier profile to continue to the counter workspace.</p>
      </div>
      <div class="staff-auth-brand-footer"><i class="fa-solid fa-cup-straw" aria-hidden="true"></i> Fast service, made with care</div>
    </aside>

    <main class="staff-auth-main">
      <section class="staff-auth-content cashier-auth-content" aria-labelledby="cashierSignInTitle">
        <div class="staff-auth-kicker"><i class="fa-solid fa-user-check" aria-hidden="true"></i> Cashier access</div>
        <div class="cashier-auth-header-row">
          <div>
            <h1 id="cashierSignInTitle">Choose your profile</h1>
            <p class="staff-auth-subtitle">Select your name, then enter your password.</p>
          </div>
          <span class="cashier-auth-count"><i class="fa-solid fa-users" aria-hidden="true"></i><?= count($cashiers) ?> active cashier<?= count($cashiers) === 1 ? '' : 's' ?></span>
        </div>

        <?php if ($loginError): ?><div class="staff-auth-error" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span><?= e($loginError) ?></span></div><?php endif; ?>
        <?php if ($addError): ?><div class="staff-auth-error" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span><?= e($addError) ?></span></div><?php endif; ?>
        <?php if ($addSuccess): ?><div class="staff-auth-success" role="status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span><?= e($addSuccess) ?></span></div><?php endif; ?>

        <div class="staff-auth-profile-grid">
          <?php if (!$cashiers): ?>
            <div class="staff-auth-empty"><i class="fa-solid fa-user-slash" aria-hidden="true"></i> No cashier profiles yet. An administrator can add one here.</div>
          <?php endif; ?>
          <?php foreach ($cashiers as $c): ?>
            <button class="staff-auth-profile" type="button" onclick="openPasswordModal(<?= (int) $c['id'] ?>, <?= htmlspecialchars(json_encode($c['full_name'])) ?>)">
              <span class="staff-auth-avatar" aria-hidden="true"><?= e(strtoupper(substr($c['full_name'], 0, 1))) ?></span>
              <span class="staff-auth-profile-name"><?= e($c['full_name']) ?></span>
              <span class="staff-auth-profile-hint">Tap to sign in</span>
            </button>
          <?php endforeach; ?>
          <button class="staff-auth-profile staff-auth-profile-add" type="button" onclick="openAddModal()">
            <span class="staff-auth-avatar" aria-hidden="true"><i class="fa-solid fa-plus"></i></span>
            <span class="staff-auth-profile-name">Add cashier</span>
            <span class="staff-auth-profile-hint">Admin verification required</span>
          </button>
        </div>

        <nav class="staff-auth-cashier-links" aria-label="Other destinations">
          <a href="<?= APP_URL ?>/staff-login.php"><i class="fa-solid fa-user-shield" aria-hidden="true"></i> Admin login</a>
          <a href="<?= APP_URL ?>/menu.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to the shop</a>
        </nav>
      </section>
    </main>
  </div>

  <!-- Password modal -->
  <div class="modal-overlay staff-auth-modal-overlay" id="pwModal" role="presentation" hidden>
    <form class="modal-box staff-auth-modal" method="POST" action="<?= APP_URL ?>/api/cashier-login.php" role="dialog" aria-modal="true" aria-labelledby="pwModalName">
      <?= csrfField() ?>
      <button type="button" class="staff-auth-modal-close" aria-label="Close sign-in" onclick="closeModal('pwModal')">&times;</button>
      <h2 id="pwModalName">&nbsp;</h2>
      <p class="sub">Enter your password to continue.</p>
      <input type="hidden" name="cashier_id" id="pwCashierId">
      <label for="cashierPassword">Password</label>
      <input id="cashierPassword" type="password" name="password" autocomplete="current-password" required>
      <button type="submit" class="staff-auth-submit"><i class="fa-solid fa-arrow-right-to-bracket" aria-hidden="true"></i> Sign in to POS</button>
    </form>
  </div>

  <!-- Add cashier modal -->
  <div class="modal-overlay staff-auth-modal-overlay" id="addModal" role="presentation" hidden>
    <form class="modal-box staff-auth-modal" method="POST" action="<?= APP_URL ?>/api/add-cashier.php" role="dialog" aria-modal="true" aria-labelledby="addCashierTitle">
      <?= csrfField() ?>
      <button type="button" class="staff-auth-modal-close" aria-label="Close add cashier" onclick="closeModal('addModal')">&times;</button>
      <h2 id="addCashierTitle">Add cashier profile</h2>
      <p class="sub">New profile details:</p>
      <label for="newCashierName">Full name</label>
      <input id="newCashierName" type="text" name="full_name" autocomplete="name" required>
      <label for="newCashierUsername">Username</label>
      <input id="newCashierUsername" type="text" name="username" autocomplete="username" required>
      <label for="newCashierPassword">Password</label>
      <input id="newCashierPassword" type="password" name="password" autocomplete="new-password" required minlength="8" pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[\p{P}\p{S}]).{8,}" title="Use at least 8 characters with a lowercase letter, uppercase letter, number, and special character.">

      <hr class="staff-auth-divider">
      <div class="staff-auth-divider-label">Verify with an administrator</div>
      <label for="verifyAdminUsername">Admin username</label>
      <input id="verifyAdminUsername" type="text" name="admin_username" autocomplete="username" required>
      <label for="verifyAdminPassword">Admin password</label>
      <input id="verifyAdminPassword" type="password" name="admin_password" autocomplete="current-password" required>

      <button type="submit" class="staff-auth-submit"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Create cashier profile</button>
    </form>
  </div>

  <script>
    let modalTrigger = null;

    function openPasswordModal(id, name) {
      modalTrigger = document.activeElement;
      document.getElementById('pwCashierId').value = id;
      document.getElementById('pwModalName').textContent = name;
      document.getElementById('pwModal').hidden = false;
      document.getElementById('cashierPassword').focus();
    }

    function openAddModal() {
      modalTrigger = document.activeElement;
      document.getElementById('addModal').hidden = false;
      document.getElementById('newCashierName').focus();
    }

    function closeModal(id) {
      document.getElementById(id).hidden = true;
      if (modalTrigger && typeof modalTrigger.focus === 'function') modalTrigger.focus();
    }

    document.addEventListener('keydown', function(event) {
      if (event.key === 'Escape') {
        if (!document.getElementById('pwModal').hidden) closeModal('pwModal');
        else if (!document.getElementById('addModal').hidden) closeModal('addModal');
      }
    });
  </script>
</body>

</html>