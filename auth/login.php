<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';

// If already authenticated, redirect to appropriate role dashboard
if (!empty($_SESSION['user'])) {
    $role = $_SESSION['user']['role'];
    header('Location: ' . BASE_URL . $role . '/dashboard.php');
    exit;
}

$error = '';
$rememberedLogin = $_COOKIE['logeq_remember_login'] ?? '';
$loginInput = $rememberedLogin;
$rememberChecked = !empty($rememberedLogin);
$timeoutMsg = (isset($_GET['timeout']) && $_GET['timeout'] === '1') ? 'Your session has expired. Please sign in again.' : '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $loginInput = trim($_POST['login'] ?? '');
    $password = $_POST['password'] ?? '';
    $rememberChecked = !empty($_POST['remember_me']);

    if (!verifyCsrfToken()) {
        $error = 'Invalid or expired security token. Please try signing in again.';
    } elseif (empty($loginInput) || empty($password)) {
        $error = 'Please enter both your School ID / Email and password.';
    } else {
        $pdo = getDBConnection();
        if ($pdo) {
            // Find user by school_id OR email (using positional placeholders to avoid HY093 when ATTR_EMULATE_PREPARES is false)
            $stmt = $pdo->prepare("SELECT * FROM users WHERE (school_id = ? OR email = ?) AND status = 'active' LIMIT 1");
            $stmt->execute([$loginInput, $loginInput]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                // Regenerate session ID to prevent fixation attacks
                session_regenerate_id(true);

                if ($rememberChecked) {
                    setcookie('logeq_remember_login', $loginInput, time() + (86400 * 30), '/');
                } else {
                    setcookie('logeq_remember_login', '', time() - 3600, '/');
                }

                $_SESSION['user'] = [
                    'id'         => $user['id'],
                    'school_id'  => $user['school_id'],
                    'name'       => $user['full_name'],
                    'full_name'  => $user['full_name'],
                    'email'      => $user['email'],
                    'role'       => $user['role'],
                    'department' => $user['department'] ?? '',
                    'year_level' => $user['year_level'] ?? '',
                    'section'    => $user['section'] ?? '',
                    'phone'      => $user['phone'] ?? '',
                    'status'     => $user['status']
                ];
                $_SESSION['last_activity'] = time();

                header('Location: ' . BASE_URL . $user['role'] . '/dashboard.php');
                exit;
            } else {
                $error = 'Invalid credentials or your account has been deactivated.';
            }
        } else {
            $error = 'Database connection unavailable. Please check XAMPP MySQL service.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign In | LOGEQ</title>
  <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/img/favicon.png?v=<?= time() ?>">
  <link rel="apple-touch-icon" href="<?= BASE_URL ?>assets/img/favicon.png?v=<?= time() ?>">
  <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css?v=<?= time() ?>">
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pages/login.css?v=<?= filemtime(__DIR__ . '/../assets/css/pages/login.css') ?>">
</head>
<body>

<?php if (empty($error) && empty($timeoutMsg)): ?>
<div id="loginSplashOverlay" class="login-splash-overlay" aria-hidden="true">
  <div class="login-splash-ring-wrap">
    <div class="login-splash-ring"></div>
    <img src="<?= BASE_URL ?>assets/img/logeq-emblem-transparent.png" alt="LOGEQ" class="login-splash-emblem">
  </div>
  <div class="login-splash-brand">
    <div class="login-splash-title">LOG<span>EQ</span></div>
    <div class="login-splash-sub">USTP Jasaan Campus</div>
  </div>
  <div class="login-splash-bar">
    <div class="login-splash-bar-fill"></div>
  </div>
</div>
<?php endif; ?>

<div class="auth-split-wrapper">
  
  <!-- LEFT PANEL: MINIMAL SIGN IN FORM (NO SIGNUP) -->
  <div class="auth-left-pane">
    <div class="auth-form-container">
      <div class="auth-header">
        <div class="auth-eyebrow">USTP Jasaan Campus</div>
        <h1 class="auth-title">Sign In</h1>
        <p class="auth-subtitle">Enter your credentials to continue</p>
      </div>

      <?php if (!empty($timeoutMsg)): ?>
        <div style="background:#eff6ff; border:1px solid #bfdbfe; color:#1d4ed8; padding:10px 12px; border-radius:10px; font-size:12.5px; font-weight:600; margin-bottom:16px; display:flex; align-items:center; gap:8px;">
          <?= icon('alert-circle', 16) ?>
          <span><?= e($timeoutMsg) ?></span>
        </div>
      <?php endif; ?>

      <?php if (!empty($error)): ?>
        <div class="alert-error-chip">
          <?= icon('alert-circle', 16) ?>
          <span><?= e($error) ?></span>
        </div>
      <?php endif; ?>

      <form method="POST" action="" autocomplete="on">
        <?= csrfField() ?>
        <!-- School ID / Email Field -->
        <div class="input-card">
          <div class="icon-box">
            <?= icon('user', 18) ?>
          </div>
          <div class="field-content">
            <label for="login">School ID or Email</label>
            <input type="text" id="login" name="login" value="<?= e($loginInput) ?>" placeholder="e.g. 2026100001 or email" required autofocus>
          </div>
        </div>

        <!-- Password Field -->
        <div class="input-card">
          <div class="icon-box">
            <?= icon('lock', 18) ?>
          </div>
          <div class="field-content">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" placeholder="••••••••••••" required>
          </div>
          <button type="button" class="password-toggle-btn" onclick="togglePasswordVisibility()" title="Show/Hide Password" aria-label="Toggle Password Visibility">
            <span id="eyeIconOpen" style="display:inline-flex;"><?= icon('eye', 18) ?></span>
            <span id="eyeIconClosed" style="display:none;"><?= icon('eye-off', 18) ?></span>
          </button>
        </div>

        <!-- Remember Me Check -->
        <div class="remember-row">
          <label class="remember-label" for="remember_me">
            <input type="checkbox" id="remember_me" name="remember_me" value="1" <?= $rememberChecked ? 'checked' : '' ?>>
            <span>Remember me</span>
          </label>
        </div>

        <!-- Submit Button -->
        <button type="submit" class="btn-continue">
          <span>Sign In</span>
        </button>
      </form>
    </div>
  </div>

  <!-- RIGHT PANEL: BRAND STAGE (EMBLEM, BRAND NAME, TAGLINE & HELP) -->
  <div class="auth-right-pane">
    <div class="auth-right-center">
      <div class="logo-hero-emblem">
        <img src="<?= BASE_URL ?>assets/img/logeq-emblem-transparent.png" alt="LOGEQ Emblem">
      </div>

      <div class="brand-block-right">
        <h2 class="brand-title-right">
          <span class="title-log">LOG</span><span class="title-eq">EQ</span>
        </h2>
        <p class="brand-tagline-right"><?= e(TAGLINE) ?></p>
      </div>
    </div>

    <div class="brand-help-right">
      <?= icon('help-circle', 14) ?>
      <span>Need help? <strong>Contact ICT Office</strong></span>
    </div>
  </div>

</div>

<footer class="auth-page-footer">
  &copy; 2026 LOGEQ ICT Asset Management. All institutional rights reserved.
</footer>

<script src="<?= BASE_URL ?>assets/js/pages/login.js?v=<?= filemtime(__DIR__ . '/../assets/js/pages/login.js') ?>"></script>

</body>
</html>
