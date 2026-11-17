<?php
/**
 * LOGEQ - PHPMailer Notification Service
 * USTP Jasaan Campus
 * Enterprise email dispatch gateway with safe SMTP fallback and institutional branding.
 */

require_once __DIR__ . '/../core/config.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/phpmailer/Exception.php';
require_once __DIR__ . '/phpmailer/PHPMailer.php';
require_once __DIR__ . '/phpmailer/SMTP.php';

/**
 * Log mail transactions to logs/mail.log for audit trails and debugging.
 */
function logMailTransaction($status, $to, $subject, $extra = '') {
    $logFile = defined('MAIL_LOG_FILE') ? MAIL_LOG_FILE : __DIR__ . '/../logs/mail.log';
    $dir = dirname($logFile);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $timestamp = date('Y-m-d H:i:s');
    $line = "[{$timestamp}] [{$status}] To: <{$to}> | Subj: \"{$subject}\"";
    if ($extra) {
        $line .= " | Detail: {$extra}";
    }
    $line .= PHP_EOL;
    @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}

/**
 * Generates official LOGEQ responsive HTML email template.
 */
function buildEquoraEmailHtml($title, $greetingName, $leadText, array $detailItems = [], $actionUrl = null, $actionLabel = null, $footerNote = null) {
    $appName = defined('APP_NAME') ? APP_NAME : 'LOGEQ';
    $campus = defined('CAMPUS_NAME') ? CAMPUS_NAME : 'USTP Jasaan Campus';
    
    $rowsHtml = '';
    if (!empty($detailItems)) {
        $rowsHtml .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse; margin:20px 0; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; overflow:hidden;">';
        foreach ($detailItems as $k => $v) {
            $rowsHtml .= '<tr>';
            $rowsHtml .= '<td style="padding:9px 14px; font-size:12px; font-weight:700; color:#64748b; text-transform:uppercase; border-bottom:1px solid #e2e8f0; width:35%; vertical-align:top;">' . htmlspecialchars($k) . '</td>';
            $rowsHtml .= '<td style="padding:9px 14px; font-size:13px; font-weight:600; color:#0f172a; border-bottom:1px solid #e2e8f0;">' . $v . '</td>';
            $rowsHtml .= '</tr>';
        }
        $rowsHtml .= '</table>';
    }

    $btnHtml = '';
    if ($actionUrl && $actionLabel) {
        $btnHtml = '
        <div style="text-align:center; margin:26px 0 16px 0;">
          <a href="' . htmlspecialchars($actionUrl) . '" target="_blank" style="background:#1769D2; color:#ffffff; font-weight:700; font-size:13.5px; text-decoration:none; padding:11px 24px; border-radius:6px; display:inline-block; letter-spacing:0.3px; box-shadow:0 2px 4px rgba(23,105,210,0.25);">
            ' . htmlspecialchars($actionLabel) . ' &rarr;
          </a>
        </div>';
    }

    $footerText = $footerNote ? '<p style="margin:14px 0 0 0; font-size:12px; color:#64748b; line-height:1.5;">' . $footerNote . '</p>' : '';

    return '<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>' . htmlspecialchars($title) . '</title>
</head>
<body style="margin:0; padding:0; background-color:#f1f5f9; font-family:-apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif; color:#0f172a; -webkit-font-smoothing:antialiased;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f9; padding:28px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:580px; background:#ffffff; border-radius:12px; overflow:hidden; border:1px solid #e2e8f0; box-shadow:0 4px 14px rgba(15,23,42,0.06);">
          
          <!-- Header Bar -->
          <tr>
            <td style="background:#080C16; padding:22px 28px; text-align:left; border-bottom:3.5px solid #F5B82E;">
              <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                <tr>
                  <td>
                    <div style="color:#F5B82E; font-size:11px; font-weight:800; letter-spacing:1.5px; text-transform:uppercase;">' . htmlspecialchars($campus) . '</div>
                    <div style="color:#ffffff; font-size:20px; font-weight:900; letter-spacing:0.5px; margin-top:2px;">LOG<span style="color:#F5B82E;">EQ</span> <span style="font-weight:400; font-size:13px; color:#cbd5e1;">&bull; ICT Equipment Services</span></div>
                  </td>
                  <td align="right">
                    <span style="display:inline-block; background:rgba(245,184,46,0.18); border:1px solid #F5B82E; color:#F5B82E; font-size:11px; font-weight:700; padding:4px 10px; border-radius:999px;">OFFICIAL NOTICE</span>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Main Body -->
          <tr>
            <td style="padding:28px 28px 22px 28px;">
              <h2 style="margin:0 0 14px 0; font-size:17px; font-weight:800; color:#080C16;">' . htmlspecialchars($title) . '</h2>
              <p style="margin:0 0 14px 0; font-size:14px; line-height:1.6; color:#334155;">
                Hello <strong>' . htmlspecialchars($greetingName) . '</strong>,
              </p>
              <div style="font-size:13.5px; line-height:1.6; color:#334155;">
                ' . $leadText . '
              </div>

              ' . $rowsHtml . '
              ' . $btnHtml . '
              ' . $footerText . '
            </td>
          </tr>

          <!-- Footer -->
          <tr>
            <td style="background:#f8fafc; padding:18px 28px; border-top:1px solid #e2e8f0; font-size:11px; color:#64748b; text-align:center; line-height:1.5;">
              <div>This is an automated institutional notification from <strong>LOGEQ</strong> &bull; ' . htmlspecialchars($campus) . '.</div>
              <div style="margin-top:4px;">Please do not reply directly to this email. For inquiries, visit the ICT Equipment Property Custodian Office.</div>
            </td>
          </tr>

        </table>
      </td>
    </tr>
  </table>
</body>
</html>';
}

/**
 * Dispatches an email using PHPMailer SMTP with graceful simulation fallback.
 * Returns true if sent or simulated successfully, false on error.
 */
function sendEquoraEmail($toEmail, $toName, $subject, $htmlBody, $altBody = '') {
    if (!defined('MAIL_ENABLED') || !MAIL_ENABLED) {
        logMailTransaction('DISABLED', $toEmail, $subject, 'MAIL_ENABLED is false in config.php');
        return false;
    }

    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        logMailTransaction('INVALID_EMAIL', $toEmail, $subject, 'Recipient email format is invalid');
        return false;
    }

    $host = defined('MAIL_HOST') ? MAIL_HOST : 'smtp.gmail.com';
    $port = defined('MAIL_PORT') ? MAIL_PORT : 587;
    $encryption = defined('MAIL_ENCRYPTION') ? MAIL_ENCRYPTION : 'tls';
    $username = defined('MAIL_USERNAME') ? MAIL_USERNAME : '';
    $password = defined('MAIL_PASSWORD') ? MAIL_PASSWORD : '';
    $fromAddress = defined('MAIL_FROM_ADDRESS') ? MAIL_FROM_ADDRESS : 'cems.ustp@gmail.com';
    $fromName = defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : 'LOGEQ – USTP ICT Equipment Services';

    // If password is not configured yet (e.g. initial setup or offline defense simulation),
    // safely simulate and log without throwing exceptions.
    if (empty($password)) {
        logMailTransaction('SIMULATED', $toEmail, $subject, 'SMTP password not set in config.php; email simulated successfully for offline presentation');
        return true;
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = $host;
        $mail->SMTPAuth   = true;
        $mail->Username   = $username;
        $mail->Password   = $password;
        $mail->SMTPSecure = ($encryption === 'ssl') ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = $port;
        $mail->Timeout    = 6; // Quick timeout to prevent UI lag if internet drops

        $mail->CharSet    = 'UTF-8';
        $mail->setFrom($fromAddress, $fromName);
        $mail->addAddress($toEmail, $toName);
        $mail->addReplyTo($fromAddress, $fromName);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = $altBody ?: strip_tags($htmlBody);

        $mail->send();
        logMailTransaction('SENT_SMTP', $toEmail, $subject, "Delivered via {$host}:{$port}");
        return true;
    } catch (Exception $e) {
        logMailTransaction('FAILED_SMTP', $toEmail, $subject, $mail->ErrorInfo ?: $e->getMessage());
        return false;
    } catch (\Throwable $t) {
        logMailTransaction('FAILED_THROWABLE', $toEmail, $subject, $t->getMessage());
        return false;
    }
}

/**
 * Event: Borrower submitted a request.
 * Notifies endorser faculty (if restricted) or property custodian.
 */
function notifyBorrowRequestSubmitted($pdo, $requestId) {
    if (!$pdo || !$requestId) return;
    try {
        $stmt = $pdo->prepare("
            SELECT br.*, 
                   u.full_name AS borrower_name, u.school_id, u.email AS borrower_email,
                   e.name AS equipment_name, e.code AS eq_code, e.restriction AS eq_restriction,
                   f.full_name AS faculty_name, f.email AS faculty_email
            FROM borrowing_requests br
            JOIN users u ON br.user_id = u.id
            JOIN equipment e ON br.equipment_id = e.id
            LEFT JOIN users f ON br.faculty_id = f.id
            WHERE br.id = ?
        ");
        $stmt->execute([(int)$requestId]);
        $r = $stmt->fetch();
        if (!$r) return;

        // 1. If faculty endorsement required, notify faculty
        $needsFaculty = ($r['faculty_approval_status'] === 'Pending' || stripos((string)($r['eq_restriction'] ?? ''), 'Faculty') !== false);
        if ($needsFaculty && !empty($r['faculty_email'])) {
            $subj = "Action Required: Borrowing Endorsement for " . $r['borrower_name'] . " (" . $r['request_code'] . ")";
            $lead = "Student <strong>" . htmlspecialchars($r['borrower_name']) . "</strong> has requested laboratory equipment requiring your endorsement before release by the Custodian.";
            $details = [
                'Request Code' => htmlspecialchars($r['request_code']),
                'Borrower'     => htmlspecialchars($r['borrower_name']) . " (" . htmlspecialchars($r['school_id']) . ")",
                'Equipment'    => htmlspecialchars($r['equipment_name']) . " (" . htmlspecialchars($r['eq_code']) . ") x" . (int)$r['quantity'],
                'Room / Lab'   => htmlspecialchars($r['room_destination'] ?: 'Main Campus'),
                'Return Due'   => date('M j, Y h:i A', strtotime($r['expected_return_date'])),
                'Purpose'      => htmlspecialchars($r['purpose'])
            ];
            $actionUrl = function_exists('appPublicUrl') ? appPublicUrl('faculty/faculty_approval.php') : (BASE_URL . 'faculty/faculty_approval.php');
            $html = buildEquoraEmailHtml("Equipment Borrowing Endorsement", $r['faculty_name'], $lead, $details, $actionUrl, "Review & Endorse Request");
            sendEquoraEmail($r['faculty_email'], $r['faculty_name'], $subj, $html);
        }

        // 2. Notify borrower of successful receipt
        if (!empty($r['borrower_email'])) {
            $subj = "Request Received: " . $r['equipment_name'] . " (" . $r['request_code'] . ")";
            $lead = "Your request for <strong>" . htmlspecialchars($r['equipment_name']) . "</strong> has been recorded in the LOGEQ system and is queued for verification.";
            $details = [
                'Transaction ID'  => htmlspecialchars($r['request_code']),
                'Equipment'       => htmlspecialchars($r['equipment_name']) . " x" . (int)$r['quantity'],
                'Room Location'   => htmlspecialchars($r['room_destination'] ?: 'On Campus'),
                'Schedule Due'    => date('M j, Y h:i A', strtotime($r['expected_return_date'])),
                'Current Status'  => '<span style="color:#d97706; font-weight:700;">' . htmlspecialchars($r['status']) . '</span>'
            ];
            $actionUrl = function_exists('appPublicUrl') ? appPublicUrl('student/requests.php') : (BASE_URL . 'student/requests.php');
            $html = buildEquoraEmailHtml("Borrowing Request Queued", $r['borrower_name'], $lead, $details, $actionUrl, "Track Request Status");
            sendEquoraEmail($r['borrower_email'], $r['borrower_name'], $subj, $html);
        }
    } catch (\Throwable $e) {
        logMailTransaction('ERROR_HOOK', 'internal', 'notifyBorrowRequestSubmitted', $e->getMessage());
    }
}

/**
 * Event: Custodian or Faculty approved or rejected request.
 */
function notifyBorrowRequestDecision($pdo, $requestId, $decision, $remarks = '') {
    if (!$pdo || !$requestId) return;
    try {
        $stmt = $pdo->prepare("
            SELECT br.*, 
                   u.full_name AS borrower_name, u.school_id, u.email AS borrower_email,
                   e.name AS equipment_name, e.code AS eq_code
            FROM borrowing_requests br
            JOIN users u ON br.user_id = u.id
            JOIN equipment e ON br.equipment_id = e.id
            WHERE br.id = ?
        ");
        $stmt->execute([(int)$requestId]);
        $r = $stmt->fetch();
        if (!$r || empty($r['borrower_email'])) return;

        if ($decision === 'Approved') {
            $subj = "READY FOR PICKUP: " . $r['equipment_name'] . " (" . $r['request_code'] . ")";
            $lead = "Good news! Your borrowing request has been <strong>APPROVED</strong>. You may now present your student ID at the Laboratory Custodian Desk to claim your equipment.";
            $details = [
                'Claim Slip Code' => '<strong style="color:#1769D2; font-family:monospace; font-size:14px;">' . htmlspecialchars($r['request_code']) . '</strong>',
                'Item Description'=> htmlspecialchars($r['equipment_name']) . " x" . (int)$r['quantity'],
                'Pickup Location' => 'Laboratory Custodian Desk',
                'Return Deadline' => date('M j, Y h:i A', strtotime($r['expected_return_date'])),
                'Remarks'         => htmlspecialchars($remarks ?: 'Approved for immediate issuance')
            ];
            $actionUrl = function_exists('appPublicUrl') ? appPublicUrl('student/requests.php') : (BASE_URL . 'student/requests.php');
            $html = buildEquoraEmailHtml("Request Approved – Ready for Pickup", $r['borrower_name'], $lead, $details, $actionUrl, "View Claim Slip");
            sendEquoraEmail($r['borrower_email'], $r['borrower_name'], $subj, $html);
        } elseif ($decision === 'Rejected') {
            $subj = "Request Update: " . $r['equipment_name'] . " (" . $r['request_code'] . ")";
            $lead = "We regret to inform you that your request for <strong>" . htmlspecialchars($r['equipment_name']) . "</strong> was not approved at this time.";
            $details = [
                'Request Code' => htmlspecialchars($r['request_code']),
                'Item'         => htmlspecialchars($r['equipment_name']),
                'Decision'     => '<span style="color:#dc2626; font-weight:700;">Disapproved / Rejected</span>',
                'Reason/Notes' => htmlspecialchars($remarks ?: 'Schedule conflict or inventory unavailability')
            ];
            $actionUrl = function_exists('appPublicUrl') ? appPublicUrl('student/requests.php') : (BASE_URL . 'student/requests.php');
            $html = buildEquoraEmailHtml("Borrowing Request Notice", $r['borrower_name'], $lead, $details, $actionUrl, "Review Account Dashboard");
            sendEquoraEmail($r['borrower_email'], $r['borrower_name'], $subj, $html);
        }
    } catch (\Throwable $e) {
        logMailTransaction('ERROR_HOOK', 'internal', 'notifyBorrowRequestDecision', $e->getMessage());
    }
}

/**
 * Event: Custodian released equipment to borrower.
 */
function notifyEquipmentReleased($pdo, $requestId) {
    if (!$pdo || !$requestId) return;
    try {
        $stmt = $pdo->prepare("
            SELECT br.*, 
                   u.full_name AS borrower_name, u.school_id, u.email AS borrower_email,
                   e.name AS equipment_name, e.code AS eq_code
            FROM borrowing_requests br
            JOIN users u ON br.user_id = u.id
            JOIN equipment e ON br.equipment_id = e.id
            WHERE br.id = ?
        ");
        $stmt->execute([(int)$requestId]);
        $r = $stmt->fetch();
        if (!$r || empty($r['borrower_email'])) return;

        $subj = "Equipment Released: " . $r['equipment_name'] . " (Due: " . date('M j, h:i A', strtotime($r['expected_return_date'])) . ")";
        $lead = "You have successfully received <strong>" . htmlspecialchars($r['equipment_name']) . "</strong> from the Custodian desk. Please maintain the item in good working order.";
        $details = [
            'Release Serial'   => htmlspecialchars($r['released_serial'] ?: 'Standard Assigned Unit'),
            'Equipment'        => htmlspecialchars($r['equipment_name']) . " (" . htmlspecialchars($r['eq_code']) . ")",
            'Room Destination' => htmlspecialchars($r['room_destination'] ?: 'Main Campus Facilities'),
            'Released At'      => date('M j, Y h:i A', strtotime($r['released_at'] ?: 'now')),
            'Strict Due Date'  => '<strong style="color:#dc2626;">' . date('M j, Y h:i A', strtotime($r['expected_return_date'])) . '</strong>'
        ];
        $actionUrl = function_exists('appPublicUrl') ? appPublicUrl('student/requests.php') : (BASE_URL . 'student/requests.php');
        $html = buildEquoraEmailHtml("Official Equipment Release Receipt", $r['borrower_name'], $lead, $details, $actionUrl, "View Active Loans", "Notice: Please return the equipment on or before the due timestamp to avoid overdue sanctions and late fines.");
        sendEquoraEmail($r['borrower_email'], $r['borrower_name'], $subj, $html);
    } catch (\Throwable $e) {
        logMailTransaction('ERROR_HOOK', 'internal', 'notifyEquipmentReleased', $e->getMessage());
    }
}

/**
 * Event: Custodian received and returned equipment.
 */
function notifyEquipmentReturned($pdo, $requestId) {
    if (!$pdo || !$requestId) return;
    try {
        $stmt = $pdo->prepare("
            SELECT br.*, 
                   u.full_name AS borrower_name, u.school_id, u.email AS borrower_email,
                   e.name AS equipment_name, e.code AS eq_code
            FROM borrowing_requests br
            JOIN users u ON br.user_id = u.id
            JOIN equipment e ON br.equipment_id = e.id
            WHERE br.id = ?
        ");
        $stmt->execute([(int)$requestId]);
        $r = $stmt->fetch();
        if (!$r || empty($r['borrower_email'])) return;

        $subj = "Return Clearance: " . $r['equipment_name'] . " (" . $r['request_code'] . ")";
        $lead = "Thank you! Your borrowed equipment <strong>" . htmlspecialchars($r['equipment_name']) . "</strong> has been officially inspected and checked in by the Custodian.";
        $details = [
            'Transaction Code' => htmlspecialchars($r['request_code']),
            'Equipment'        => htmlspecialchars($r['equipment_name']),
            'Return Timestamp' => date('M j, Y h:i A', strtotime($r['actual_return_date'] ?: 'now')),
            'Condition Logged' => htmlspecialchars($r['condition_after'] ?: 'Good / Operational'),
            'Accountability'   => '<span style="color:#059669; font-weight:700;">Officially Cleared</span>'
        ];
        $actionUrl = function_exists('appPublicUrl') ? appPublicUrl('common/history.php') : (BASE_URL . 'common/history.php');
        $html = buildEquoraEmailHtml("Equipment Return Clearance", $r['borrower_name'], $lead, $details, $actionUrl, "View Loan History");
        sendEquoraEmail($r['borrower_email'], $r['borrower_name'], $subj, $html);
    } catch (\Throwable $e) {
        logMailTransaction('ERROR_HOOK', 'internal', 'notifyEquipmentReturned', $e->getMessage());
    }
}

/**
 * Event: Overdue or Return Deadline approaching alarm.
 */
function notifyOverdueAlarmEmail($pdo, $requestId, $type = 'overdue') {
    if (!$pdo || !$requestId) return false;
    try {
        $stmt = $pdo->prepare("
            SELECT br.*, 
                   u.full_name AS borrower_name, u.school_id, u.email AS borrower_email, u.phone AS borrower_phone,
                   e.name AS equipment_name, e.code AS eq_code, e.category AS eq_cat, e.restriction AS eq_restriction
            FROM borrowing_requests br
            JOIN users u ON br.user_id = u.id
            JOIN equipment e ON br.equipment_id = e.id
            WHERE br.id = ?
        ");
        $stmt->execute([(int)$requestId]);
        $r = $stmt->fetch();
        if (!$r || empty($r['borrower_email'])) {
            logMailTransaction('SKIPPED', 'unknown', 'Overdue Alarm (' . $requestId . ')', 'Borrower record or email address not found');
            return false;
        }

        if ($type === 'overdue') {
            $sanctionPolicyText = 'Subject to USTP Property Office non-monetary overdue sanction guidelines.';
            if (function_exists('calculateOverdueConsequence')) {
                $conseq = calculateOverdueConsequence(
                    $r['expected_return_date'],
                    $r['eq_cat'] ?? '',
                    $r['eq_restriction'] ?? 'Standard',
                    $r['borrow_type'] ?? 'standard'
                );
                $sanctionPolicyText = htmlspecialchars($conseq['recommended_action']) . ' (' . htmlspecialchars($conseq['duration_label']) . ')';
            }
            $subj = "URGENT OVERDUE ALARM: " . $r['equipment_name'] . " (" . $r['request_code'] . ")";
            $lead = "Our records indicate that you have <strong>EXCEEDED</strong> the scheduled return deadline for <strong>" . htmlspecialchars($r['equipment_name']) . "</strong>. Please return the equipment immediately to the Custodian office to avoid escalating institutional sanctions.";
            $details = [
                'Item In Possession' => htmlspecialchars($r['equipment_name']) . " (" . htmlspecialchars($r['eq_code']) . ")",
                'Scheduled Due Date' => '<span style="color:#dc2626; font-weight:700;">' . date('M j, Y h:i A', strtotime($r['expected_return_date'])) . '</span>',
                'Status'             => '<span style="color:#dc2626; font-weight:800; text-transform:uppercase;">OVERDUE</span>',
                'Assigned Location'  => htmlspecialchars($r['room_destination'] ?: 'Main Campus'),
                'Sanction Policy'    => $sanctionPolicyText
            ];
            $actionUrl = function_exists('appPublicUrl') ? appPublicUrl('student/requests.php') : (BASE_URL . 'student/requests.php');
            $html = buildEquoraEmailHtml("Immediate Action Required: Overdue Asset", $r['borrower_name'], $lead, $details, $actionUrl, "Check Overdue Account");
            return (bool)sendEquoraEmail($r['borrower_email'], $r['borrower_name'], $subj, $html);
        } else {
            // Due soon reminder (approaching deadline)
            $subj = "Return Deadline Reminder: " . $r['equipment_name'] . " due soon";
            $lead = "This is a courtesy reminder that your borrowed equipment <strong>" . htmlspecialchars($r['equipment_name']) . "</strong> is due for return within 24 hours.";
            $details = [
                'Equipment'        => htmlspecialchars($r['equipment_name']),
                'Expected Return'  => '<strong style="color:#0284c7;">' . date('M j, Y h:i A', strtotime($r['expected_return_date'])) . '</strong>',
                'Assigned Room'    => htmlspecialchars($r['room_destination'] ?: 'Campus premises')
            ];
            $actionUrl = function_exists('appPublicUrl') ? appPublicUrl('student/requests.php') : (BASE_URL . 'student/requests.php');
            $html = buildEquoraEmailHtml("Upcoming Equipment Return Deadline", $r['borrower_name'], $lead, $details, $actionUrl, "View Loan Details");
            return (bool)sendEquoraEmail($r['borrower_email'], $r['borrower_name'], $subj, $html);
        }
    } catch (\Throwable $e) {
        logMailTransaction('ERROR_HOOK', 'internal', 'notifyOverdueAlarmEmail', $e->getMessage());
        return false;
    }
}
