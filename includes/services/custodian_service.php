<?php
/**
 * Custodian Service Layer
 * Encapsulates borrowing workflow mutations, overdue tracking, and penalty management.
 */

function fetchCustodianBorrowingRequestById(PDO $pdo, int $reqId) {
    $stmt = $pdo->prepare("
        SELECT br.*, u.full_name as user_name, e.name as equipment_name, e.code as equipment_code
        FROM borrowing_requests br
        JOIN users u ON br.user_id = u.id
        JOIN equipment e ON br.equipment_id = e.id
        WHERE br.id = ?
    ");
    $stmt->execute([$reqId]);
    return $stmt->fetch();
}

function normalizeCustodianPenaltyEnum(string $rawPenalty, string $fallback = 'No Penalty'): string {
    if (stripos($rawPenalty, 'Pending') !== false) {
        return 'Pending Assessment';
    }
    if (stripos($rawPenalty, 'Assessed') !== false) {
        return 'Assessed';
    }
    if (stripos($rawPenalty, 'Settled') !== false) {
        return 'Settled';
    }
    if (stripos($rawPenalty, 'No Penalty') !== false) {
        return 'No Penalty';
    }
    return $fallback;
}

/**
 * Validates equipment condition against an explicit whitelist, returning null when invalid.
 */
function validateCustodianCondition(?string $raw, array $allowed): ?string {
    $val = trim((string)($raw ?? ''));
    return in_array($val, $allowed, true) ? $val : null;
}

function resolveCustodianPenaltyAction(string $rawAction, string $otherAction): string {
    $resolved = ($rawAction === 'Others' && trim($otherAction) !== '') ? trim($otherAction) : trim($rawAction);
    return $resolved !== '' ? $resolved : 'Warning / First Offense Notice';
}

function recordCustodianDamageLossIncident(
    PDO $pdo,
    int $reqId,
    string $violationType,
    string $description,
    string $penaltyAction,
    string $penaltyStatus,
    ?string $resolutionNotes,
    string $recordedBy
): string {
    $recordCode = generateRecordCode($pdo, 'DLR');
    $resolvedAt = ($penaltyStatus === 'Settled' || $penaltyStatus === 'No Penalty') ? date('Y-m-d H:i:s') : null;

    $stmtDlr = $pdo->prepare("
        INSERT INTO damage_loss_records
        (record_code, borrowing_request_id, violation_type, description, penalty_action, penalty_status, resolution_notes, resolved_at, recorded_by, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $stmtDlr->execute([
        $recordCode,
        $reqId,
        $violationType,
        $description,
        $penaltyAction,
        $penaltyStatus,
        ($resolutionNotes !== null && $resolutionNotes !== '') ? $resolutionNotes : null,
        $resolvedAt,
        $recordedBy,
    ]);

    return $recordCode;
}

/**
 * Logs equipment stock or condition movements to inventory_logs during release and return transactions.
 */
function recordEquipmentInventoryLog(PDO $pdo, int $equipmentId, string $actionType, int $qtyChanged, string $notes, int $performedBy): void {
    try {
        $qStmt = $pdo->prepare('SELECT available_quantity FROM equipment WHERE id = ?');
        $qStmt->execute([$equipmentId]);
        $newQty = (int)$qStmt->fetchColumn();
        if ($actionType === 'Stock Out') {
            $prevQty = $newQty + $qtyChanged;
        } elseif ($actionType === 'Stock In') {
            $prevQty = max(0, $newQty - $qtyChanged);
        } else {
            $prevQty = $newQty;
            $qtyChanged = 0;
        }
        $logStmt = $pdo->prepare('INSERT INTO inventory_logs (equipment_id, action_type, quantity_changed, previous_quantity, new_quantity, notes, performed_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $logStmt->execute([$equipmentId, $actionType, $qtyChanged, $prevQty, $newQty, $notes, $performedBy]);
    } catch (Exception $e) {
        error_log('[LOGEQ Inventory Log Error] ' . $e->getMessage());
    }
}

function processWalkinBorrowAction(PDO $pdo, array $currentUser, array $post): array {
    $borrowerId = (int)($post['borrower_id'] ?? 0);
    $equipmentId = (int)($post['equipment_id'] ?? 0);
    $walkinFacultyId = !empty($post['walkin_faculty_id']) ? (int)$post['walkin_faculty_id'] : null;
    $quantity = max(1, (int)($post['quantity'] ?? 1));
    $room = trim($post['room_destination'] ?? '');
    $durationHours = max(1, (int)($post['duration_hours'] ?? 2));
    $purpose = trim($post['purpose'] ?? 'Classroom/Laboratory Session');
    $serial = trim($post['released_serial'] ?? '');
    $condition = validateCustodianCondition($post['condition_before'] ?? 'Good', ['Good', 'Minor Damage', 'Major Damage']) ?? 'Good';

    if (!$borrowerId || !$equipmentId) {
        return ['', 'Please select both a registered borrower and an available item.'];
    }
    if ($room === '') {
        return ['', 'Please specify the classroom or laboratory location (Room Destination).'];
    }

    $uStmt = $pdo->prepare("SELECT id, full_name, school_id, role, phone, status FROM users WHERE id = ?");
    $uStmt->execute([$borrowerId]);
    $borrower = $uStmt->fetch();

    $eStmt = $pdo->prepare("SELECT id, name, code, available_quantity, restriction FROM equipment WHERE id = ?");
    $eStmt->execute([$equipmentId]);
    $eq = $eStmt->fetch();

    $sysCfg = getSystemSettings($pdo);
    $enforceFaculty = (($sysCfg['enforce_faculty_approval'] ?? '1') === '1');
    $needsFacAuth = $enforceFaculty && $borrower && strtolower($borrower['role']) === 'student' && stripos((string)($eq['restriction'] ?? ''), 'Faculty') !== false;

    if (!$borrower || $borrower['status'] !== 'active') {
        return ['', 'The selected borrower is not active or does not exist.'];
    }
    if (!$eq) {
        return ['', 'The selected equipment was not found.'];
    }
    $policyErr = validateBorrowPolicyRules($pdo, $borrowerId, time(), time() + ($durationHours * 3600), true);
    if ($policyErr !== '') {
        return ['', $policyErr];
    }
    if ((int)$eq['available_quantity'] < $quantity) {
        return ['', 'Insufficient available quantity for ' . $eq['name'] . '. Available: ' . $eq['available_quantity']];
    }
    if ($needsFacAuth && !$walkinFacultyId) {
        return ['', 'This item (' . $eq['name'] . ') requires Faculty Authorization for students. Please select the Instructing / Authorizing Faculty member.'];
    }

    $code = generateTransactionCode($pdo);
    $serialVal = $serial !== '' ? $serial : $eq['code'];
    $facStatus = $walkinFacultyId ? 'Approved' : 'N/A';
    $facRemarks = $walkinFacultyId ? 'Walk-in counter checkout: Student instructed/authorized by supervising faculty.' : null;

    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare("
            INSERT INTO borrowing_requests (
                request_code, borrow_type, user_id, equipment_id, quantity,
                purpose, room_destination, request_date, borrow_date, expected_return_date,
                status, faculty_id, faculty_approval_status, faculty_approval_date, faculty_remarks,
                custodian_approval_status, custodian_id, custodian_approval_date,
                released_by, released_at, condition_before, released_serial, terms_accepted
            ) VALUES (
                ?, 'temporary', ?, ?, ?,
                ?, ?, NOW(), NOW(), DATE_ADD(NOW(), INTERVAL ? HOUR),
                'Borrowed', ?, ?, CASE WHEN ? IS NOT NULL THEN NOW() ELSE NULL END, ?,
                'Approved', ?, NOW(),
                ?, NOW(), ?, ?, 1
            )
        ");
        $ins->execute([
            $code, $borrowerId, $equipmentId, $quantity,
            $purpose, $room, $durationHours,
            $walkinFacultyId, $facStatus, $walkinFacultyId, $facRemarks,
            $currentUser['id'],
            $currentUser['id'], $condition, $serialVal
        ]);
        $newReqId = (int)$pdo->lastInsertId();

        // Concurrency guard: prevent negative available stock
        $stockStmt = $pdo->prepare("UPDATE equipment SET available_quantity = available_quantity - ? WHERE id = ? AND available_quantity >= ?");
        $stockStmt->execute([$quantity, $equipmentId, $quantity]);
        if ($stockStmt->rowCount() === 0) {
            throw new Exception('Insufficient stock available for this equipment. It may have just been checked out by another transaction.');
        }

        recordEquipmentInventoryLog(
            $pdo,
            $equipmentId,
            'Stock Out',
            $quantity,
            'Walk-in checkout (' . $code . ') to ' . $borrower['full_name'] . ' (' . $room . ')',
            (int)($currentUser['id'] ?? 1)
        );

        $pdo->commit();

        createNotification(
            $pdo,
            $borrowerId,
            'Walk-in Equipment Released: ' . $code,
            'You have checked out ' . $quantity . 'x ' . $eq['name'] . ' for ' . $room . '. Return deadline: ' . $durationHours . ' hour(s).',
            'released',
            $newReqId
        );

        if ($walkinFacultyId) {
            createNotification(
                $pdo,
                $walkinFacultyId,
                'Walk-in Checkout Under Your Name: ' . $code,
                'Student ' . $borrower['full_name'] . ' checked out ' . $quantity . 'x ' . $eq['name'] . ' for ' . $room . ' under your instruction.',
                'faculty_approved',
                $newReqId
            );
        }

        notifyEquipmentReleased($pdo, $newReqId);
        recordAuditLog($pdo, $currentUser, 'release', 'WALKIN_CHECKOUT', 'borrowing_request', $newReqId, $code, 'Walk-in checkout: ' . $quantity . 'x ' . $eq['name'] . ' to ' . $borrower['full_name'] . ' (' . $room . ')');
        return ['Temporary walk-in checkout completed for ' . $borrower['full_name'] . ' (' . $code . '). Expected return in ' . $durationHours . ' hour(s).', ''];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['', formatSafeError($e, 'Failed to process walk-in checkout')];
    }
}

function handleCustodianBorrowingPost(?PDO $pdo, array $currentUser): array {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['action']) || !$pdo) {
        return ['', ''];
    }
    requireCsrfToken();

    $action = $_POST['action'];
    $reqId = (int)($_POST['request_id'] ?? 0);

    if ($action === 'quick_walkin_borrow') {
        return processWalkinBorrowAction($pdo, $currentUser, $_POST);
    }

    $req = fetchCustodianBorrowingRequestById($pdo, $reqId);
    if (!$req) {
        return ['', ''];
    }

    if ($action === 'approve_custodian' && $req['status'] === 'Pending') {
        $pdo->prepare("UPDATE borrowing_requests SET status = 'Approved', custodian_approval_status = 'Approved', custodian_id = ?, custodian_approval_date = NOW() WHERE id = ?")
            ->execute([$currentUser['id'], $reqId]);
        createNotification(
            $pdo,
            (int)$req['user_id'],
            'Request Approved: ' . $req['request_code'],
            'Your request for ' . $req['equipment_name'] . ' has been approved. You may pick it up at the custodian office.',
            'custodian_approved',
            $reqId
        );
        notifyBorrowRequestDecision($pdo, $reqId, 'Approved', 'Ready for physical release at Custodian Desk');
        recordAuditLog($pdo, $currentUser, 'approval', 'CUSTODIAN_APPROVE', 'borrowing_request', $reqId, $req['request_code'], 'Approved ' . $req['equipment_name'] . ' for ' . $req['user_name']);
        return ['Request approved. It is now ready for physical release.', ''];
    }

    if ($action === 'reject_custodian' && $req['status'] === 'Pending') {
        $remarks = trim($_POST['remarks'] ?? '');
        $pdo->prepare("UPDATE borrowing_requests SET status = 'Rejected', custodian_approval_status = 'Rejected', custodian_remarks = ?, custodian_id = ?, custodian_approval_date = NOW() WHERE id = ?")
            ->execute([$remarks, $currentUser['id'], $reqId]);
        createNotification(
            $pdo,
            (int)$req['user_id'],
            'Request Rejected: ' . $req['request_code'],
            'Your request for ' . $req['equipment_name'] . ' was rejected.' . ($remarks !== '' ? ' Remarks: ' . $remarks : ''),
            'custodian_rejected',
            $reqId
        );
        notifyBorrowRequestDecision($pdo, $reqId, 'Rejected', $remarks);
        recordAuditLog($pdo, $currentUser, 'approval', 'CUSTODIAN_REJECT', 'borrowing_request', $reqId, $req['request_code'], 'Rejected ' . $req['equipment_name'] . ' for ' . $req['user_name'] . ($remarks !== '' ? ' (' . $remarks . ')' : ''));
        return ['Request rejected.', ''];
    }

    if ($action === 'release' && $req['status'] === 'Approved') {
        $condition = validateCustodianCondition($_POST['condition_before'] ?? 'Good', ['Good', 'Minor Damage', 'Major Damage']);
        if ($condition === null) {
            return ['', 'Invalid release condition selected.'];
        }
        $serial = trim($_POST['released_serial'] ?? '');
        $notes = trim($_POST['inspection_notes'] ?? '');

        $pdo->beginTransaction();
        try {
            $stockStmt = $pdo->prepare("UPDATE equipment SET available_quantity = available_quantity - ? WHERE id = ? AND available_quantity >= ?");
            $stockStmt->execute([$req['quantity'], $req['equipment_id'], $req['quantity']]);
            if ($stockStmt->rowCount() === 0) {
                throw new Exception('Unable to release: available quantity is insufficient or already checked out.');
            }

            $pdo->prepare("UPDATE borrowing_requests SET status = 'Borrowed', borrow_date = NOW(), condition_before = ?, released_serial = ?, custodian_remarks = ?, released_by = ?, released_at = NOW() WHERE id = ?")
                ->execute([$condition, $serial, $notes, $currentUser['id'], $reqId]);
            recordEquipmentInventoryLog(
                $pdo,
                (int)$req['equipment_id'],
                'Stock Out',
                (int)$req['quantity'],
                'Released (' . $req['request_code'] . ') to ' . $req['user_name'] . ($serial !== '' ? ' | SN: ' . $serial : ''),
                (int)($currentUser['id'] ?? 1)
            );
            $pdo->commit();

            $formattedDue = date('M j, Y g:i A', strtotime($req['expected_return_date']));
            $serialText = $serial !== '' ? $serial : $req['equipment_code'];
            createNotification(
                $pdo,
                (int)$req['user_id'],
                'Equipment Released: ' . $req['request_code'],
                'You have checked out ' . $req['quantity'] . 'x ' . $req['equipment_name'] . ' (Serial: ' . $serialText . '). Expected return: ' . $formattedDue . '.',
                'released',
                $reqId
            );
            notifyEquipmentReleased($pdo, $reqId);
            recordAuditLog($pdo, $currentUser, 'release', 'EQUIPMENT_RELEASE', 'borrowing_request', $reqId, $req['request_code'], 'Released ' . $req['quantity'] . 'x ' . $req['equipment_name'] . ' (SN: ' . $serialText . ') to ' . $req['user_name']);
            return ['Equipment successfully verified and released to borrower.', ''];
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['', formatSafeError($e, 'Failed to release equipment')];
        }
    }

    if ($action === 'return' && ($req['status'] === 'Borrowed' || $req['status'] === 'Overdue')) {
        ensurePenaltySchema($pdo);
        $condition = validateCustodianCondition($_POST['condition_after'] ?? 'Good', ['Good', 'Minor Damage', 'Major Damage', 'Lost']);
        if ($condition === null) {
            return ['', 'Invalid return condition selected.'];
        }
        $rawPenalty = $_POST['penalty_status'] ?? ($condition === 'Good' ? 'No Penalty' : 'Pending Assessment');
        $penaltyAction = resolveCustodianPenaltyAction($_POST['penalty_action'] ?? 'Warning / First Offense Notice', $_POST['penalty_action_other'] ?? '');
        $damageDescription = trim($_POST['damage_description'] ?? '');
        $damageRemarks = trim($_POST['damage_remarks'] ?? '');
        $penaltyEnum = normalizeCustodianPenaltyEnum($rawPenalty, 'No Penalty');

        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE borrowing_requests SET status = 'Returned', actual_return_date = NOW(), condition_after = ?, penalty_status = ?, damage_description = ?, damage_remarks = ?, received_by = ? WHERE id = ?")
                ->execute([
                    $condition,
                    $penaltyEnum,
                    $damageDescription !== '' ? $damageDescription : null,
                    $damageRemarks !== '' ? $damageRemarks : null,
                    $currentUser['id'],
                    $reqId
                ]);

            if ($condition === 'Good' || $condition === 'Minor Damage') {
                $pdo->prepare("UPDATE equipment SET available_quantity = available_quantity + ? WHERE id = ?")
                    ->execute([$req['quantity'], $req['equipment_id']]);
                recordEquipmentInventoryLog(
                    $pdo,
                    (int)$req['equipment_id'],
                    'Stock In',
                    (int)$req['quantity'],
                    'Returned (' . $req['request_code'] . ') by ' . $req['user_name'] . ' | Condition: ' . $condition,
                    (int)($currentUser['id'] ?? 1)
                );
            } else {
                recordEquipmentInventoryLog(
                    $pdo,
                    (int)$req['equipment_id'],
                    'Condition Update',
                    0,
                    'Returned (' . $req['request_code'] . ') by ' . $req['user_name'] . ' | Condition: ' . $condition . ' (stock held)',
                    (int)($currentUser['id'] ?? 1)
                );
            }

            if ($condition !== 'Good' || $penaltyEnum !== 'No Penalty') {
                $recordedBy = !empty($currentUser['full_name']) ? $currentUser['full_name'] : ('Custodian #' . $currentUser['id']);
                $violationType = ($condition !== 'Good')
                    ? ($condition === 'Lost' ? 'Lost Equipment / Missing Accessories' : $condition)
                    : 'Late Return / Overdue Violation';
                $damageDesc = $damageDescription !== '' ? $damageDescription : ('Returned in condition: ' . $condition);
                if ($damageRemarks !== '') {
                    $damageDesc .= ' | Remarks: ' . $damageRemarks;
                }
                recordCustodianDamageLossIncident($pdo, $reqId, $violationType, $damageDesc, $penaltyAction, $penaltyEnum, null, $recordedBy);
            }

            $pdo->commit();

            createNotification(
                $pdo,
                (int)$req['user_id'],
                'Equipment Returned: ' . $req['request_code'],
                'Return confirmed for ' . $req['equipment_name'] . '. Condition: ' . $condition . '. Penalty: ' . $penaltyEnum . '.',
                'returned',
                $reqId
            );
            notifyEquipmentReturned($pdo, $reqId);
            recordAuditLog($pdo, $currentUser, 'release', 'EQUIPMENT_RETURN', 'borrowing_request', $reqId, $req['request_code'], 'Returned ' . $req['equipment_name'] . ' by ' . $req['user_name'] . ' | Condition: ' . $condition . ' | Penalty: ' . $penaltyEnum);

            if ($condition !== 'Good' || $penaltyEnum !== 'No Penalty') {
                $dmgTitle = 'Damage/Loss Recorded: ' . $req['request_code'];
                $dmgMsg = $req['equipment_name'] . ' returned with condition ' . $condition . ' by ' . $req['user_name'] . '. Penalty: ' . $penaltyEnum . '.';
                notifyCustodians($pdo, $dmgTitle, $dmgMsg, 'damage_recorded', $reqId);
                notifyAdmins($pdo, $dmgTitle, $dmgMsg, 'damage_recorded', $reqId);
            }

            return ['Equipment successfully returned and recorded.', ''];
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['', formatSafeError($e, 'Failed to return equipment')];
        }
    }

    if ($action === 'quick_return' && ($req['status'] === 'Borrowed' || $req['status'] === 'Overdue')) {
        $pdo->beginTransaction();
        try {
            $pdo->prepare("
                UPDATE borrowing_requests
                SET status = 'Returned', actual_return_date = NOW(), condition_after = 'Good',
                    penalty_status = 'No Penalty', received_by = ?
                WHERE id = ?
            ")->execute([$currentUser['id'], $reqId]);

            $pdo->prepare("UPDATE equipment SET available_quantity = available_quantity + ? WHERE id = ?")
                ->execute([(int)$req['quantity'], $req['equipment_id']]);
            recordEquipmentInventoryLog(
                $pdo,
                (int)$req['equipment_id'],
                'Stock In',
                (int)$req['quantity'],
                'Quick return (' . $req['request_code'] . ') by ' . $req['user_name'] . ' | Condition: Good',
                (int)($currentUser['id'] ?? 1)
            );

            $pdo->commit();

            createNotification(
                $pdo,
                (int)$req['user_id'],
                'Equipment Returned: ' . $req['request_code'],
                'Your return of ' . $req['equipment_name'] . ' was received by the custodian in Good condition.',
                'returned',
                $reqId
            );
            notifyEquipmentReturned($pdo, $reqId);
            recordAuditLog($pdo, $currentUser, 'release', 'EQUIPMENT_RETURN', 'borrowing_request', $reqId, $req['request_code'], 'Quick return: ' . $req['equipment_name'] . ' by ' . $req['user_name'] . ' (Good)');
            return ['Quick return confirmed: ' . $req['equipment_name'] . ' (' . $req['request_code'] . ') returned in Good condition.', ''];
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['', formatSafeError($e, 'Failed to process quick return')];
        }
    }

    return ['', ''];
}

function getCustodianBorrowingData(?PDO $pdo): array {
    $requests = [];
    $activeBorrowers = [];
    $availableEquipment = [];
    $cntPending = 0;
    $cntApproved = 0;
    $cntBorrowed = 0;
    $cntOverdue = 0;

    if (!$pdo) {
        return compact('requests', 'activeBorrowers', 'availableEquipment', 'cntPending', 'cntApproved', 'cntBorrowed', 'cntOverdue');
    }

    syncOverdueStatuses($pdo);
    $stmt = $pdo->query("
        SELECT br.*,
               u.full_name as user_name, u.school_id, u.role as user_role, u.department as user_dept, u.year_level as user_year, u.section as user_section,
               u.phone as user_phone, u.email as user_email,
               e.name as equipment_name, e.code as equipment_code, e.category as equipment_category, e.image_path as equipment_image, e.restriction as equipment_restriction,
               u_fac.full_name as faculty_name, u_fac.school_id as faculty_code, u_fac.department as faculty_dept,
               u_rel.full_name as released_by_name,
               u_rec.full_name as received_by_name,
               u_cust.full_name as custodian_name
        FROM borrowing_requests br
        JOIN users u ON br.user_id = u.id
        JOIN equipment e ON br.equipment_id = e.id
        LEFT JOIN users u_fac ON br.faculty_id = u_fac.id
        LEFT JOIN users u_rel ON br.released_by = u_rel.id
        LEFT JOIN users u_rec ON br.received_by = u_rec.id
        LEFT JOIN users u_cust ON br.custodian_id = u_cust.id
        ORDER BY br.created_at DESC
    ");
    $requests = $stmt->fetchAll();

    foreach ($requests as &$rItem) {
        $relRaw = !empty($rItem['released_at'])
            ? $rItem['released_at']
            : (in_array($rItem['status'], ['Borrowed', 'Overdue', 'Returned'], true) && !empty($rItem['borrow_date']) ? $rItem['borrow_date'] : null);
        $rItem['fmt_created_at'] = !empty($rItem['created_at']) ? date('M d, Y • h:i A', strtotime($rItem['created_at'])) : '—';
        $rItem['fmt_released_at'] = !empty($relRaw) ? date('M d, Y • h:i A', strtotime($relRaw)) : null;
        $rItem['fmt_expected_return'] = !empty($rItem['expected_return_date']) ? date('M d, Y • h:i A', strtotime($rItem['expected_return_date'])) : '—';
        $rItem['fmt_actual_return'] = !empty($rItem['actual_return_date']) ? date('M d, Y • h:i A', strtotime($rItem['actual_return_date'])) : null;
        $rItem['status_badge_html'] = statusBadge($rItem['status']);

        if ($rItem['status'] === 'Pending') {
            $cntPending++;
        } elseif ($rItem['status'] === 'Approved') {
            $cntApproved++;
        } elseif ($rItem['status'] === 'Borrowed') {
            $cntBorrowed++;
        } elseif ($rItem['status'] === 'Overdue') {
            $cntOverdue++;
        }
    }
    unset($rItem);

    $activeBorrowers = $pdo->query("
        SELECT id, school_id, full_name, role, department, section, year_level, phone
        FROM users
        WHERE status = 'active'
        ORDER BY (role = 'student') DESC, role ASC, full_name ASC
    ")->fetchAll();

    $availableEquipment = $pdo->query("
        SELECT id, name, code, category, available_quantity, location, restriction
        FROM equipment
        WHERE available_quantity > 0 AND is_active = 1
        ORDER BY (category = 'Facility and Keys') DESC, category ASC, name ASC
    ")->fetchAll();

    return compact('requests', 'activeBorrowers', 'availableEquipment', 'cntPending', 'cntApproved', 'cntBorrowed', 'cntOverdue');
}

function handleOverduePenaltyPost(?PDO $pdo, array $currentUser, string &$activeView): array {
    if (!$pdo) {
        return ['', ''];
    }

    ensurePenaltySchema($pdo);
    syncOverdueStatuses($pdo);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return ['', ''];
    }
    requireCsrfToken();

    $action = $_POST['action'] ?? '';
    $validStatuses = ['No Penalty', 'Pending Assessment', 'Assessed', 'Settled'];

    if ($action === 'add_penalty') {
        $reqId = (int)($_POST['borrowing_request_id'] ?? 0);
        $violationType = trim($_POST['violation_type'] ?? 'Late Return / Overdue Violation');
        $penaltyAction = resolveCustodianPenaltyAction($_POST['penalty_action'] ?? 'Warning / First Offense Notice', $_POST['penalty_action_other'] ?? '');
        $penaltyStatus = trim($_POST['penalty_status'] ?? 'Pending Assessment');
        if (!in_array($penaltyStatus, $validStatuses, true)) {
            $penaltyStatus = 'Pending Assessment';
        }
        $description = trim($_POST['description'] ?? '');
        $resolutionNotes = trim($_POST['resolution_notes'] ?? '');

        if ($reqId <= 0 || $description === '') {
            $activeView = 'penalties';
            return ['', 'Please select a transaction and provide violation details.'];
        }

        try {
            $pdo->beginTransaction();
            $reqStmt = $pdo->prepare("
                SELECT br.*, e.name AS equipment_name, u.full_name AS user_name
                FROM borrowing_requests br
                JOIN equipment e ON br.equipment_id = e.id
                JOIN users u ON br.user_id = u.id
                WHERE br.id = ?
            ");
            $reqStmt->execute([$reqId]);
            $reqRow = $reqStmt->fetch();
            if (!$reqRow) {
                throw new Exception('Selected borrowing transaction was not found.');
            }

            $recordedBy = !empty($currentUser['full_name']) ? $currentUser['full_name'] : ($currentUser['name'] ?? ('Custodian #' . $currentUser['id']));
            $recordCode = recordCustodianDamageLossIncident($pdo, $reqId, $violationType, $description, $penaltyAction, $penaltyStatus, $resolutionNotes, $recordedBy);

            $pdo->prepare("
                UPDATE borrowing_requests
                SET penalty_status = ?,
                    damage_description = COALESCE(damage_description, ?)
                WHERE id = ?
            ")->execute([$penaltyStatus, $violationType . ': ' . $description, $reqId]);

            createNotification(
                $pdo,
                (int)$reqRow['user_id'],
                'Penalty / Violation Notice (' . $recordCode . ')',
                'A ' . $violationType . ' record was logged for ' . $reqRow['equipment_name'] . ' (' . $reqRow['request_code'] . '). Sanction: ' . $penaltyAction . ' | Status: ' . $penaltyStatus . '.',
                'damage_recorded',
                $reqId
            );

            if (($currentUser['role'] ?? '') !== 'admin') {
                notifyAdmins(
                    $pdo,
                    'Penalty Logged: ' . $recordCode,
                    $violationType . ' record logged for ' . $reqRow['equipment_name'] . ' (' . $reqRow['request_code'] . '). Sanction: ' . $penaltyAction . ' | Status: ' . $penaltyStatus . '.',
                    'damage_recorded',
                    $reqId
                );
            }

            $pdo->commit();
            recordAuditLog($pdo, $currentUser, 'penalty', 'PENALTY_ADD', 'damage_loss_record', $reqId, $recordCode . ' (' . $reqRow['request_code'] . ')', $violationType . ' | ' . $penaltyAction . ' | Status: ' . $penaltyStatus);
            header('Location: overdue.php?view=penalties&msg=' . urlencode("Penalty record $recordCode successfully added for " . $reqRow['user_name'] . '.'));
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $activeView = 'penalties';
            return ['', formatSafeError($e, 'Failed to add penalty record')];
        }
    }

    if ($action === 'update_penalty') {
        $recordId = (int)($_POST['record_id'] ?? 0);
        $violationType = trim($_POST['violation_type'] ?? 'Damage / Loss Incident');
        $penaltyAction = resolveCustodianPenaltyAction($_POST['penalty_action'] ?? 'Property Office Assessment', $_POST['penalty_action_other'] ?? '');
        $penaltyStatus = trim($_POST['penalty_status'] ?? 'Pending Assessment');
        if (!in_array($penaltyStatus, $validStatuses, true)) {
            $penaltyStatus = 'Pending Assessment';
        }
        $description = trim($_POST['description'] ?? '');
        $resolutionNotes = trim($_POST['resolution_notes'] ?? '');

        if ($recordId <= 0 || $description === '') {
            $activeView = 'penalties';
            return ['', 'Invalid penalty record or empty description.'];
        }

        try {
            $pdo->beginTransaction();
            $recStmt = $pdo->prepare("
                SELECT dlr.*, br.user_id, br.request_code, e.name AS equipment_name, u.full_name AS user_name
                FROM damage_loss_records dlr
                JOIN borrowing_requests br ON dlr.borrowing_request_id = br.id
                JOIN equipment e ON br.equipment_id = e.id
                JOIN users u ON br.user_id = u.id
                WHERE dlr.id = ?
            ");
            $recStmt->execute([$recordId]);
            $recRow = $recStmt->fetch();
            if (!$recRow) {
                throw new Exception('Penalty record not found.');
            }

            $resolvedAt = ($penaltyStatus === 'Settled' || $penaltyStatus === 'No Penalty') ? date('Y-m-d H:i:s') : null;
            $pdo->prepare("
                UPDATE damage_loss_records
                SET violation_type = ?,
                    description = ?,
                    penalty_action = ?,
                    penalty_status = ?,
                    resolution_notes = ?,
                    resolved_at = ?
                WHERE id = ?
            ")->execute([
                $violationType,
                $description,
                $penaltyAction,
                $penaltyStatus,
                $resolutionNotes !== '' ? $resolutionNotes : null,
                $resolvedAt,
                $recordId
            ]);

            $pdo->prepare('UPDATE borrowing_requests SET penalty_status = ? WHERE id = ?')
                ->execute([$penaltyStatus, (int)$recRow['borrowing_request_id']]);

            $notifMsg = 'Your penalty record (' . $recRow['record_code'] . ') for ' . $recRow['equipment_name'] . ' has been updated to: ' . $penaltyStatus . ' (' . $penaltyAction . ').';
            if ($resolutionNotes !== '') {
                $notifMsg .= ' Resolution Notes: ' . $resolutionNotes;
            }
            createNotification(
                $pdo,
                (int)$recRow['user_id'],
                'Penalty Status Updated: ' . $recRow['record_code'],
                $notifMsg,
                'info',
                (int)$recRow['borrowing_request_id']
            );

            $pdo->commit();
            recordAuditLog($pdo, $currentUser, 'penalty', 'PENALTY_UPDATE', 'damage_loss_record', $recordId, $recRow['record_code'] . ' (' . $recRow['request_code'] . ')', 'Updated to ' . $penaltyStatus . ' (' . $penaltyAction . ')');
            header('Location: overdue.php?view=penalties&msg=' . urlencode('Penalty record ' . $recRow['record_code'] . " updated to '$penaltyStatus'."));
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $activeView = 'penalties';
            return ['', formatSafeError($e, 'Failed to update penalty record')];
        }
    }

    if ($action === 'send_reminder') {
        $reqId = (int)($_POST['request_id'] ?? 0);
        $isAjaxReq = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (($_POST['ajax'] ?? '') === '1');
        $remOk = false;
        $remMsg = 'Unable to locate borrowing record.';

        if ($reqId > 0) {
            try {
                $stmtR = $pdo->prepare("
                    SELECT br.*, e.name AS equipment_name, u.full_name AS user_name, u.email AS user_email
                    FROM borrowing_requests br
                    JOIN equipment e ON br.equipment_id = e.id
                    JOIN users u ON br.user_id = u.id
                    WHERE br.id = ?
                ");
                $stmtR->execute([$reqId]);
                $rRow = $stmtR->fetch();
                if ($rRow) {
                    createNotification(
                        $pdo,
                        (int)$rRow['user_id'],
                        'URGENT OVERDUE REMINDER (' . $rRow['request_code'] . ')',
                        'Custodian Reminder: Please return ' . $rRow['equipment_name'] . ' immediately to the Property Office to avoid further sanctions.',
                        'overdue',
                        $reqId
                    );
                    $emailSent = notifyOverdueAlarmEmail($pdo, $reqId, 'overdue');
                    $remOk = true;
                    if ($emailSent) {
                        $emailNote = !empty($rRow['user_email']) ? (' (' . $rRow['user_email'] . ')') : '';
                        $remMsg = 'Overdue reminder and email notification sent to ' . $rRow['user_name'] . $emailNote . '.';
                    } else {
                        $remMsg = 'In-app overdue reminder sent to ' . $rRow['user_name'] . ' (' . $rRow['request_code'] . '), but email delivery could not be completed.';
                    }
                }
            } catch (Exception $e) {
                $remOk = false;
                $remMsg = formatSafeError($e, 'Failed to send reminder');
            }
        }

        if ($isAjaxReq) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => $remOk, 'message' => $remMsg]);
            exit;
        }
        if ($remOk) {
            header('Location: overdue.php?view=overdue&msg=' . urlencode($remMsg));
            exit;
        }
        return ['', $remMsg];
    }

    if ($action === 'process_return') {
        $reqId = (int)($_POST['request_id'] ?? 0);
        $isAjaxReq = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (($_POST['ajax'] ?? '') === '1');
        $retOk = false;
        $retMsg = 'Unable to process overdue return.';
        $retType = 'standard';

        $condition = validateCustodianCondition($_POST['condition_after'] ?? 'Good', ['Good', 'Minor Damage', 'Major Damage', 'Lost']);
        if ($condition === null) {
            $retMsg = 'Invalid return condition selected.';
        }
        $penaltyStatus = trim($_POST['penalty_status'] ?? ($condition === 'Good' ? 'No Penalty' : 'Pending Assessment'));
        if (!in_array($penaltyStatus, $validStatuses, true)) {
            $penaltyStatus = ($condition === 'Good') ? 'No Penalty' : 'Pending Assessment';
        }
        $penaltyAction = resolveCustodianPenaltyAction($_POST['penalty_action'] ?? 'Warning / First Offense Notice', '');
        $damageRemarks = trim($_POST['damage_remarks'] ?? '');

        if ($reqId > 0 && $condition !== null) {
            try {
                $stmtR = $pdo->prepare("
                    SELECT br.*, e.name AS equipment_name, u.full_name AS user_name
                    FROM borrowing_requests br
                    JOIN equipment e ON br.equipment_id = e.id
                    JOIN users u ON br.user_id = u.id
                    WHERE br.id = ?
                ");
                $stmtR->execute([$reqId]);
                $reqRow = $stmtR->fetch();
                if (!$reqRow) {
                    throw new Exception('Borrowing transaction not found.');
                }
                if (!in_array($reqRow['status'], ['Borrowed', 'Overdue'], true)) {
                    throw new Exception('Transaction is already marked as ' . $reqRow['status'] . '.');
                }

                $retType = $reqRow['borrow_type'] ?? 'standard';
                $pdo->beginTransaction();

                $pdo->prepare("
                    UPDATE borrowing_requests
                    SET status = 'Returned',
                        actual_return_date = NOW(),
                        condition_after = ?,
                        penalty_status = ?,
                        damage_remarks = ?,
                        received_by = ?
                    WHERE id = ?
                ")->execute([
                    $condition,
                    $penaltyStatus,
                    $damageRemarks !== '' ? $damageRemarks : null,
                    (int)($currentUser['id'] ?? 0),
                    $reqId
                ]);

                if ($condition === 'Good' || $condition === 'Minor Damage') {
                    $pdo->prepare('UPDATE equipment SET available_quantity = available_quantity + ? WHERE id = ?')
                        ->execute([(int)$reqRow['quantity'], (int)$reqRow['equipment_id']]);
                    recordEquipmentInventoryLog(
                        $pdo,
                        (int)$reqRow['equipment_id'],
                        'Stock In',
                        (int)$reqRow['quantity'],
                        'Overdue return (' . $reqRow['request_code'] . ') by ' . $reqRow['user_name'] . ' | Condition: ' . $condition,
                        (int)($currentUser['id'] ?? 1)
                    );
                } else {
                    recordEquipmentInventoryLog(
                        $pdo,
                        (int)$reqRow['equipment_id'],
                        'Condition Update',
                        0,
                        'Overdue return (' . $reqRow['request_code'] . ') by ' . $reqRow['user_name'] . ' | Condition: ' . $condition . ' (stock held)',
                        (int)($currentUser['id'] ?? 1)
                    );
                }

                if ($condition !== 'Good' || $penaltyStatus !== 'No Penalty') {
                    $recordedBy = !empty($currentUser['full_name']) ? $currentUser['full_name'] : (!empty($currentUser['name']) ? $currentUser['name'] : ('Staff #' . (int)($currentUser['id'] ?? 0)));
                    $violationType = ($condition !== 'Good')
                        ? ($condition === 'Lost' ? 'Lost Equipment / Missing Accessories' : $condition)
                        : 'Late Return / Overdue Violation';
                    $desc = $damageRemarks !== '' ? $damageRemarks : ('Returned from Overdue in condition: ' . $condition);
                    recordCustodianDamageLossIncident($pdo, $reqId, $violationType, $desc, $penaltyAction, $penaltyStatus, null, $recordedBy);
                }

                $pdo->commit();

                createNotification(
                    $pdo,
                    (int)$reqRow['user_id'],
                    'Equipment Returned: ' . $reqRow['request_code'],
                    'Return confirmed for ' . $reqRow['equipment_name'] . '. Condition: ' . $condition . '. Penalty: ' . $penaltyStatus . '.',
                    'returned',
                    $reqId
                );
                notifyEquipmentReturned($pdo, $reqId);

                if ($condition !== 'Good' || $penaltyStatus !== 'No Penalty') {
                    $dmgTitle = 'Damage/Loss Recorded: ' . $reqRow['request_code'];
                    $dmgMsg = $reqRow['equipment_name'] . ' returned with condition ' . $condition . ' by ' . $reqRow['user_name'] . '. Penalty: ' . $penaltyStatus . '.';
                    notifyCustodians($pdo, $dmgTitle, $dmgMsg, 'damage_recorded', $reqId);
                    if (($currentUser['role'] ?? '') !== 'admin') {
                        notifyAdmins($pdo, $dmgTitle, $dmgMsg, 'damage_recorded', $reqId);
                    }
                }

                $retOk = true;
                $retMsg = 'Return confirmed for ' . $reqRow['equipment_name'] . ' (' . $reqRow['request_code'] . ').';
                recordAuditLog($pdo, $currentUser, 'release', 'EQUIPMENT_RETURN', 'borrowing_request', $reqId, $reqRow['request_code'], 'Overdue return: ' . $reqRow['equipment_name'] . ' by ' . $reqRow['user_name'] . ' | Condition: ' . $condition . ' | Penalty: ' . $penaltyStatus);
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $retOk = false;
                $retMsg = formatSafeError($e, 'Failed to process return');
            }
        }

        if ($isAjaxReq) {
            header('Content-Type: application/json');
            echo json_encode([
                'ok' => $retOk,
                'message' => $retMsg,
                'req_id' => $reqId,
                'borrow_type' => $retType,
            ]);
            exit;
        }
        if ($retOk) {
            header('Location: overdue.php?view=overdue&msg=' . urlencode($retMsg));
            exit;
        }
        return ['', $retMsg];
    }

    return ['', ''];
}

function getOverduePenaltyData(?PDO $pdo): array {
    $overdue = [];
    $penalties = [];
    $eligibleRequests = [];
    $cntOverdue = 0;
    $cntPendingAssessment = 0;
    $cntAssessed = 0;
    $cntSettled = 0;

    if (!$pdo) {
        return compact('overdue', 'penalties', 'eligibleRequests', 'cntOverdue', 'cntPendingAssessment', 'cntAssessed', 'cntSettled');
    }

    $overdue = $pdo->query("
        SELECT br.*,
               u.full_name AS user_name, u.school_id, u.role AS user_role, u.phone AS user_phone, u.email AS user_email, u.department,
               e.name AS equipment_name, e.code AS eq_code, e.category AS eq_category, e.restriction AS eq_restriction
        FROM borrowing_requests br
        JOIN users u ON br.user_id = u.id
        JOIN equipment e ON br.equipment_id = e.id
        WHERE br.status = 'Overdue'
        ORDER BY br.expected_return_date ASC
    ")->fetchAll();
    $cntOverdue = count($overdue);

    $penalties = $pdo->query("
        SELECT dlr.*,
               br.request_code, br.borrow_type, br.room_destination, br.purpose, br.condition_after,
               br.borrow_date, br.expected_return_date, br.actual_return_date, br.released_serial,
               u.full_name AS user_name, u.school_id, u.role AS user_role, u.phone AS user_phone, u.email AS user_email, u.department,
               e.name AS equipment_name, e.code AS eq_code, e.category AS eq_category
        FROM damage_loss_records dlr
        JOIN borrowing_requests br ON dlr.borrowing_request_id = br.id
        JOIN users u ON br.user_id = u.id
        JOIN equipment e ON br.equipment_id = e.id
        ORDER BY
            CASE dlr.penalty_status
                WHEN 'Pending Assessment' THEN 1
                WHEN 'Assessed' THEN 2
                WHEN 'Settled' THEN 3
                ELSE 4
            END ASC,
            dlr.created_at DESC
    ")->fetchAll();

    foreach ($penalties as $p) {
        if ($p['penalty_status'] === 'Pending Assessment') {
            $cntPendingAssessment++;
        } elseif ($p['penalty_status'] === 'Assessed') {
            $cntAssessed++;
        } elseif ($p['penalty_status'] === 'Settled') {
            $cntSettled++;
        }
    }

    $eligibleRequests = $pdo->query("
        SELECT br.id, br.request_code, br.status, br.borrow_type, br.room_destination, br.expected_return_date,
               u.full_name AS user_name, u.school_id, u.phone AS user_phone,
               e.name AS equipment_name, e.code AS eq_code
        FROM borrowing_requests br
        JOIN users u ON br.user_id = u.id
        JOIN equipment e ON br.equipment_id = e.id
        WHERE br.status IN ('Overdue', 'Borrowed', 'Returned')
        ORDER BY
            CASE br.status WHEN 'Overdue' THEN 1 WHEN 'Borrowed' THEN 2 ELSE 3 END ASC,
            br.created_at DESC
        LIMIT 100
    ")->fetchAll();

    return compact('overdue', 'penalties', 'eligibleRequests', 'cntOverdue', 'cntPendingAssessment', 'cntAssessed', 'cntSettled');
}
