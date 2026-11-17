<?php
/**
 * LOGEQ Background Overdue & Due-Soon Sync Runner
 * Executes syncOverdueStatuses() and syncDueNotifications() independently of user page loads.
 * Recommended schedule: every 5 minutes via Windows Task Scheduler (cron_runner.vbs) or Linux crontab.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/../includes/functions.php';

$isCli = (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg');
$remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
$isLoopback = in_array($remoteAddr, ['127.0.0.1', '::1'], true);
$cronSecret = (string)(getenv('CRON_SECRET') ?: '');
$providedSecret = (string)($_GET['token'] ?? ($_SERVER['HTTP_X_CRON_SECRET'] ?? ''));
$hasValidSecret = ($cronSecret !== '' && $providedSecret !== '' && hash_equals($cronSecret, $providedSecret));

if (!$isCli && !$hasValidSecret && !$isLoopback) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'message' => 'Forbidden']);
    exit;
}

$logsDir = __DIR__ . '/../logs';
if (!is_dir($logsDir)) {
    @mkdir($logsDir, 0755, true);
}

$lockFile = $logsDir . '/cron_sync.lock';
$lockFp = @fopen($lockFile, 'c+');
if ($lockFp && !@flock($lockFp, LOCK_EX | LOCK_NB)) {
    @fclose($lockFp);
    $payload = ['ok' => true, 'skipped' => true, 'reason' => 'Sync already in progress'];
    if (!$isCli) {
        header('Content-Type: application/json');
    }
    echo json_encode($payload) . PHP_EOL;
    exit;
}

$pdo = getDBConnection();
if (!$pdo) {
    if ($lockFp) {
        @flock($lockFp, LOCK_UN);
        @fclose($lockFp);
    }
    $payload = ['ok' => false, 'message' => 'Database connection unavailable'];
    if (!$isCli) {
        http_response_code(503);
        header('Content-Type: application/json');
    }
    echo json_encode($payload) . PHP_EOL;
    exit(1);
}

syncOverdueStatuses($pdo);
syncDueNotifications($pdo);

$syncTs = time();
@file_put_contents($logsDir . '/last_overdue_sync.txt', (string)$syncTs, LOCK_EX);

if ($lockFp) {
    @flock($lockFp, LOCK_UN);
    @fclose($lockFp);
}

$payload = [
    'ok'        => true,
    'synced_at' => date('Y-m-d H:i:s', $syncTs),
    'timezone'  => date_default_timezone_get(),
];
if (!$isCli) {
    header('Content-Type: application/json');
}
echo json_encode($payload) . PHP_EOL;
