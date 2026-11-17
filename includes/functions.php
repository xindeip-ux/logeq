<?php
/**
 * Shared helpers – status badges, icons, auth helpers
 */
require_once __DIR__ . '/mailer.php';

function currentUser() {
    if (empty($_SESSION['user'])) {
        header('Location: ' . BASE_URL . 'auth/login.php');
        exit;
    }
    if (isset($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity'] > SESSION_TIMEOUT)) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
        header('Location: ' . BASE_URL . 'auth/login.php?timeout=1');
        exit;
    }
    $_SESSION['last_activity'] = time();
    requireCsrfToken();
    return $_SESSION['user'];
}

function requireLogin() {
    return currentUser();
}

function requireRole(array $allowedRoles) {
    $user = currentUser();
    if (!in_array($user['role'], $allowedRoles, true)) {
        header('Location: ' . BASE_URL . $user['role'] . '/dashboard.php');
        exit;
    }
    return $user;
}

/**
 * CSRF Protection Helpers
 */
function getCsrfToken() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField() {
    return '<input type="hidden" name="csrf_token" value="' . e(getCsrfToken()) . '">';
}

function verifyCsrfToken($token = null) {
    if ($token === null) {
        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    }
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], (string)$token);
}

function requireCsrfToken() {
    static $verified = false;
    if ($verified || PHP_SAPI === 'cli' || (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST')) {
        return;
    }
    if (!verifyCsrfToken()) {
        http_response_code(403);
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || !empty($_POST['ajax']);
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode([
                'ok'      => false,
                'success' => false,
                'message' => 'Security token expired or invalid (CSRF check failed). Please refresh the page and try again.'
            ]);
        } else {
            echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>403 Invalid Request</title></head><body style="font-family:system-ui,sans-serif;padding:40px;text-align:center;color:#0F172A;"><h2>403 &ndash; Security Validation Failed</h2><p style="color:#475569;">Invalid or expired CSRF security token. Please go back, refresh the page, and try again.</p><p><a href="javascript:history.back()" style="color:#152B52;font-weight:700;">Go Back</a></p></body></html>';
        }
        exit;
    }
    $verified = true;
}

/**
 * Logs raw exception details server-side and returns a user-safe message without leaking SQL schema details.
 */
function formatSafeError(Throwable $e, string $fallbackMessage = 'A database error occurred. Please try again.'): string {
    error_log('[LOGEQ DB/App Error] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());

    if ($e instanceof PDOException) {
        $driverCode = (int)($e->errorInfo[1] ?? 0);
        if ($driverCode === 1062) {
            return rtrim($fallbackMessage, '. ') . '. A record with the same unique code, ID, or email already exists.';
        }
        if ($driverCode === 1451) {
            return 'Cannot delete this record because it has related borrowing transactions. Consider deactivating it instead.';
        }
        return $fallbackMessage;
    }

    return $fallbackMessage !== '' ? ($fallbackMessage . ': ' . $e->getMessage()) : $e->getMessage();
}

function generateTransactionCode(PDO $pdo) {
    for ($i = 0; $i < 10; $i++) {
        $num = random_int(1, 9999);
        $code = 'TXN-' . date('Ymd') . '-' . str_pad((string)$num, 4, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM borrowing_requests WHERE request_code = ?");
        $stmt->execute([$code]);
        if ((int)$stmt->fetchColumn() === 0) {
            return $code;
        }
    }
    throw new Exception("Unable to generate unique transaction code after multiple attempts.");
}

function generateRecordCode(PDO $pdo, $prefix = 'DLR') {
    for ($i = 0; $i < 10; $i++) {
        $num = random_int(1, 9999);
        $code = $prefix . '-' . date('Ymd') . '-' . str_pad((string)$num, 4, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM damage_loss_records WHERE record_code = ?");
        $stmt->execute([$code]);
        if ((int)$stmt->fetchColumn() === 0) {
            return $code;
        }
    }
    throw new Exception("Unable to generate unique damage/loss record code after multiple attempts.");
}

function syncOverdueStatuses(PDO $pdo) {
    try {
        $cfg = getSystemSettings($pdo);
        $graceMins = max(0, min(120, (int)($cfg['overdue_grace_minutes'] ?? 15)));
        $stmt = $pdo->prepare("UPDATE borrowing_requests SET status = 'Overdue' WHERE status = 'Borrowed' AND DATE_ADD(expected_return_date, INTERVAL ? MINUTE) < NOW()");
        $stmt->execute([$graceMins]);
    } catch (Exception $e) {
        // Keep resilient
    }
}

/**
 * Creates an in-app notification for a specified user.
 * Catches exceptions silently to ensure notification failures never disrupt core transactions.
 */
function createNotification(PDO $pdo, $userId, $title, $message, $type = 'info', $requestId = null) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO notifications (user_id, request_id, title, message, type, is_read, created_at)
            VALUES (?, ?, ?, ?, ?, 0, NOW())
        ");
        return $stmt->execute([
            (int)$userId,
            $requestId !== null ? (int)$requestId : null,
            (string)$title,
            (string)$message,
            (string)$type
        ]);
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Checks if a notification already exists for a specific user, request, and notification type.
 * Used to prevent duplicate alerts (e.g. Due Soon or Overdue notifications).
 */
function notificationExists(PDO $pdo, $userId, $requestId, $type) {
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM notifications 
            WHERE user_id = ? AND request_id = ? AND type = ?
        ");
        $stmt->execute([(int)$userId, (int)$requestId, (string)$type]);
        return (int)$stmt->fetchColumn() > 0;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Dispatches a notification to all active users of a given role.
 */
function notifyUsersByRole(PDO $pdo, $role, $title, $message, $type = 'info', $requestId = null) {
    try {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE role = ? AND status = 'active'");
        $stmt->execute([$role]);
        foreach ($stmt->fetchAll() as $u) {
            createNotification($pdo, (int)$u['id'], $title, $message, $type, $requestId);
        }
    } catch (Exception $e) {
        // Keep resilient
    }
}

/**
 * Dispatches a notification to all active campus property custodians.
 */
function notifyCustodians(PDO $pdo, $title, $message, $type = 'info', $requestId = null) {
    notifyUsersByRole($pdo, 'custodian', $title, $message, $type, $requestId);
}

/**
 * Dispatches a notification to all active system administrators.
 */
function notifyAdmins(PDO $pdo, $title, $message, $type = 'info', $requestId = null) {
    notifyUsersByRole($pdo, 'admin', $title, $message, $type, $requestId);
}

/**
 * Returns the count of unread notifications for a given user, cached statically per request.
 * Pass $resetCache = true to force a fresh query.
 */
function unreadNotificationCount(PDO $pdo, $userId, $resetCache = false) {
    static $cache = [];
    $uid = (int)$userId;
    if ($resetCache) {
        unset($cache[$uid]);
    }
    if (isset($cache[$uid])) {
        return $cache[$uid];
    }
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$uid]);
        $count = (int)$stmt->fetchColumn();
        $cache[$uid] = $count;
        return $count;
    } catch (Exception $e) {
        return 0;
    }
}

function calculateOverdueConsequence($expectedReturnDate, $category = '', $restriction = 'Standard', $borrowType = 'standard') {
    $dueTs = strtotime((string)$expectedReturnDate);
    if (!$dueTs || time() <= $dueTs) {
        return [
            'hours_late' => 0,
            'days_late'  => 0,
            'duration_label' => 'On Time',
            'tier_label' => 'No Sanction',
            'recommended_action' => 'No Penalty',
            'sanction_badge' => 'Cleared',
            'rule_summary' => 'Returned within approved schedule.'
        ];
    }

    $diffSecs = max(0, time() - $dueTs);
    $hoursLate = (int)ceil($diffSecs / 3600);
    $daysLate = (int)floor($diffSecs / 86400);
    $remHours = (int)floor(($diffSecs % 86400) / 3600);
    $durationLabel = $daysLate > 0 ? "{$daysLate}d {$remHours}h overdue" : "{$hoursLate}h overdue";

    $isStrictOrLab = (stripos((string)$restriction, 'Faculty') !== false)
        || (stripos((string)$category, 'Laboratory') !== false)
        || (stripos((string)$category, 'Audio/Visual') !== false);
    $isKeyOrTemp = ($borrowType === 'temporary') || (stripos((string)$category, 'Keys') !== false);

    // Non-monetary institutional sanction tiers (Zero Cash Policy)
    if ($isKeyOrTemp) {
        $itemTier = 'Facility Key / Walk-In Utility Item';
        if ($hoursLate <= 2) {
            $tierLabel = 'Tier 1: Minor Key Delay (< 2h)';
            $recAction = 'Warning / First Offense Notice';
            $sanctionBadge = 'Warning Notice';
        } elseif ($hoursLate <= 8) {
            $tierLabel = 'Tier 2: Same-Day Key Overdue';
            $recAction = 'Temporary Borrowing Suspension';
            $sanctionBadge = 'Suspension Risk';
        } else {
            $tierLabel = 'Tier 3: Critical Key Violation (> 24h)';
            $recAction = 'Withholding of Semester Clearance';
            $sanctionBadge = 'Clearance Flag';
        }
    } elseif ($isStrictOrLab) {
        $itemTier = 'Restricted Laboratory & High-Value Equipment';
        if ($hoursLate <= 4) {
            $tierLabel = 'Tier 1: Minor Lab Delay (< 4h)';
            $recAction = 'Warning / First Offense Notice';
            $sanctionBadge = 'Warning Notice';
        } elseif ($daysLate < 1) {
            $tierLabel = 'Tier 2: Same-Day Lab Overdue';
            $recAction = 'Temporary Borrowing Suspension';
            $sanctionBadge = 'Suspension Risk';
        } elseif ($daysLate <= 3) {
            $tierLabel = "Tier 3: Multi-Day Lab Overdue ({$daysLate}d)";
            $recAction = 'Laboratory Community Service / Duty';
            $sanctionBadge = 'Lab Service Due';
        } else {
            $tierLabel = "Tier 4: Severe Lab Overdue (> 3 Days)";
            $recAction = 'Withholding of Semester Clearance';
            $sanctionBadge = 'Clearance Flag';
        }
    } else {
        $itemTier = 'Standard Campus Equipment';
        if ($hoursLate <= 6) {
            $tierLabel = 'Tier 1: Minor Delay (< 6h)';
            $recAction = 'Warning / First Offense Notice';
            $sanctionBadge = 'Warning Notice';
        } elseif ($daysLate <= 2) {
            $tierLabel = "Tier 2: Moderate Delay ({$daysLate}d)";
            $recAction = 'Temporary Borrowing Suspension';
            $sanctionBadge = 'Suspension Risk';
        } else {
            $tierLabel = "Tier 3: Severe Overdue (> 2 Days)";
            $recAction = 'Withholding of Semester Clearance';
            $sanctionBadge = 'Clearance Flag';
        }
    }

    $ruleSummary = "{$tierLabel} — {$durationLabel} for {$itemTier}. Non-monetary institutional sanction: {$recAction}.";

    return [
        'hours_late' => $hoursLate,
        'days_late'  => $daysLate,
        'duration_label' => $durationLabel,
        'tier_label' => $tierLabel,
        'item_tier'  => $itemTier,
        'recommended_action' => $recAction,
        'sanction_badge' => $sanctionBadge,
        'rule_summary' => $ruleSummary
    ];
}

/**
 * Automatically checks and generates Due Soon (within 24 hours) and Overdue notifications
 * for BOTH the borrower AND the custodian / laboratory person-in-charge.
 * Cron-free: Triggered during periodic header syncs.
 */
function syncDueNotifications(PDO $pdo) {
    try {
        $custodians = $pdo->query("SELECT id FROM users WHERE role = 'custodian' AND status = 'active'")->fetchAll();
        $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll();

        // 1. Due Soon (within 24 hours of expected_return_date for Borrowed items)
        $dueStmt = $pdo->query("
            SELECT br.id, br.request_code, br.user_id, br.expected_return_date,
                   e.name as equipment_name, e.category as eq_category,
                   u.full_name as borrower_name, u.school_id as borrower_school_id
            FROM borrowing_requests br
            JOIN equipment e ON br.equipment_id = e.id
            JOIN users u ON br.user_id = u.id
            WHERE br.status = 'Borrowed'
              AND br.expected_return_date BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 24 HOUR)
        ");
        while ($req = $dueStmt->fetch()) {
            $returnFormatted = date('M j, Y g:i A', strtotime($req['expected_return_date']));

            // Notify Borrower
            if (!notificationExists($pdo, (int)$req['user_id'], (int)$req['id'], 'due_soon')) {
                createNotification(
                    $pdo,
                    (int)$req['user_id'],
                    "Approaching Return Deadline (" . $req['request_code'] . ")",
                    "Your borrowed " . $req['equipment_name'] . " is due for return on " . $returnFormatted . ". Please return on time to avoid overdue fines or suspension.",
                    'due_soon',
                    (int)$req['id']
                );
                notifyOverdueAlarmEmail($pdo, (int)$req['id'], 'due_soon');
            }

            // Notify Custodian / Laboratory Technician in charge
            foreach ($custodians as $c) {
                $cId = (int)$c['id'];
                if (!notificationExists($pdo, $cId, (int)$req['id'], 'custodian_due_soon')) {
                    createNotification(
                        $pdo,
                        $cId,
                        "Due Soon Alert: " . $req['request_code'],
                        $req['equipment_name'] . " borrowed by " . $req['borrower_name'] . " (" . $req['borrower_school_id'] . ") is due on " . $returnFormatted . ".",
                        'custodian_due_soon',
                        (int)$req['id']
                    );
                }
            }
        }

        // 2. Overdue items (return date exceeded)
        $overdueStmt = $pdo->query("
            SELECT br.id, br.request_code, br.user_id, br.expected_return_date, br.borrow_type,
                   e.name as equipment_name, e.category as eq_category, e.restriction as eq_restriction,
                   u.full_name as borrower_name, u.school_id as borrower_school_id
            FROM borrowing_requests br
            JOIN equipment e ON br.equipment_id = e.id
            JOIN users u ON br.user_id = u.id
            WHERE br.status = 'Overdue'
        ");
        while ($req = $overdueStmt->fetch()) {
            $returnFormatted = date('M j, Y g:i A', strtotime($req['expected_return_date']));
            $conseq = calculateOverdueConsequence(
                $req['expected_return_date'],
                $req['eq_category'] ?? '',
                $req['eq_restriction'] ?? 'Standard',
                $req['borrow_type'] ?? 'standard'
            );

            // Notify borrower if not yet notified for this request
            if (!notificationExists($pdo, (int)$req['user_id'], (int)$req['id'], 'overdue')) {
                createNotification(
                    $pdo,
                    (int)$req['user_id'],
                    "OVERDUE ALARM: Return Required (" . $req['request_code'] . ")",
                    "Your borrowed " . $req['equipment_name'] . " is past due (was due " . $returnFormatted . "). Applicable institutional sanction: " . $conseq['recommended_action'] . ". Please return immediately to the Property Custodian.",
                    'overdue',
                    (int)$req['id']
                );
                notifyOverdueAlarmEmail($pdo, (int)$req['id'], 'overdue');
            }

            // Notify active custodians / lab technicians if not yet notified for this request
            foreach ($custodians as $c) {
                $cId = (int)$c['id'];
                if (!notificationExists($pdo, $cId, (int)$req['id'], 'custodian_overdue')) {
                    createNotification(
                        $pdo,
                        $cId,
                        "OVERDUE ALARM: " . $req['request_code'],
                        $req['equipment_name'] . " borrowed by " . $req['borrower_name'] . " (" . $req['borrower_school_id'] . ") exceeded return date (" . $returnFormatted . "). Recommended sanction: " . $conseq['recommended_action'] . ".",
                        'custodian_overdue',
                        (int)$req['id']
                    );
                }
            }

            // Notify active admins for campus-wide overdue accountability oversight
            foreach ($admins as $a) {
                $aId = (int)$a['id'];
                if (!notificationExists($pdo, $aId, (int)$req['id'], 'admin_overdue')) {
                    createNotification(
                        $pdo,
                        $aId,
                        "OVERDUE ALERT: " . $req['request_code'],
                        $req['equipment_name'] . " borrowed by " . $req['borrower_name'] . " (" . $req['borrower_school_id'] . ") exceeded return date (" . $returnFormatted . "). Recommended sanction: " . $conseq['recommended_action'] . ".",
                        'admin_overdue',
                        (int)$req['id']
                    );
                }
            }
        }
    } catch (Exception $e) {
        // Keep resilient
    }
}

function statusBadge($status) {
    $s = strtolower(trim($status));
    $map = [
        'available' => 'badge-available',
        'approved' => 'badge-approved',
        'returned' => 'badge-returned',
        'active' => 'badge-active',
        'good' => 'badge-good',
        'excellent' => 'badge-excellent',
        'pending' => 'badge-pending',
        'borrowed' => 'badge-borrowed',
        'released' => 'badge-released',
        'faculty approval' => 'badge-faculty',
        'overdue' => 'badge-overdue',
        'rejected' => 'badge-rejected',
        'damaged' => 'badge-damaged',
        'lost' => 'badge-lost',
        'under maintenance' => 'badge-maintenance',
        'unavailable' => 'badge-unavailable',
        'cancelled' => 'badge-cancelled',
        'deactivated' => 'badge-deactivated',
        'n/a' => 'badge-unavailable',
    ];
    $class = isset($map[$s]) ? $map[$s] : 'badge-unavailable';
    return '<span class="badge ' . $class . '">' . htmlspecialchars($status) . '</span>';
}

function e($str) {
    return htmlspecialchars($str === null ? '' : $str, ENT_QUOTES, 'UTF-8');
}

function cemsLogo($size = 'md', $showSub = true, $light = false) {
    $cls = 'cems-logo' . ($size === 'lg' ? ' lg' : '') . ($light ? ' light' : '');
    $sub = $showSub ? '<div class="sub">ICT Equipment &amp; Accountability</div>' : '';
    $iconSrc = BASE_URL . 'assets/img/logeq-emblem-transparent.png';
    return <<<HTML
<div class="{$cls}">
  <div class="emblem" style="background:#ffffff;padding:3px;border-radius:8px;box-shadow:0 2px 6px rgba(0,0,0,0.2);display:flex;align-items:center;justify-content:center;">
    <img src="{$iconSrc}" alt="LOGEQ Logo" style="width:100%;height:100%;object-fit:contain;border-radius:4px;" />
  </div>
  <div class="wordmark">
    <div class="title"><span style="color:#ffffff;">LOG</span><span style="color:#F5B82E;">EQ</span></div>
    {$sub}
  </div>
</div>
HTML;
}

/** Simple SVG icons (inline, no external deps) */
function icon($name, $size = 18) {
    $s = $size;
    $icons = [
        'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'package' => '<path d="M16.5 9.4l-9-5.19M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>',
        'clipboard' => '<path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1" ry="1"/>',
        'check' => '<polyline points="20 6 9 17 4 12"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'alert' => '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
        'alert-circle' => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>',
        'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'bell' => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'user' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'history' => '<polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'menu' => '<line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'x' => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
        'map-pin' => '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'plus' => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'phone' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'key' => '<path d="M21 2l-2 2m-1.5 1.5L14 9l-1.5-1.5-2 2L12 11l-2 2H8v2H6v2H4a2 2 0 0 1-2-2V7a5 5 0 0 1 9.9-1H14l1.5-1.5L17 6l1.5-1.5L21 2z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
        'printer' => '<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        'mail' => '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>',
        'file-text' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>',
        'box' => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>',
        'bar-chart-2' => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
        'trending-up' => '<polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/>',
        'pie-chart' => '<path d="M21.21 15.89A10 10 0 1 1 8 2.83"/><path d="M22 12A10 10 0 0 0 12 2v10z"/>',
        'alert-triangle' => '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
        'filter' => '<polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>',
        'edit' => '<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>',
        'chevron-left' => '<polyline points="15 18 9 12 15 6"/>',
        'chevron-right' => '<polyline points="9 18 15 12 9 6"/>',
        'panel-left' => '<rect x="3" y="3" width="18" height="18" rx="2"/><line x1="9" y1="3" x2="9" y2="21"/>',
        'send' => '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
        'git-merge' => '<circle cx="18" cy="18" r="3"/><circle cx="6" cy="6" r="3"/><path d="M6 21V9a9 9 0 0 0 9 9"/>',
        'tag' => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
        'image' => '<rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>',
        'eye' => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off' => '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>',
        'lock' => '<rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'chevron-down' => '<polyline points="6 9 12 15 18 9"/>',
        'help-circle' => '<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
    ];
    $path = isset($icons[$name]) ? $icons[$name] : $icons['package'];
    return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $path . '</svg>';
}

function ensurePenaltySchema(PDO $pdo) {
    try {
        $cols = array_column($pdo->query("DESCRIBE damage_loss_records")->fetchAll(PDO::FETCH_ASSOC), 'Field');
        if (!in_array('violation_type', $cols, true)) {
            $pdo->exec("ALTER TABLE damage_loss_records ADD COLUMN violation_type VARCHAR(100) DEFAULT 'Damage / Loss Incident' AFTER borrowing_request_id");
        }
        if (!in_array('penalty_action', $cols, true)) {
            $pdo->exec("ALTER TABLE damage_loss_records ADD COLUMN penalty_action VARCHAR(150) DEFAULT 'Property Office Assessment' AFTER description");
        }
        if (!in_array('resolution_notes', $cols, true)) {
            $pdo->exec("ALTER TABLE damage_loss_records ADD COLUMN resolution_notes TEXT NULL AFTER penalty_status");
        }
        if (!in_array('resolved_at', $cols, true)) {
            $pdo->exec("ALTER TABLE damage_loss_records ADD COLUMN resolved_at DATETIME NULL AFTER resolution_notes");
        }
    } catch (Exception $e) {
        // Keep resilient
    }
}

function ensureUserProfileSchema(PDO $pdo) {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $cols = array_column($pdo->query("DESCRIBE users")->fetchAll(PDO::FETCH_ASSOC), 'Field');
        if (!in_array('profile_photo', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN profile_photo VARCHAR(255) DEFAULT NULL AFTER status");
        }
    } catch (Exception $e) {
        // Keep resilient
    }
}

/**
 * Ensures the audit_logs table exists for tracking approvals, releases, user changes, and penalties.
 */
function ensureAuditSchema(PDO $pdo): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `audit_logs` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `actor_id` int(11) DEFAULT NULL,
              `actor_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
              `actor_role` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
              `category` enum('approval','release','user','penalty','system') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'system',
              `action` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
              `target_type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
              `target_id` int(11) DEFAULT NULL,
              `target_label` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
              `details` text COLLATE utf8mb4_unicode_ci,
              `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
              `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_audit_cat_time` (`category`,`created_at`),
              KEY `idx_audit_actor` (`actor_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Exception $e) {
        // Keep resilient
    }
}

/**
 * Records an immutable audit trail entry without interrupting core transactions on failure.
 */
function recordAuditLog(PDO $pdo, array $actor, string $category, string $action, string $targetType, ?int $targetId, string $targetLabel, string $details = ''): void {
    try {
        ensureAuditSchema($pdo);
        $validCats = ['approval', 'release', 'user', 'penalty', 'system'];
        if (!in_array($category, $validCats, true)) {
            $category = 'system';
        }
        $actorId = !empty($actor['id']) ? (int)$actor['id'] : null;
        $actorName = trim((string)($actor['full_name'] ?? $actor['name'] ?? 'System'));
        if ($actorName === '') {
            $actorName = 'System';
        }
        $actorRole = trim((string)($actor['role'] ?? 'system'));
        $ip = $_SERVER['REMOTE_ADDR'] ?? (PHP_SAPI === 'cli' ? 'cli' : null);

        $stmt = $pdo->prepare("
            INSERT INTO audit_logs (actor_id, actor_name, actor_role, category, action, target_type, target_id, target_label, details, ip_address)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $actorId,
            substr($actorName, 0, 150),
            substr($actorRole, 0, 30),
            $category,
            substr($action, 0, 60),
            substr($targetType, 0, 40),
            $targetId,
            substr($targetLabel, 0, 150),
            $details !== '' ? $details : null,
            $ip !== null ? substr((string)$ip, 0, 45) : null,
        ]);
    } catch (Exception $e) {
        error_log('[LOGEQ Audit Error] ' . $e->getMessage());
    }
}

function getSystemSettings(PDO $pdo = null) {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $defaults = [
        'campus_name'              => 'USTP Jasaan Campus',
        'office_unit'              => 'Property & Supply Management Unit',
        'academic_year'            => '2025–2026',
        'semester'                 => '1st Semester',
        'designated_custodian'     => 'Roberto Tan',
        'custodian_contact'        => '0917-555-0192 | property.jasaan@ustp.edu.ph',
        'office_hours'             => 'Mon–Fri 8:00 AM – 5:00 PM',
        'max_borrow_hours'         => '8',
        'walkin_max_hours'         => '4',
        'max_active_requests'      => '3',
        'overdue_grace_minutes'    => '15',
        'enforce_faculty_approval' => '1',
        'allow_walkin_borrowing'   => '1',
        'block_unsettled_penalty'  => '1',
        'default_overdue_sanction' => 'Warning / First Offense Notice',
        'penalty_policy_notice'    => 'Borrowers are accountable for late returns, equipment damage, or loss. Violations are recorded by the Property Custodian and must be settled or cleared at the Property Office prior to clearance signing.'
    ];
    if (!$pdo) {
        $pdo = getDBConnection();
    }
    if ($pdo) {
        try {
            $rows = $pdo->query("SELECT setting_key, setting_value FROM system_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
            if ($rows) {
                $defaults = array_merge($defaults, $rows);
            }
        } catch (Exception $e) {
            // Table may not exist yet; use defaults
        }
    }
    $cached = $defaults;
    return $cached;
}

/**
 * Enforces configured System Settings borrowing policies (walk-in toggle, penalty block,
 * max active requests per user, and standard/walk-in duration caps).
 */
function validateBorrowPolicyRules(PDO $pdo, int $userId, int $borrowTs, int $returnTs, bool $isWalkin = false): string {
    $cfg = getSystemSettings($pdo);

    if ($isWalkin && ($cfg['allow_walkin_borrowing'] ?? '1') !== '1') {
        return 'Quick Walk-in borrowing is currently disabled in System Settings.';
    }

    if (($cfg['block_unsettled_penalty'] ?? '1') === '1') {
        try {
            $penStmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM damage_loss_records dlr
                JOIN borrowing_requests br ON dlr.borrowing_request_id = br.id
                WHERE br.user_id = ?
                  AND dlr.penalty_status IN ('Pending Assessment', 'Assessed')
            ");
            $penStmt->execute([$userId]);
            if ((int)$penStmt->fetchColumn() > 0) {
                return 'Borrowing is blocked because this account has an unsettled damage, loss, or overdue violation penalty.';
            }
        } catch (Exception $e) {
            // Keep resilient if table is missing
        }
    }

    $maxActive = max(1, (int)($cfg['max_active_requests'] ?? 3));
    $actStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM borrowing_requests
        WHERE user_id = ?
          AND status IN ('Pending', 'Faculty Approval', 'Approved', 'Borrowed', 'Overdue')
    ");
    $actStmt->execute([$userId]);
    $activeCount = (int)$actStmt->fetchColumn();
    if ($activeCount >= $maxActive) {
        return "Maximum active borrowing limit reached ({$activeCount}/{$maxActive}). Please return or cancel an existing request first.";
    }

    if ($borrowTs > 0 && $returnTs > $borrowTs) {
        $hoursRequested = ($returnTs - $borrowTs) / 3600;
        if ($isWalkin) {
            $maxWalkin = max(1, (int)($cfg['walkin_max_hours'] ?? 4));
            if ($hoursRequested > $maxWalkin) {
                return "Walk-in duration cannot exceed {$maxWalkin} hour(s) per System Settings.";
            }
        } else {
            $maxStd = max(1, (int)($cfg['max_borrow_hours'] ?? 8));
            if ($hoursRequested > $maxStd) {
                return 'Borrowing duration (' . round($hoursRequested, 1) . " hrs) exceeds the campus maximum of {$maxStd} hour(s) set in System Settings.";
            }
        }
    }

    return '';
}

function navItems($role) {
    $nav = [
        ['id' => 'dashboard', 'label' => 'Dashboard', 'href' => BASE_URL . $role . '/dashboard.php', 'icon' => 'dashboard'],
    ];
    
    // Dynamic Badges across all roles
    $pdo = getDBConnection();
    $uid = (int)($_SESSION['user']['id'] ?? 0);
    if (!$uid && !empty($_SESSION['user']['school_id']) && $pdo) {
        try {
            $ustmt = $pdo->prepare("SELECT id FROM users WHERE school_id = ?");
            $ustmt->execute([$_SESSION['user']['school_id']]);
            $uid = (int)$ustmt->fetchColumn();
            if ($uid) {
                $_SESSION['user']['id'] = $uid;
            }
        } catch (Exception $e) {}
    }
    
    $notifCount = 0;
    $studentReqs = 0;
    $facultyApps = 0;
    $custPending = 0;
    $custOverdue = 0;
    $adminPenalties = 0;

    if ($pdo) {
        if ($uid) {
            $notifCount = unreadNotificationCount($pdo, $uid);
        }

        try {
            if ($role === 'student' || $role === 'faculty') {
                if ($uid > 0) {
                    $studentReqs = (int)$pdo->query("
                        SELECT COUNT(*) 
                        FROM borrowing_requests 
                        WHERE user_id = $uid 
                          AND status IN ('Pending', 'Faculty Approval', 'Approved')
                    ")->fetchColumn();
                }
            }
            if ($role === 'faculty' && $uid > 0) {
                // Pending student requests assigned to this faculty awaiting review/endorsement
                $facAppStmt = $pdo->prepare("
                    SELECT COUNT(*) 
                    FROM borrowing_requests 
                    WHERE status = 'Faculty Approval'
                      AND faculty_approval_status = 'Pending'
                      AND (faculty_id = ? OR faculty_id IS NULL)
                ");
                $facAppStmt->execute([$uid]);
                $facultyApps = (int)$facAppStmt->fetchColumn();
            }
            if ($role === 'custodian') {
                // Requests actionable by custodian (regular requests or faculty-approved ones)
                $custPending = (int)$pdo->query("
                    SELECT COUNT(*) 
                    FROM borrowing_requests 
                    WHERE status = 'Pending' 
                      AND (faculty_approval_status IN ('Approved', 'N/A') OR faculty_approval_status IS NULL)
                ")->fetchColumn();
                $custOverdue = (int)$pdo->query("
                    SELECT COUNT(*) 
                    FROM borrowing_requests 
                    WHERE status = 'Overdue'
                ")->fetchColumn();
                $adminPenalties = (int)$pdo->query("
                    SELECT COUNT(*) 
                    FROM damage_loss_records 
                    WHERE penalty_status IN ('Pending Assessment', 'Assessed')
                ")->fetchColumn();
            }
            if ($role === 'admin') {
                $custOverdue = (int)$pdo->query("
                    SELECT COUNT(*) 
                    FROM borrowing_requests 
                    WHERE status = 'Overdue'
                ")->fetchColumn();
                $adminPenalties = (int)$pdo->query("
                    SELECT COUNT(*) 
                    FROM damage_loss_records 
                    WHERE penalty_status IN ('Pending Assessment', 'Assessed')
                ")->fetchColumn();
            }
        } catch (Exception $e) {
            // Keep resilient if table is locking or undergoing schema sync
        }
    }

    if ($role === 'student' || $role === 'faculty') {
        $nav[] = ['id' => 'equipment', 'label' => 'Equipment Catalog', 'href' => BASE_URL . $role . '/equipment.php', 'icon' => 'package'];
        
        $reqItem = ['id' => 'requests', 'label' => 'My Requests', 'href' => BASE_URL . $role . '/requests.php', 'icon' => 'clipboard'];
        if ($studentReqs > 0) { 
            $reqItem['badge'] = $studentReqs; 
            $reqItem['badge_class'] = 'warning'; 
        }
        $nav[] = $reqItem;
        
        $nav[] = ['id' => 'profile', 'label' => 'My Profile', 'href' => BASE_URL . 'common/profile.php', 'icon' => 'user'];
    }
    if ($role === 'faculty') {
        $facItem = ['id' => 'faculty-approvals', 'label' => 'Faculty Approvals', 'href' => BASE_URL . 'faculty/faculty_approval.php', 'icon' => 'check'];
        if ($facultyApps > 0) { 
            $facItem['badge'] = $facultyApps; 
            $facItem['badge_class'] = 'gold'; 
        }
        $nav[] = $facItem;
    }
    if ($role === 'custodian') {
        $nav[] = ['id' => 'inventory', 'label' => 'Inventory Management', 'href' => BASE_URL . 'custodian/inventory.php', 'icon' => 'package'];
        $custReq = ['id' => 'custodian-requests', 'label' => 'Borrowing Management', 'href' => BASE_URL . 'custodian/borrowing_management.php', 'icon' => 'clipboard'];
        if ($custPending > 0) { 
            $custReq['badge'] = $custPending; 
            $custReq['badge_class'] = 'warning'; 
        }
        $nav[] = $custReq;
        
        $overdueItem = ['id' => 'overdue', 'label' => 'Overdue', 'href' => BASE_URL . 'custodian/overdue.php?view=overdue', 'icon' => 'alert'];
        if ($custOverdue > 0) { 
            $overdueItem['badge'] = $custOverdue; 
            $overdueItem['badge_class'] = 'danger'; 
        }
        $nav[] = $overdueItem;

        $penaltyItem = ['id' => 'penalties', 'label' => 'Penalties', 'href' => BASE_URL . 'custodian/overdue.php?view=penalties', 'icon' => 'shield'];
        if ($adminPenalties > 0) {
            $penaltyItem['badge'] = $adminPenalties;
            $penaltyItem['badge_class'] = 'warning';
        }
        $nav[] = $penaltyItem;
        
        $nav[] = ['id' => 'history', 'label' => 'Transaction History', 'href' => BASE_URL . 'common/history.php', 'icon' => 'history'];
        $nav[] = ['id' => 'reports', 'label' => 'Reports', 'href' => BASE_URL . 'admin/reports.php', 'icon' => 'file'];
    }
    if ($role === 'admin') {
        $nav[] = ['id' => 'users', 'label' => 'User Management', 'href' => BASE_URL . 'admin/users.php', 'icon' => 'users'];
        $nav[] = ['id' => 'equipment-admin', 'label' => 'Equipment Management', 'href' => BASE_URL . 'admin/equipment_admin.php', 'icon' => 'package'];
        
        $overdueItem = ['id' => 'overdue', 'label' => 'Overdue', 'href' => BASE_URL . 'custodian/overdue.php?view=overdue', 'icon' => 'alert'];
        if ($custOverdue > 0) { 
            $overdueItem['badge'] = $custOverdue; 
            $overdueItem['badge_class'] = 'danger'; 
        }
        $nav[] = $overdueItem;

        $penaltyItem = ['id' => 'penalties', 'label' => 'Penalties', 'href' => BASE_URL . 'custodian/overdue.php?view=penalties', 'icon' => 'shield'];
        if ($adminPenalties > 0) {
            $penaltyItem['badge'] = $adminPenalties;
            $penaltyItem['badge_class'] = 'warning';
        }
        $nav[] = $penaltyItem;
        
        $nav[] = ['id' => 'reports', 'label' => 'Reports', 'href' => BASE_URL . 'admin/reports.php', 'icon' => 'file'];
        $nav[] = ['id' => 'settings', 'label' => 'System Settings', 'href' => BASE_URL . 'admin/settings.php', 'icon' => 'settings'];
    }

    return $nav;
}



