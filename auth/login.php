<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';

// If already authenticated, redirect to appropriate role dashboard
if (!empty($_SESSION['user'])) {
    $role = $_SESSION['user']['role'];
    header('Location: ' . BASE_URL . $role . '/dashboard.php');
    exit;
}

/**
 * Mutates the file-backed login throttle store under an exclusive lock, with session fallback.
 */
function accessLoginThrottle(string $key, string $mode = 'check'): int {
    $maxAttempts = 5;
    $windowSec = 900;
    $lockoutSec = 300;
    $now = time();

    if (!isset($_SESSION['login_throttle']) || !is_array($_SESSION['login_throttle'])) {
        $_SESSION['login_throttle'] = [];
    }

    $logFile = __DIR__ . '/../logs/login_throttle.json';
    $dir = dirname($logFile);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $data = $_SESSION['login_throttle'];
    $fp = @fopen($logFile, 'c+');
    $lockedFile = $fp && @flock($fp, LOCK_EX);
    if ($lockedFile) {
        $raw = stream_get_contents($fp);
        $decoded = (is_string($raw) && $raw !== '') ? json_decode($raw, true) : [];
        if (is_array($decoded)) {
            $data = $decoded;
        }
    }

    foreach ($data as $k => $entry) {
        $winExp = (int)($entry['window_start'] ?? 0) + $windowSec;
        $lockExp = (int)($entry['locked_until'] ?? 0);
        if ($now > max($winExp, $lockExp)) {
            unset($data[$k]);
        }
    }

    $remaining = 0;
    $entry = $data[$key] ?? ['count' => 0, 'window_start' => $now, 'locked_until' => 0];

    if ($mode === 'clear') {
        unset($data[$key], $_SESSION['login_throttle'][$key]);
    } elseif ($mode === 'fail') {
        if ($now - (int)($entry['window_start'] ?? 0) > $windowSec) {
            $entry = ['count' => 0, 'window_start' => $now, 'locked_until' => 0];
        }
        $entry['count'] = (int)$entry['count'] + 1;
        if ($entry['count'] >= $maxAttempts) {
            $entry['locked_until'] = $now + $lockoutSec;
            $remaining = $lockoutSec;
        }
        $data[$key] = $entry;
        $_SESSION['login_throttle'][$key] = $entry;
    } else {
        $lockedUntil = (int)($entry['locked_until'] ?? 0);
        if ($lockedUntil > $now) {
            $remaining = $lockedUntil - $now;
        }
        $sessLocked = (int)($_SESSION['login_throttle'][$key]['locked_until'] ?? 0);
        if ($sessLocked > $now) {
            $remaining = max($remaining, $sessLocked - $now);
        }
    }

    if ($lockedFile) {
        if ($mode === 'clear' || $mode === 'fail') {
            rewind($fp);
            ftruncate($fp, 0);
            fwrite($fp, json_encode($data, JSON_PRETTY_PRINT));
            fflush($fp);
        }
        @flock($fp, LOCK_UN);
    }
    if ($fp) {
        @fclose($fp);
    }

    return $remaining;
}

/**
 * Formats remaining lockout seconds as a readable countdown string.
 */
function formatThrottleCountdown(int $seconds): string {
    $mins = (int)floor($seconds / 60);
    $secs = $seconds % 60;
    return $mins > 0 ? "{$mins}m {$secs}s" : "{$secs}s";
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
    $clientIp = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $throttleKey = hash('sha256', $clientIp . '|' . strtolower($loginInput));
    $lockRemaining = ($loginInput !== '') ? accessLoginThrottle($throttleKey, 'check') : 0;

    if (!verifyCsrfToken()) {
        $error = 'Invalid or expired security token. Please try signing in again.';
    } elseif ($lockRemaining > 0) {
        $error = 'Too many failed login attempts. Please wait ' . formatThrottleCountdown($lockRemaining) . ' before trying again.';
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
                accessLoginThrottle($throttleKey, 'clear');
                // Regenerate session ID to prevent fixation attacks
                session_regenerate_id(true);

                $isHttps = isHttpsRequest();
                $rememberExp = $rememberChecked ? (time() + (86400 * 30)) : (time() - 3600);
                $rememberVal = $rememberChecked ? $loginInput : '';
                if (PHP_VERSION_ID >= 70300) {
                    setcookie('logeq_remember_login', $rememberVal, [
                        'expires'  => $rememberExp,
                        'path'     => '/',
                        'secure'   => $isHttps,
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ]);
                } else {
                    setcookie('logeq_remember_login', $rememberVal, $rememberExp, '/; samesite=Lax', '', $isHttps, true);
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
                $newLock = accessLoginThrottle($throttleKey, 'fail');
                if ($newLock > 0) {
                    $error = 'Too many failed login attempts. Account sign-in temporarily locked for ' . formatThrottleCountdown($newLock) . '.';
                } else {
                    $error = 'Invalid credentials or your account has been deactivated.';
                }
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
