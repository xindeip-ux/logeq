<?php
date_default_timezone_set('Asia/Manila');

if (!function_exists('loadLogeqEnv')) {
    /**
     * Load environment variables from a local .env file without overwriting container env vars.
     */
    function loadLogeqEnv($envFilePath) {
        if (!is_string($envFilePath) || !is_file($envFilePath) || !is_readable($envFilePath)) {
            return;
        }
        $lines = file($envFilePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || $trimmed[0] === '#' || strpos($trimmed, '=') === false) {
                continue;
            }
            list($key, $val) = explode('=', $trimmed, 2);
            $key = trim($key);
            $val = trim($val);
            if ($key === '') {
                continue;
            }
            $len = strlen($val);
            if ($len >= 2 && (($val[0] === '"' && $val[$len - 1] === '"') || ($val[0] === "'" && $val[$len - 1] === "'"))) {
                $val = substr($val, 1, -1);
            }
            if (getenv($key) === false && !array_key_exists($key, $_ENV)) {
                putenv($key . '=' . $val);
                $_ENV[$key] = $val;
            }
        }
    }
}

loadLogeqEnv(__DIR__ . '/../.env');

// Dynamic Base URL for routing (works in XAMPP subfolders, renamed folders, Docker root, or cloud)
if (!defined('BASE_URL')) {
    $envBaseUrl = getenv('APP_BASE_URL');
    if ($envBaseUrl !== false && $envBaseUrl !== '') {
        $baseUrl = '/' . trim($envBaseUrl, '/') . '/';
        if ($baseUrl === '//') {
            $baseUrl = '/';
        }
    } else {
        $appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: (__DIR__ . '/..'));
        $docRootRaw = $_SERVER['DOCUMENT_ROOT'] ?? '';
        $docRoot = $docRootRaw !== '' ? str_replace('\\', '/', realpath($docRootRaw) ?: $docRootRaw) : '';
        $docRoot = rtrim($docRoot, '/');

        if (
            $docRoot !== '' &&
            stripos($appRoot, $docRoot) === 0 &&
            (strlen($appRoot) === strlen($docRoot) || $appRoot[strlen($docRoot)] === '/')
        ) {
            $relPath = trim(substr($appRoot, strlen($docRoot)), '/');
            $baseUrl = $relPath === '' ? '/' : '/' . $relPath . '/';
        } else {
            // CLI / fallback
            $baseUrl = '/logeq/';
        }
    }
    define('BASE_URL', $baseUrl);
}

if (!function_exists('appPublicUrl')) {
    function appPublicUrl($path = '') {
        $cleanPath = ltrim((string)$path, '/');
        $envPublic = getenv('APP_PUBLIC_URL');
        if ($envPublic !== false && $envPublic !== '') {
            return rtrim($envPublic, '/') . '/' . $cleanPath;
        }
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if ($host !== '') {
            $isHttps = (
                (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
                (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ||
                ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443)
            );
            $scheme = $isHttps ? 'https' : 'http';
            return $scheme . '://' . $host . BASE_URL . $cleanPath;
        }
        return BASE_URL . $cleanPath;
    }
}

/**
 * LOGEQ – Web-Based ICT Equipment Borrowing and Accountability Management System
 * USTP Jasaan Campus
 * Configuration & PDO connection
 */

define('DB_HOST', (getenv('DB_HOST') !== false && getenv('DB_HOST') !== '') ? getenv('DB_HOST') : 'localhost');
define('DB_PORT', (getenv('DB_PORT') !== false && getenv('DB_PORT') !== '') ? getenv('DB_PORT') : '3306');
define('DB_USER', (getenv('DB_USER') !== false && getenv('DB_USER') !== '') ? getenv('DB_USER') : 'root');
define('DB_PASS', (getenv('DB_PASS') !== false) ? getenv('DB_PASS') : '');
define('DB_NAME', (getenv('DB_NAME') !== false && getenv('DB_NAME') !== '') ? getenv('DB_NAME') : 'cems_ustp');
define('APP_NAME', 'LOGEQ – Web-Based ICT Equipment Borrowing and Accountability Management System');
define('BRAND_NAME', 'LOGEQ');
define('CAMPUS_NAME', 'USTP Jasaan Campus');
define('TAGLINE', 'Every Device. Accounted For.');
define('APP_VERSION', '2.0.0');

function getDBConnection() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            $pdo->exec("SET time_zone = '+08:00'");
        } catch (PDOException $e) {
            return null; // Demo mode without MySQL
        }
    }
    return $pdo;
}

define('SESSION_TIMEOUT', 1800);

if (!function_exists('isHttpsRequest')) {
    /**
     * Detects whether the current HTTP request was served over HTTPS (direct TLS or reverse proxy).
     */
    function isHttpsRequest(): bool {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443) {
            return true;
        }
        return strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }
}

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE && !headers_sent()) {
    $isHttps = isHttpsRequest();
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_secure', $isHttps ? '1' : '0');
    if (PHP_VERSION_ID >= 70300) {
        ini_set('session.cookie_samesite', 'Lax');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        session_set_cookie_params(0, '/; samesite=Lax', '', $isHttps, true);
    }
    session_start();
}

/**
 * Mailer & Notification Gateway Configuration (PHPMailer SMTP)
 * Set MAIL_ENABLED to true to send live emails via SMTP.
 * If MAIL_PASSWORD is empty or SMTP is unreachable, the system safely falls back
 * and logs email notifications to logs/mail.log without interrupting transactions.
 */
if (!defined('MAIL_ENABLED')) {
    $envMailEnabled = getenv('MAIL_ENABLED');
    define('MAIL_ENABLED', ($envMailEnabled !== false && $envMailEnabled !== '') ? filter_var($envMailEnabled, FILTER_VALIDATE_BOOLEAN) : true);
}
if (!defined('MAIL_HOST'))          define('MAIL_HOST', (getenv('MAIL_HOST') !== false && getenv('MAIL_HOST') !== '') ? getenv('MAIL_HOST') : 'smtp.gmail.com');
if (!defined('MAIL_PORT'))          define('MAIL_PORT', (getenv('MAIL_PORT') !== false && getenv('MAIL_PORT') !== '') ? (int)getenv('MAIL_PORT') : 587);
if (!defined('MAIL_ENCRYPTION'))    define('MAIL_ENCRYPTION', (getenv('MAIL_ENCRYPTION') !== false && getenv('MAIL_ENCRYPTION') !== '') ? getenv('MAIL_ENCRYPTION') : 'tls'); // 'tls' or 'ssl'
if (!defined('MAIL_USERNAME'))      define('MAIL_USERNAME', (getenv('MAIL_USERNAME') !== false && getenv('MAIL_USERNAME') !== '') ? getenv('MAIL_USERNAME') : '');
if (!defined('MAIL_PASSWORD'))      define('MAIL_PASSWORD', (getenv('MAIL_PASSWORD') !== false) ? getenv('MAIL_PASSWORD') : '');
if (!defined('MAIL_FROM_ADDRESS'))  define('MAIL_FROM_ADDRESS', (getenv('MAIL_FROM_ADDRESS') !== false && getenv('MAIL_FROM_ADDRESS') !== '') ? getenv('MAIL_FROM_ADDRESS') : '');
if (!defined('MAIL_FROM_NAME'))     define('MAIL_FROM_NAME', (getenv('MAIL_FROM_NAME') !== false && getenv('MAIL_FROM_NAME') !== '') ? getenv('MAIL_FROM_NAME') : 'LOGEQ – USTP ICT Services');
if (!defined('MAIL_LOG_FILE'))      define('MAIL_LOG_FILE', __DIR__ . '/../logs/mail.log');
