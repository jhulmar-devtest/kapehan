<?php
// ============================================================
// public/staff-login.php
//
// ADMIN LOGIN ONLY. Cashiers do not use this page — they sign
// in on public/cashier-select.php by picking their profile and
// entering their password (Phase 4 of the rebuild guide). Keeping
// admin and cashier entry points fully separate means a cashier
// never sees (or needs) a username field, and an admin never sees
// the POS profile grid.
// ============================================================

require_once __DIR__ . '/../config/init.php';

if (isLoggedIn()) {
  redirectByRole();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verifyCsrf();

  $username = sanitizeString($_POST['username'] ?? '');
  $password = $_POST['password'] ?? '';

  if (empty($username) || empty($password)) {
    $error = 'Please fill in all fields.';
  } elseif (!checkLoginAttempts('staff_' . $username)) {
    $error = 'Too many failed attempts. Please wait 15 minutes.';
  } else {
    $db   = Database::getInstance();
    $stmt = $db->prepare("SELECT * FROM admins WHERE username = ? LIMIT 1");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
      clearLoginAttempts('staff_' . $username);
      loginUser($user, ROLE_ADMIN);
      auditLog(ROLE_ADMIN, $user['id'], 'login');
      redirectByRole();
    } else {
      recordFailedLogin('staff_' . $username);
      $error = 'Incorrect username or password.';
    }
  }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Login — <?= APP_NAME ?></title>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Instrument+Serif:ital@0;1&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/../assets/css/variables.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/../assets/css/staff-auth.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/staff-auth.css') ?>">
  <link rel="stylesheet" href="<?= APP_URL ?>/../assets/css/password-toggle.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/password-toggle.css') ?>">
  <script src="<?= APP_URL ?>/../assets/js/password-toggle.js?v=<?= (int) filemtime(__DIR__ . '/../assets/js/password-toggle.js') ?>" defer></script>
</head>

<body class="staff-auth-page">
  <div class="staff-auth-layout">
    <aside class="staff-auth-brand">
      <a class="staff-auth-brand-link" href="<?= APP_URL ?>/menu.php">
        <img src="<?= APP_URL ?>/../assets/images/logo.png" alt="">
        <span class="staff-auth-brand-name"><strong><?= e(APP_NAME) ?></strong><span>EARIST Cavite Campus</span></span>
      </a>
      <div class="staff-auth-brand-copy">
        <p class="staff-auth-eyebrow">Admin workspace</p>
        <h2>Every order, insight, and detail in one place.</h2>
        <p>Sign in to manage the menu, follow sales, and keep the café running smoothly.</p>
      </div>
      <div class="staff-auth-brand-footer"><i class="fa-solid fa-mug-hot" aria-hidden="true"></i> Swak sa Panlasa at Gawi ng Mag-aaral ni Amang</div>
    </aside>

    <main class="staff-auth-main">
      <div class="staff-auth-content">
        <div class="staff-auth-kicker"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Secure staff access</div>
        <h1>Welcome back</h1>
        <p class="staff-auth-subtitle">Use your administrator account to continue.</p>

        <form method="POST" action="<?= APP_URL ?>/staff-login.php">
          <?= csrfField() ?>
          <?php if ($error): ?>
            <div class="staff-auth-error" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span><?= e($error) ?></span></div>
          <?php endif; ?>

          <div class="staff-auth-field">
            <label for="admin-username">Username</label>
            <input id="admin-username" type="text" name="username" autocomplete="username" required autofocus value="<?= e($_POST['username'] ?? '') ?>">
          </div>
          <div class="staff-auth-field">
            <label for="admin-password">Password</label>
            <input id="admin-password" type="password" name="password" autocomplete="current-password" required>
          </div>

          <button class="staff-auth-submit" type="submit"><i class="fa-solid fa-arrow-right-to-bracket" aria-hidden="true"></i> Sign in to admin</button>
        </form>

        <nav class="staff-auth-links" aria-label="Other destinations">
          <a class="staff-auth-switch" href="<?= APP_URL ?>/cashier-select.php"><i class="fa-solid fa-cash-register" aria-hidden="true"></i> Cashier? Choose your POS profile</a>
          <a href="<?= APP_URL ?>/menu.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to the shop</a>
        </nav>
      </div>
    </main>
  </div>
</body>

</html>