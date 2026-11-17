<?php
/**
 * Reports Service Layer
 * Handles filter parsing, report queries, CSV export, KPI calculation, and pagination links.
 */

if (!function_exists('buildReportUrl')) {
    function buildReportUrl($targetPage, $customPerPage = null): string {
        $params = $_GET;
        unset($params['export']);
        $params['page'] = $targetPage;
        if ($customPerPage !== null) {
            $params['per_page'] = $customPerPage;
        }
        return 'reports.php?' . http_build_query($params);
    }
}

/**
 * Neutralizes spreadsheet formula injection triggers (=, +, -, @, tab, CR) on CSV cells.
 */
function sanitizeCsvCell($value): string {
    $str = (string)($value ?? '');
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
}

/**
 * Writes a CSV row with all cells sanitized against spreadsheet formula injection.
 */
function writeSafeCsvRow($out, array $row): void {
    fputcsv($out, array_map('sanitizeCsvCell', $row));
}

function outputReportsCsv(string $type, array $results, array $consolidated): void {
    $allBorrowing = $consolidated['allBorrowing'] ?? [];
    $allOverdue   = $consolidated['allOverdue'] ?? [];
    $allDamage    = $consolidated['allDamage'] ?? [];
    $allInventory = $consolidated['allInventory'] ?? [];
    $allUsage     = $consolidated['allUsage'] ?? [];

    $filename = 'logeq_report_' . $type . '_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    if ($type === 'all') {
        writeSafeCsvRow($out, ['Section', 'Code', 'Borrower / Equipment', 'School ID / Category', 'Details', 'Timestamp', 'Status / Qty']);
        foreach ($allBorrowing as $r) {
            writeSafeCsvRow($out, ['Borrowing', $r['request_code'], $r['user_name'], $r['school_id'], $r['equipment_name'] . ' x' . (int)$r['quantity'], $r['created_at'], $r['status']]);
        }
        foreach ($allOverdue as $r) {
            writeSafeCsvRow($out, ['Overdue', $r['request_code'], $r['user_name'], $r['school_id'], $r['equipment_name'], $r['expected_return_date'], $r['status']]);
        }
        foreach ($allDamage as $r) {
            writeSafeCsvRow($out, ['Damage/Loss', $r['request_code'], $r['user_name'], $r['school_id'], $r['equipment_name'] . ' - ' . ($r['damage_description'] ?? ''), $r['actual_return_date'] ?: $r['created_at'], $r['condition_after']]);
        }
        foreach ($allInventory as $r) {
            writeSafeCsvRow($out, ['Inventory', $r['code'], $r['name'], $r['category'], $r['condition_status'], '', (int)$r['available_quantity'] . '/' . (int)$r['total_quantity']]);
        }
        foreach ($allUsage as $r) {
            writeSafeCsvRow($out, ['Utilization', $r['code'], $r['name'], $r['category'], '', '', (int)$r['total_borrows'] . ' borrows']);
        }
    } elseif ($type === 'inventory') {
        writeSafeCsvRow($out, ['Code', 'Equipment', 'Category', 'Condition', 'Total Quantity', 'Available Quantity']);
        foreach ($results as $r) {
            writeSafeCsvRow($out, [$r['code'], $r['name'], $r['category'], $r['condition_status'], (int)$r['total_quantity'], (int)$r['available_quantity']]);
        }
    } elseif ($type === 'borrowing') {
        writeSafeCsvRow($out, ['Tx Code', 'Borrow Type', 'Borrower', 'School ID', 'Role', 'Phone', 'Equipment', 'Code', 'Qty', 'Room', 'Faculty Endorser', 'Released By', 'Received By', 'Requested At', 'Expected Return', 'Status']);
        foreach ($results as $r) {
            writeSafeCsvRow($out, [
                $r['request_code'],
                $r['borrow_type'] ?? 'standard',
                $r['user_name'],
                $r['school_id'],
                $r['user_role'] ?? '',
                $r['user_phone'] ?? '',
                $r['equipment_name'],
                $r['eq_code'],
                (int)$r['quantity'],
                $r['room_destination'] ?? '',
                $r['faculty_name'] ?? 'N/A',
                $r['released_by_name'] ?? '',
                $r['received_by_name'] ?? '',
                $r['created_at'],
                $r['expected_return_date'] ?? '',
                $r['status']
            ]);
        }
    } elseif ($type === 'overdue') {
        writeSafeCsvRow($out, ['Tx Code', 'Borrower', 'School ID', 'Phone', 'Equipment', 'Code', 'Requested At', 'Due Date', 'Status']);
        foreach ($results as $r) {
            writeSafeCsvRow($out, [$r['request_code'], $r['user_name'], $r['school_id'], $r['user_phone'] ?? '', $r['equipment_name'], $r['eq_code'], $r['created_at'], $r['expected_return_date'] ?? '', $r['status']]);
        }
    } elseif ($type === 'usage') {
        writeSafeCsvRow($out, ['Code', 'Equipment', 'Category', 'Total Borrows']);
        foreach ($results as $r) {
            writeSafeCsvRow($out, [$r['code'], $r['name'], $r['category'], (int)$r['total_borrows']]);
        }
    } elseif ($type === 'damage') {
        writeSafeCsvRow($out, ['Tx Code', 'Equipment', 'Code', 'Borrower', 'School ID', 'Condition Logged', 'Return Date', 'Incident Remarks']);
        foreach ($results as $r) {
            writeSafeCsvRow($out, [$r['request_code'], $r['equipment_name'], $r['eq_code'], $r['user_name'], $r['school_id'], $r['condition_after'], $r['actual_return_date'] ?: $r['created_at'], $r['damage_description'] ?? '']);
        }
    } elseif ($type === 'user_history') {
        writeSafeCsvRow($out, ['School ID', 'Borrower Name', 'Role', 'Phone', 'Total Borrows', 'Overdue Offenses']);
        foreach ($results as $r) {
            writeSafeCsvRow($out, [$r['school_id'], $r['full_name'], $r['role'], $r['user_phone'] ?? '', (int)$r['total_borrows'], (int)$r['overdue_count']]);
        }
    }

    fclose($out);
    exit;
}

function buildReportsContext(?PDO $pdo, array $currentUser, bool $isAdminEditorial): array {
    $type = $_GET['type'] ?? 'borrowing';
    $validTypes = ['all', 'borrowing', 'inventory', 'overdue', 'usage', 'damage', 'user_history'];
    if (!in_array($type, $validTypes, true)) {
        $type = 'borrowing';
    }

    $startDate  = $_GET['start_date'] ?? '';
    $endDate    = $_GET['end_date'] ?? '';
    $category   = $_GET['category'] ?? '';
    $status     = $_GET['status'] ?? '';
    $borrowType = $_GET['borrow_type'] ?? '';
    $condition  = $_GET['condition'] ?? '';
    $roleFilter = $_GET['role'] ?? '';
    if (!in_array($roleFilter, ['student', 'faculty', 'custodian', 'admin'], true)) {
        $roleFilter = '';
    }

    $whereDate = '';
    $params = [];
    if ($startDate) {
        $whereDate .= ' AND DATE(br.created_at) >= ?';
        $params[] = $startDate;
    }
    if ($endDate) {
        $whereDate .= ' AND DATE(br.created_at) <= ?';
        $params[] = $endDate;
    }

    $allCategories = [];
    $custodianName = 'Roberto Tan';
    $adminName = 'Engr. Mark Valderrama';
    $allInventory = [];
    $allBorrowing = [];
    $allOverdue = [];
    $allDamage = [];
    $allUsage = [];
    $results = [];

    if ($pdo) {
        try {
            $allCategories = $pdo->query("SELECT DISTINCT category FROM equipment WHERE category IS NOT NULL AND category != '' ORDER BY category ASC")
                ->fetchAll(PDO::FETCH_COLUMN);
        } catch (Exception $e) {
            $allCategories = [];
        }

        $stmtC = $pdo->query("SELECT full_name FROM users WHERE role='custodian' AND status='active' LIMIT 1");
        if ($n = $stmtC->fetchColumn()) {
            $custodianName = $n;
        }
        $stmtA = $pdo->query("SELECT full_name FROM users WHERE role='admin' AND status='active' LIMIT 1");
        if ($n = $stmtA->fetchColumn()) {
            $adminName = $n;
        }

        if ($type === 'all' || $type === 'borrowing') {
            $q = "SELECT br.*,
                         u.full_name as user_name, u.school_id, u.role as user_role, u.phone as user_phone, u.email as user_email,
                         e.name as equipment_name, e.code as eq_code, e.category as eq_category,
                         u_fac.full_name as faculty_name,
                         u_rel.full_name as released_by_name,
                         u_rec.full_name as received_by_name
                  FROM borrowing_requests br
                  JOIN users u ON br.user_id = u.id
                  JOIN equipment e ON br.equipment_id = e.id
                  LEFT JOIN users u_fac ON br.faculty_id = u_fac.id
                  LEFT JOIN users u_rel ON br.released_by = u_rel.id
                  LEFT JOIN users u_rec ON br.received_by = u_rec.id
                  WHERE 1=1 $whereDate";
            $p = $params;
            if ($status !== '') { $q .= ' AND br.status = ?'; $p[] = $status; }
            if ($borrowType !== '') { $q .= ' AND br.borrow_type = ?'; $p[] = $borrowType; }
            if ($category !== '') { $q .= ' AND e.category = ?'; $p[] = $category; }
            $q .= ' ORDER BY br.created_at DESC';
            $stmt = $pdo->prepare($q);
            $stmt->execute($p);
            $borrowingRows = $stmt->fetchAll();

            if ($type === 'all') {
                $allBorrowing = $borrowingRows;
            }
            $results = $borrowingRows;
        }

        if ($type === 'all') {
            $stmtOv = $pdo->prepare("SELECT br.*,
                                            u.full_name as user_name, u.school_id, u.role as user_role, u.phone as user_phone, u.email as user_email,
                                            e.name as equipment_name, e.code as eq_code
                                     FROM borrowing_requests br
                                     JOIN users u ON br.user_id = u.id
                                     JOIN equipment e ON br.equipment_id = e.id
                                     WHERE (br.status = 'Overdue' OR (br.status = 'Borrowed' AND br.expected_return_date < NOW())) $whereDate
                                     ORDER BY br.expected_return_date ASC");
            $stmtOv->execute($params);
            $allOverdue = $stmtOv->fetchAll();

            $stmtDm = $pdo->prepare("SELECT br.*,
                                            u.full_name as user_name, u.school_id, u.role as user_role, u.phone as user_phone, u.email as user_email,
                                            e.name as equipment_name, e.code as eq_code
                                     FROM borrowing_requests br
                                     JOIN users u ON br.user_id = u.id
                                     JOIN equipment e ON br.equipment_id = e.id
                                     WHERE br.condition_after NOT IN ('Good', '') AND br.condition_after IS NOT NULL $whereDate
                                     ORDER BY br.created_at DESC");
            $stmtDm->execute($params);
            $allDamage = $stmtDm->fetchAll();

            $qInv = 'SELECT * FROM equipment WHERE 1=1';
            $pInv = [];
            if ($category) { $qInv .= ' AND category = ?'; $pInv[] = $category; }
            if ($condition) { $qInv .= ' AND condition_status = ?'; $pInv[] = $condition; }
            $qInv .= ' ORDER BY name ASC';
            $stmtInv = $pdo->prepare($qInv);
            $stmtInv->execute($pInv);
            $allInventory = $stmtInv->fetchAll();

            $stmtUs = $pdo->prepare("SELECT e.name, e.code, e.category, COUNT(br.id) as total_borrows
                                     FROM equipment e
                                     LEFT JOIN borrowing_requests br ON e.id = br.equipment_id
                                     WHERE 1=1 $whereDate
                                     GROUP BY e.id, e.name, e.code, e.category
                                     ORDER BY total_borrows DESC");
            $stmtUs->execute($params);
            $allUsage = $stmtUs->fetchAll();
        } elseif ($type === 'inventory') {
            $q = 'SELECT * FROM equipment WHERE 1=1';
            $p = [];
            if ($category) { $q .= ' AND category = ?'; $p[] = $category; }
            if ($condition) { $q .= ' AND condition_status = ?'; $p[] = $condition; }
            $q .= ' ORDER BY name ASC';
            $stmt = $pdo->prepare($q);
            $stmt->execute($p);
            $results = $stmt->fetchAll();
        } elseif ($type === 'overdue') {
            $q = "SELECT br.*,
                         u.full_name as user_name, u.school_id, u.role as user_role, u.phone as user_phone, u.email as user_email,
                         e.name as equipment_name, e.code as eq_code
                  FROM borrowing_requests br
                  JOIN users u ON br.user_id = u.id
                  JOIN equipment e ON br.equipment_id = e.id
                  WHERE (br.status = 'Overdue' OR (br.status = 'Borrowed' AND br.expected_return_date < NOW())) $whereDate";
            $p = $params;
            if ($roleFilter !== '') { $q .= ' AND u.role = ?'; $p[] = $roleFilter; }
            $q .= ' ORDER BY br.expected_return_date ASC';
            $stmt = $pdo->prepare($q);
            $stmt->execute($p);
            $results = $stmt->fetchAll();
        } elseif ($type === 'usage') {
            $stmt = $pdo->prepare("SELECT e.name, e.code, e.category, COUNT(br.id) as total_borrows FROM equipment e LEFT JOIN borrowing_requests br ON e.id = br.equipment_id WHERE 1=1 $whereDate GROUP BY e.id, e.name, e.code, e.category ORDER BY total_borrows DESC");
            $stmt->execute($params);
            $results = $stmt->fetchAll();
        } elseif ($type === 'damage') {
            $q = "SELECT br.*,
                         u.full_name as user_name, u.school_id, u.role as user_role, u.phone as user_phone, u.email as user_email,
                         e.name as equipment_name, e.code as eq_code
                  FROM borrowing_requests br
                  JOIN users u ON br.user_id = u.id
                  JOIN equipment e ON br.equipment_id = e.id
                  WHERE br.condition_after NOT IN ('Good', '') AND br.condition_after IS NOT NULL $whereDate";
            $p = $params;
            if ($roleFilter !== '') { $q .= ' AND u.role = ?'; $p[] = $roleFilter; }
            $q .= ' ORDER BY br.created_at DESC';
            $stmt = $pdo->prepare($q);
            $stmt->execute($p);
            $results = $stmt->fetchAll();
        } elseif ($type === 'user_history') {
            $q = "SELECT u.full_name, u.school_id, u.role, u.phone as user_phone, u.email as user_email,
                         COUNT(br.id) as total_borrows,
                         SUM(CASE WHEN br.status = 'Overdue' THEN 1 ELSE 0 END) as overdue_count
                  FROM users u
                  LEFT JOIN borrowing_requests br ON u.id = br.user_id
                  WHERE 1=1 $whereDate";
            $p = $params;
            if ($roleFilter !== '') { $q .= ' AND u.role = ?'; $p[] = $roleFilter; }
            $q .= ' GROUP BY u.id ORDER BY total_borrows DESC';
            $stmt = $pdo->prepare($q);
            $stmt->execute($p);
            $results = $stmt->fetchAll();
        }
    }

    if (isset($_GET['export']) && $_GET['export'] === 'csv') {
        outputReportsCsv($type, $results, compact('allBorrowing', 'allOverdue', 'allDamage', 'allInventory', 'allUsage'));
    }

    $perPage = isset($_GET['per_page']) ? max(5, min(100, (int)$_GET['per_page'])) : 8;
    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;

    if ($type === 'all') {
        $maxSectionCount = max(count($allBorrowing), count($allOverdue), count($allDamage), count($allInventory), count($allUsage), 1);
        $totalRecords = count($allBorrowing) + count($allOverdue) + count($allDamage) + count($allInventory);
        $totalPages = max(1, (int)ceil($maxSectionCount / $perPage));
    } else {
        $totalRecords = count($results);
        $totalPages = max(1, (int)ceil($totalRecords / $perPage));
    }
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $csvParams = $_GET;
    $csvParams['export'] = 'csv';
    $csvExportUrl = 'reports.php?' . http_build_query($csvParams);
    $hasActiveFilters = ($status !== '' || $borrowType !== '' || $condition !== '' || $category !== '' || $startDate !== '' || $endDate !== '');

    $edKpis = buildReportEditorialKpis($type, $results, $allBorrowing, $allOverdue, $allDamage, $allInventory);

    return compact(
        'type', 'startDate', 'endDate', 'category', 'status', 'borrowType', 'condition', 'roleFilter',
        'allCategories', 'custodianName', 'adminName',
        'allInventory', 'allBorrowing', 'allOverdue', 'allDamage', 'allUsage', 'results',
        'perPage', 'page', 'totalRecords', 'totalPages', 'offset',
        'csvExportUrl', 'hasActiveFilters', 'edKpis'
    );
}

function buildReportEditorialKpis(
    string $type,
    array $results,
    array $allBorrowing,
    array $allOverdue,
    array $allDamage,
    array $allInventory
): array {
    if ($type === 'all') {
        return [
            ['label' => 'Borrowing Logs', 'value' => number_format(count($allBorrowing)), 'color' => '#080C16'],
            ['label' => 'Active Overdue', 'value' => number_format(count($allOverdue)), 'color' => '#DC2626'],
            ['label' => 'Damage / Incidents', 'value' => number_format(count($allDamage)), 'color' => '#D97706'],
            ['label' => 'Inventory Models', 'value' => number_format(count($allInventory)), 'color' => '#152B52'],
        ];
    }
    if ($type === 'borrowing') {
        $cntActive = 0; $cntReturned = 0; $cntWalkin = 0;
        foreach ($results as $row) {
            if (in_array($row['status'] ?? '', ['Borrowed', 'Overdue'], true)) $cntActive++;
            if (($row['status'] ?? '') === 'Returned') $cntReturned++;
            if (($row['borrow_type'] ?? '') === 'temporary') $cntWalkin++;
        }
        return [
            ['label' => 'Total Records', 'value' => number_format(count($results)), 'color' => '#080C16'],
            ['label' => 'Active / Overdue', 'value' => number_format($cntActive), 'color' => '#D97706'],
            ['label' => 'Returned', 'value' => number_format($cntReturned), 'color' => '#059669'],
            ['label' => 'Walk-in Checkouts', 'value' => number_format($cntWalkin), 'color' => '#152B52'],
        ];
    }
    if ($type === 'inventory') {
        $sumTotal = 0; $sumAvail = 0; $cntIssues = 0;
        foreach ($results as $row) {
            $sumTotal += (int)($row['total_quantity'] ?? 0);
            $sumAvail += (int)($row['available_quantity'] ?? 0);
            if (in_array($row['condition_status'] ?? '', ['Needs Repair', 'Damaged', 'Lost'], true)) $cntIssues++;
        }
        return [
            ['label' => 'Equipment Models', 'value' => number_format(count($results)), 'color' => '#080C16'],
            ['label' => 'Total Units', 'value' => number_format($sumTotal), 'color' => '#152B52'],
            ['label' => 'Available Units', 'value' => number_format($sumAvail), 'color' => '#059669'],
            ['label' => 'Needs Attention', 'value' => number_format($cntIssues), 'color' => '#DC2626'],
        ];
    }
    if ($type === 'overdue') {
        $ovWalkin = 0; $ovUsers = [];
        foreach ($results as $row) {
            if (($row['borrow_type'] ?? '') === 'temporary') $ovWalkin++;
            $ovUsers[$row['school_id'] ?? $row['user_name']] = true;
        }
        return [
            ['label' => 'Overdue Items', 'value' => number_format(count($results)), 'color' => '#DC2626'],
            ['label' => 'Walk-in Overdue', 'value' => number_format($ovWalkin), 'color' => '#D97706'],
            ['label' => 'Unique Borrowers', 'value' => number_format(count($ovUsers)), 'color' => '#080C16'],
        ];
    }
    if ($type === 'usage') {
        $sumBorrows = 0; $activeModels = 0;
        foreach ($results as $row) {
            $b = (int)($row['total_borrows'] ?? 0);
            $sumBorrows += $b;
            if ($b > 0) $activeModels++;
        }
        return [
            ['label' => 'Equipment Models', 'value' => number_format(count($results)), 'color' => '#080C16'],
            ['label' => 'Total Borrows', 'value' => number_format($sumBorrows), 'color' => '#152B52'],
            ['label' => 'Utilized Models', 'value' => number_format($activeModels), 'color' => '#059669'],
        ];
    }
    if ($type === 'damage') {
        $cntMajorLost = 0; $cntMinor = 0;
        foreach ($results as $row) {
            $c = $row['condition_after'] ?? '';
            if (in_array($c, ['Major Damage', 'Lost'], true)) $cntMajorLost++;
            else $cntMinor++;
        }
        return [
            ['label' => 'Incident Records', 'value' => number_format(count($results)), 'color' => '#080C16'],
            ['label' => 'Major / Lost', 'value' => number_format($cntMajorLost), 'color' => '#DC2626'],
            ['label' => 'Minor / Other', 'value' => number_format($cntMinor), 'color' => '#D97706'],
        ];
    }
    if ($type === 'user_history') {
        $sumBorrows = 0; $sumOffenses = 0;
        foreach ($results as $row) {
            $sumBorrows += (int)($row['total_borrows'] ?? 0);
            $sumOffenses += (int)($row['overdue_count'] ?? 0);
        }
        return [
            ['label' => 'Accounts Audited', 'value' => number_format(count($results)), 'color' => '#080C16'],
            ['label' => 'Total Borrows', 'value' => number_format($sumBorrows), 'color' => '#152B52'],
            ['label' => 'Overdue Offenses', 'value' => number_format($sumOffenses), 'color' => '#DC2626'],
        ];
    }
    return [];
}
