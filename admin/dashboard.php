<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);

$activeTab = 'dashboard';
$useEditorialShell = true;
$editorialTopbarTitle = 'Overview';
require_once __DIR__ . '/../includes/header.php';

$pdo = getDBConnection();

// Core equipment & inventory metrics
$eqStats = $pdo->query("
    SELECT COUNT(*) AS eq_types,
           COALESCE(SUM(total_quantity), 0) AS total_units,
           COALESCE(SUM(available_quantity), 0) AS available_units
    FROM equipment
    WHERE is_active = 1
")->fetch() ?: ['eq_types' => 0, 'total_units' => 0, 'available_units' => 0];

$totalEquipmentTypes = (int)$eqStats['eq_types'];
$totalPhysicalUnits  = (int)$eqStats['total_units'];
$availableUnits      = (int)$eqStats['available_units'];
$deployedUnits       = max(0, $totalPhysicalUnits - $availableUnits);
$utilizationRate     = $totalPhysicalUnits > 0 ? round(($deployedUnits / $totalPhysicalUnits) * 100, 1) : 0.0;
$availableSharePct   = $totalPhysicalUnits > 0 ? (int)round(($availableUnits / $totalPhysicalUnits) * 100) : 0;

// Borrowing status aggregates
$statusRows = $pdo->query("SELECT status, COUNT(*) AS cnt FROM borrowing_requests GROUP BY status")->fetchAll();
$byStatus = [];
$totalTxnsAll = 0;
foreach ($statusRows as $sr) {
    $byStatus[$sr['status']] = (int)$sr['cnt'];
    $totalTxnsAll += (int)$sr['cnt'];
}
$activeBorrowed = ($byStatus['Borrowed'] ?? 0) + ($byStatus['Overdue'] ?? 0);
$pendingQueue   = ($byStatus['Pending'] ?? 0) + ($byStatus['Approved'] ?? 0);
$overdueCount   = $byStatus['Overdue'] ?? 0;

// Open damage/loss incidents
$damageCount = (int)$pdo->query("
    SELECT COUNT(*) FROM damage_loss_records
    WHERE penalty_status IN ('Pending Assessment', 'Assessed')
")->fetchColumn();

// Monthly transaction volume (Jan-Dec of current year, or fallback to all years by month if current year is empty)
$currentYear = (int)date('Y');
$monthlyStmt = $pdo->prepare("
    SELECT MONTH(created_at) AS m, COUNT(*) AS cnt
    FROM borrowing_requests
    WHERE YEAR(created_at) = ?
    GROUP BY MONTH(created_at)
");
$monthlyStmt->execute([$currentYear]);
$monthlyRows = $monthlyStmt->fetchAll();
$monthlyCounts = array_fill(1, 12, 0);
$yearSum = 0;
foreach ($monthlyRows as $mr) {
    $m = (int)$mr['m'];
    if ($m >= 1 && $m <= 12) {
        $monthlyCounts[$m] = (int)$mr['cnt'];
        $yearSum += (int)$mr['cnt'];
    }
}
$trendScopeLabel = (string)$currentYear;
if ($yearSum === 0 && $totalTxnsAll > 0) {
    $fallbackRows = $pdo->query("SELECT MONTH(created_at) AS m, COUNT(*) AS cnt FROM borrowing_requests GROUP BY MONTH(created_at)")->fetchAll();
    foreach ($fallbackRows as $mr) {
        $m = (int)$mr['m'];
        if ($m >= 1 && $m <= 12) {
            $monthlyCounts[$m] = (int)$mr['cnt'];
        }
    }
    $trendScopeLabel = 'All Years';
}

// Weekly / 7-day load + weekday sparkline (Mon -> Sun)
$weekTotal = (int)$pdo->query("SELECT COUNT(*) FROM borrowing_requests WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)")->fetchColumn();
$prevWeekTotal = (int)$pdo->query("SELECT COUNT(*) FROM borrowing_requests WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 14 DAY) AND created_at < DATE_SUB(CURDATE(), INTERVAL 7 DAY)")->fetchColumn();
$todayTxns = (int)$pdo->query("SELECT COUNT(*) FROM borrowing_requests WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$weekDeltaPct = $prevWeekTotal > 0 ? (int)round((($weekTotal - $prevWeekTotal) / $prevWeekTotal) * 100) : ($weekTotal > 0 ? 100 : 0);

$dayRows = $pdo->query("
    SELECT DAYOFWEEK(created_at) AS d, COUNT(*) AS cnt
    FROM borrowing_requests
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY DAYOFWEEK(created_at)
")->fetchAll();
// Map SQL DAYOFWEEK (1=Sun..7=Sat) -> Mon(0)..Sun(6)
$dayMap = array_fill(0, 7, 0);
foreach ($dayRows as $dr) {
    $sqlDow = (int)$dr['d'];
    $idx = ($sqlDow === 1) ? 6 : ($sqlDow - 2);
    if ($idx >= 0 && $idx <= 6) {
        $dayMap[$idx] = (int)$dr['cnt'];
    }
}
$weekDayLabels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

// Borrower group mix (Student / Faculty / Walk-in)
$grpRows = $pdo->query("
    SELECT COALESCE(u.role, 'student') AS r, br.borrow_type, COUNT(*) AS cnt
    FROM borrowing_requests br
    LEFT JOIN users u ON br.user_id = u.id
    GROUP BY u.role, br.borrow_type
")->fetchAll();
$grpStudent = 0;
$grpFaculty = 0;
$grpWalkin  = 0;
foreach ($grpRows as $gr) {
    $cnt = (int)$gr['cnt'];
    if (($gr['borrow_type'] ?? '') === 'temporary') {
        $grpWalkin += $cnt;
    } elseif (($gr['r'] ?? '') === 'faculty') {
        $grpFaculty += $cnt;
    } else {
        $grpStudent += $cnt;
    }
}
$grpTotal   = max(1, $grpStudent + $grpFaculty + $grpWalkin);
$pctStudent = (int)round(($grpStudent / $grpTotal) * 100);
$pctFaculty = (int)round(($grpFaculty / $grpTotal) * 100);
$pctWalkin  = max(0, 100 - $pctStudent - $pctFaculty);

$lastSyncFile = __DIR__ . '/../logs/last_overdue_sync.txt';
$lastAutoSyncTs = is_file($lastSyncFile) ? (int)@file_get_contents($lastSyncFile) : 0;

// Campus Queue lists (Overdue, Reminded, Pending, Recent)
$overdueWatchlist = $pdo->query("
    SELECT br.id, br.request_code, br.status, br.expected_return_date, br.room_destination,
           u.full_name, u.school_id, e.name AS eq_name, e.code AS eq_code,
           (SELECT MAX(n.created_at)
            FROM notifications n
            WHERE n.request_id = br.id
              AND n.user_id = br.user_id
              AND n.type IN ('overdue', 'due_soon')) AS last_reminded_at
    FROM borrowing_requests br
    JOIN users u ON br.user_id = u.id
    JOIN equipment e ON br.equipment_id = e.id
    WHERE br.status = 'Overdue'
    ORDER BY br.expected_return_date ASC
    LIMIT 6
")->fetchAll();

$remindedWatchlist = [];
try {
    $remindedWatchlist = $pdo->query("
        SELECT n.id AS notif_id, n.type AS notif_type, n.title AS notif_title, n.created_at AS reminded_at,
               br.id AS request_id, br.request_code, br.status, br.expected_return_date,
               u.full_name, u.school_id, e.name AS eq_name, e.code AS eq_code
        FROM notifications n
        JOIN borrowing_requests br ON n.request_id = br.id
        JOIN users u ON br.user_id = u.id
        JOIN equipment e ON br.equipment_id = e.id
        WHERE n.user_id = br.user_id
          AND n.type IN ('overdue', 'due_soon')
        ORDER BY n.created_at DESC, n.id DESC
        LIMIT 12
    ")->fetchAll();
} catch (Exception $e) {
    $remindedWatchlist = [];
}

$auditLogs = [];
try {
    ensureAuditSchema($pdo);
    $auditLogs = $pdo->query("
        SELECT id, actor_name, actor_role, category, action, target_type, target_label, details, ip_address, created_at
        FROM audit_logs
        ORDER BY created_at DESC, id DESC
        LIMIT 40
    ")->fetchAll();
} catch (Exception $e) {
    $auditLogs = [];
}

$pendingWatchlist = $pdo->query("
    SELECT br.id, br.request_code, br.status, br.borrow_date, br.room_destination, br.faculty_approval_status,
           u.full_name, u.school_id, e.name AS eq_name, e.code AS eq_code
    FROM borrowing_requests br
    JOIN users u ON br.user_id = u.id
    JOIN equipment e ON br.equipment_id = e.id
    WHERE br.status IN ('Pending', 'Approved')
    ORDER BY br.created_at DESC
    LIMIT 6
")->fetchAll();

$recentActivity = $pdo->query("
    SELECT br.id, br.request_code, br.status, br.created_at, br.borrow_date, br.room_destination,
           u.full_name, u.school_id, e.name AS eq_name, e.code AS eq_code
    FROM borrowing_requests br
    JOIN users u ON br.user_id = u.id
    JOIN equipment e ON br.equipment_id = e.id
    ORDER BY br.created_at DESC
    LIMIT 10
")->fetchAll();

// Top equipment for live Ctrl+K search
$topEquipmentSearch = $pdo->query("
    SELECT code, name, category, available_quantity, total_quantity
    FROM equipment
    WHERE is_active = 1
    ORDER BY available_quantity ASC, name ASC
    LIMIT 20
")->fetchAll();

// Prepare Stepped Area Chart geometry (Jan-Dec)
$monthLabels = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
$maxMonthVal = max(4, max($monthlyCounts));
$currMonthIdx = (int)date('n');
$svgW = 600;
$svgH = 110;
$stepW = $svgW / 12;
$padTop = 10;
$baseY = $svgH - 4;
$usableH = $baseY - $padTop;

$stepLinePts = [];
$monthPoints = [];
for ($m = 1; $m <= 12; $m++) {
    $x0 = ($m - 1) * $stepW;
    $x1 = $m * $stepW;
    $val = $monthlyCounts[$m];
    $y = $baseY - ($val / $maxMonthVal) * $usableH;
    if ($val === 0) {
        $y = $baseY - 2;
    }
    $stepLinePts[] = number_format($x0, 2, '.', '') . ',' . number_format($y, 2, '.', '');
    $stepLinePts[] = number_format($x1, 2, '.', '') . ',' . number_format($y, 2, '.', '');
    $monthPoints[$m] = ['x' => ($x0 + $x1) / 2, 'y' => $y, 'val' => $val];
}
$stepPathD = 'M ' . implode(' L ', $stepLinePts);
$areaPathD = $stepPathD . ' L ' . $svgW . ',' . $baseY . ' L 0,' . $baseY . ' Z';

// Weekday sparkline Bezier path
$spW = 280;
$spH = 44;
$spMax = max(1, max($dayMap));
$spCoords = [];
for ($i = 0; $i < 7; $i++) {
    $sx = ($i / 6) * ($spW - 12) + 6;
    $sy = ($spH - 8) - (($dayMap[$i] / $spMax) * ($spH - 18));
    $spCoords[] = ['x' => $sx, 'y' => $sy, 'val' => $dayMap[$i], 'lbl' => $weekDayLabels[$i]];
}
$spPath = 'M ' . number_format($spCoords[0]['x'], 2, '.', '') . ',' . number_format($spCoords[0]['y'], 2, '.', '');
for ($i = 0; $i < 6; $i++) {
    $p0 = $spCoords[$i];
    $p1 = $spCoords[$i + 1];
    $cx = ($p0['x'] + $p1['x']) / 2;
    $spPath .= ' C ' . number_format($cx, 2, '.', '') . ',' . number_format($p0['y'], 2, '.', '')
             . ' ' . number_format($cx, 2, '.', '') . ',' . number_format($p1['y'], 2, '.', '')
             . ' ' . number_format($p1['x'], 2, '.', '') . ',' . number_format($p1['y'], 2, '.', '');
}
$spArea = $spPath . ' L ' . number_format($spCoords[6]['x'], 2, '.', '') . ',' . $spH
        . ' L ' . number_format($spCoords[0]['x'], 2, '.', '') . ',' . $spH . ' Z';
$todayDowIdx = ((int)date('N')) - 1; // 0=Mon..6=Sun

// 5-day strip centered on today for Campus Queue
$stripDays = [];
for ($offset = -2; $offset <= 2; $offset++) {
    $ts = strtotime(($offset >= 0 ? '+' : '') . $offset . ' days');
    $stripDays[] = [
        'num' => date('d', $ts),
        'dow' => date('D', $ts),
        'active' => ($offset === 0),
    ];
}

// 48-tick segmented bar for Borrower Group Mix
$totalTicks = 48;
$ticksStudent = ($grpStudent + $grpFaculty + $grpWalkin) > 0 ? (int)round(($grpStudent / $grpTotal) * $totalTicks) : 16;
$ticksFaculty = ($grpStudent + $grpFaculty + $grpWalkin) > 0 ? (int)round(($grpFaculty / $grpTotal) * $totalTicks) : 16;
$ticksWalkin  = max(0, $totalTicks - $ticksStudent - $ticksFaculty);
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pages/admin_dashboard.css?v=<?= filemtime(__DIR__ . '/../assets/css/pages/admin_dashboard.css') ?>">

<div class="ov-shell">
  <!-- Search & Export Toolbar -->
  <div class="ov-toolbar">
    <div class="ov-search-wrap" id="ovSearchWrap">
      <div class="ov-search-box">
        <span style="color:#64748B;display:inline-flex;"><?= icon('search', 14) ?></span>
        <input type="text" id="ovSearchInput" placeholder="Search requests, borrowers, equipment..." autocomplete="off">
        <span class="ov-kbd">Ctrl K</span>
      </div>
      <div class="ov-search-results no-visible-scrollbar" id="ovSearchResults" role="listbox"></div>
    </div>
    <a href="reports.php" class="ov-export-btn">
      <?= icon('file-text', 14) ?>
      <span>Export</span>
    </a>
  </div>

  <!-- Main Workspace Grid -->
  <div class="ov-grid">
    <!-- Left Column: KPIs + Stepped Chart + Bottom 2 Cards -->
    <div class="ov-left-col">
      <div class="ov-kpi-row">
        <a href="equipment_admin.php" class="ov-kpi-card">
          <div class="ov-kpi-label">Total Equipment</div>
          <div class="ov-kpi-val"><?= number_format($totalPhysicalUnits) ?></div>
          <div class="ov-kpi-foot">
            <span class="ov-pill ov-pill-navy"><?= $availableSharePct ?>% ready</span>
            <span><?= (int)$availableUnits ?> avail across <?= (int)$totalEquipmentTypes ?> assets</span>
          </div>
        </a>

        <a href="<?= BASE_URL ?>common/history.php" class="ov-kpi-card">
          <div class="ov-kpi-label">Active Borrowings</div>
          <div class="ov-kpi-val"><?= number_format($activeBorrowed) ?></div>
          <div class="ov-kpi-foot">
            <span class="ov-pill ov-pill-gold"><?= (int)$pendingQueue ?> queued</span>
            <span>in active campus circulation</span>
          </div>
        </a>

        <a href="<?= BASE_URL ?>custodian/overdue.php?view=overdue" class="ov-kpi-card">
          <div class="ov-kpi-label">Overdue &amp; Flagged</div>
          <div class="ov-kpi-val"><?= number_format($overdueCount + $damageCount) ?></div>
          <div class="ov-kpi-foot">
            <span class="ov-pill <?= $overdueCount > 0 ? 'ov-pill-red' : 'ov-pill-ok' ?>"><?= (int)$overdueCount ?> overdue</span>
            <span><?= (int)$damageCount ?> open damage/loss</span>
          </div>
        </a>
      </div>

      <!-- Stepped Utilization & Borrowing Chart -->
      <div class="ov-card">
        <div class="ov-card-head">
          <span class="ov-card-title">Monthly Borrowing Activity</span>
          <a href="reports.php" class="ov-chip-btn">
            <?= icon('bar-chart-2', 12) ?>
            <span><?= e($trendScopeLabel) ?></span>
          </a>
        </div>
        <div class="ov-trend-metric">
          <span class="big"><?= number_format($utilizationRate, 1) ?>%</span>
          <span class="ov-pill ov-pill-navy"><?= (int)$deployedUnits ?>/<?= (int)$totalPhysicalUnits ?></span>
          <span style="font-size:11px;color:#64748B;">physical units currently deployed</span>
        </div>

        <div class="ov-chart-wrap">
          <svg viewBox="0 0 <?= $svgW ?> <?= $svgH ?>" width="100%" height="110" preserveAspectRatio="none" aria-label="Monthly Borrowing Activity Chart">
            <defs>
              <linearGradient id="logeqStepGrad" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="#152B52" stop-opacity="0.24" />
                <stop offset="100%" stop-color="#152B52" stop-opacity="0.02" />
              </linearGradient>
            </defs>
            <!-- Subtle horizontal grid guides -->
            <line x1="0" y1="<?= round($svgH * 0.25, 1) ?>" x2="<?= $svgW ?>" y2="<?= round($svgH * 0.25, 1) ?>" stroke="#F1F5F9" stroke-width="1" />
            <line x1="0" y1="<?= round($svgH * 0.55, 1) ?>" x2="<?= $svgW ?>" y2="<?= round($svgH * 0.55, 1) ?>" stroke="#F1F5F9" stroke-width="1" />
            <line x1="0" y1="<?= $baseY ?>" x2="<?= $svgW ?>" y2="<?= $baseY ?>" stroke="#E2E8F0" stroke-width="1" />
            <!-- Area & Stepped Line -->
            <path d="<?= $areaPathD ?>" fill="url(#logeqStepGrad)" />
            <path d="<?= $stepPathD ?>" fill="none" stroke="#152B52" stroke-width="2" stroke-linejoin="round" />
            <!-- Current month gold highlight bar -->
            <?php $cm = $monthPoints[$currMonthIdx]; ?>
            <circle cx="<?= number_format($cm['x'], 1, '.', '') ?>" cy="<?= number_format($cm['y'], 1, '.', '') ?>" r="3.5" fill="#F5B82E" stroke="#080C16" stroke-width="1.5" />
          </svg>
          <div class="ov-month-labels">
            <?php for ($m = 1; $m <= 12; $m++): ?>
              <span class="<?= $m === $currMonthIdx ? 'curr' : '' ?>" title="<?= e($monthLabels[$m - 1] . ': ' . $monthlyCounts[$m] . ' requests') ?>"><?= $monthLabels[$m - 1] ?></span>
            <?php endfor; ?>
          </div>
        </div>
      </div>

      <!-- Bottom Row: Weekly Load Sparkline + Borrower Group Mix -->
      <div class="ov-bottom-row">
        <div class="ov-card">
          <div class="ov-card-head">
            <span class="ov-card-title">Weekly Borrowing Load</span>
            <a href="reports.php" class="ov-chip-btn">Weekly View</a>
          </div>
          <div class="ov-trend-metric" style="margin-bottom:2px;">
            <span class="big"><?= number_format($weekTotal) ?> txns</span>
            <span class="ov-pill <?= $weekDeltaPct >= 0 ? 'ov-pill-navy' : 'ov-pill-gold' ?>"><?= ($weekDeltaPct >= 0 ? '+' : '') . $weekDeltaPct ?>%</span>
            <span style="font-size:10.5px;color:#64748B;">vs prior 7 days</span>
          </div>
          <svg viewBox="0 0 <?= $spW ?> <?= $spH ?>" width="100%" height="44" preserveAspectRatio="none" aria-label="Weekday Borrowing Sparkline">
            <defs>
              <linearGradient id="logeqSparkGrad" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="#F5B82E" stop-opacity="0.22" />
                <stop offset="100%" stop-color="#F5B82E" stop-opacity="0.0" />
              </linearGradient>
            </defs>
            <path d="<?= $spArea ?>" fill="url(#logeqSparkGrad)" />
            <path d="<?= $spPath ?>" fill="none" stroke="#152B52" stroke-width="2" stroke-linecap="round" />
            <?php $tp = $spCoords[$todayDowIdx]; ?>
            <circle cx="<?= number_format($tp['x'], 1, '.', '') ?>" cy="<?= number_format($tp['y'], 1, '.', '') ?>" r="3.2" fill="#F5B82E" stroke="#080C16" stroke-width="1.3" />
          </svg>
          <div class="ov-spark-foot">
            <span><?= date('M d, Y') ?> · <?= (int)$todayTxns ?> today</span>
            <span><?= number_format($totalTxnsAll) ?> Total Txns</span>
          </div>
        </div>

        <div class="ov-card">
          <div class="ov-card-head" style="margin-bottom:2px;">
            <span class="ov-card-title">Borrower Group Mix</span>
            <a href="users.php" class="ov-chip-btn">Accounts</a>
          </div>
          <div class="ov-ticks-row" aria-label="Borrower group ratio">
            <?php for ($i = 0; $i < $ticksStudent; $i++): ?><span class="ov-tick student"></span><?php endfor; ?>
            <?php for ($i = 0; $i < $ticksFaculty; $i++): ?><span class="ov-tick faculty"></span><?php endfor; ?>
            <?php for ($i = 0; $i < $ticksWalkin; $i++):  ?><span class="ov-tick walkin"></span><?php endfor; ?>
          </div>
          <div class="ov-mix-scale">
            <span>0%</span>
            <span>100%</span>
          </div>
          <div class="ov-mix-legend">
            <div>
              <div class="ov-mix-item-lbl"><span class="ov-dot" style="background:#152B52;"></span>Student</div>
              <div class="ov-mix-item-val"><?= (int)$grpStudent ?><span><?= $pctStudent ?>%</span></div>
            </div>
            <div>
              <div class="ov-mix-item-lbl"><span class="ov-dot" style="background:#F5B82E;"></span>Faculty</div>
              <div class="ov-mix-item-val"><?= (int)$grpFaculty ?><span><?= $pctFaculty ?>%</span></div>
            </div>
            <div>
              <div class="ov-mix-item-lbl"><span class="ov-dot" style="background:#0F766E;"></span>Walk-in</div>
              <div class="ov-mix-item-val"><?= (int)$grpWalkin ?><span><?= $pctWalkin ?>%</span></div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Right Tall Column: Campus Queue -->
    <div class="ov-queue-card">
      <div class="ov-card-head" style="margin-bottom:0;">
        <span class="ov-card-title">Campus Queue</span>
        <a href="<?= BASE_URL ?>custodian/overdue.php?view=overdue" class="ov-chip-btn">See All</a>
      </div>

      <?php $syncLabel = $lastAutoSyncTs > 0 ? ('Auto-Sync ' . date('g:i A', $lastAutoSyncTs)) : 'Auto-Sync Ready'; ?>
      <div class="ov-month-strip">
        <span><?= date('F Y') ?></span>
        <span style="display:inline-flex; align-items:center; gap:6px;">
          <span class="ov-pill ov-pill-ok" title="Last automatic due-soon and overdue sync"><?= e($syncLabel) ?></span>
          <span style="font-size:10.5px;font-weight:500;color:#64748B;"><?= (int)($overdueCount + $pendingQueue) ?> active</span>
        </span>
      </div>

      <div class="ov-day-strip">
        <?php foreach ($stripDays as $sd): ?>
          <div class="ov-day-pill <?= $sd['active'] ? 'active' : '' ?>">
            <div class="dnum"><?= e($sd['num']) ?></div>
            <div class="ddow"><?= e($sd['dow']) ?></div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="ov-tabs" role="tablist">
        <button type="button" class="ov-tab-btn active" onclick="switchQueueTab('overdue', this)">Overdue (<?= count($overdueWatchlist) ?>)</button>
        <button type="button" class="ov-tab-btn" onclick="switchQueueTab('reminded', this)">Reminded (<?= count($remindedWatchlist) ?>)</button>
        <button type="button" class="ov-tab-btn" onclick="switchQueueTab('pending', this)">Pending (<?= count($pendingWatchlist) ?>)</button>
        <button type="button" class="ov-tab-btn" onclick="switchQueueTab('recent', this)">Recent (<?= count($recentActivity) ?>)</button>
      </div>

      <!-- Tab: Overdue -->
      <div class="ov-queue-list no-visible-scrollbar" id="ovQueueOverdue">
        <?php if (empty($overdueWatchlist)): ?>
          <div style="padding:26px 12px;text-align:center;color:#64748B;font-size:12px;">
            No overdue items currently flagged.
          </div>
        <?php else: foreach ($overdueWatchlist as $item):
          $remTs = !empty($item['last_reminded_at']) ? strtotime($item['last_reminded_at']) : 0;
        ?>
          <a href="<?= BASE_URL ?>custodian/overdue.php?view=overdue" class="ov-queue-item">
            <div class="ov-q-top">
              <span style="display:inline-flex; align-items:center; gap:4px; flex-wrap:wrap;">
                <span class="ov-pill ov-pill-red">Overdue</span>
                <?php if ($remTs): ?>
                  <span class="ov-pill ov-pill-ok" title="Last reminder sent <?= date('M j, Y g:i A', $remTs) ?>">Reminded <?= date('M j, g:i A', $remTs) ?></span>
                <?php else: ?>
                  <span class="ov-pill ov-pill-gold">Not Yet Reminded</span>
                <?php endif; ?>
              </span>
              <span class="ov-q-code"><?= e($item['request_code']) ?></span>
            </div>
            <div class="ov-q-title"><?= e($item['eq_name']) ?></div>
            <div class="ov-q-sub">
              <span><?= e($item['full_name']) ?></span>
              <span>Due <?= date('M d, H:i', strtotime($item['expected_return_date'])) ?></span>
            </div>
          </a>
        <?php endforeach; endif; ?>
      </div>

      <!-- Tab: Reminded (Auto & Manual Borrower Reminders Log) -->
      <div class="ov-queue-list no-visible-scrollbar" id="ovQueueReminded" style="display:none;">
        <?php if (empty($remindedWatchlist)): ?>
          <div style="padding:26px 12px;text-align:center;color:#64748B;font-size:12px;">
            No automatic or manual borrower reminders recorded yet.
          </div>
        <?php else: foreach ($remindedWatchlist as $item):
          $remKindLabel = 'Auto Overdue';
          $remPillClass = 'ov-pill-red';
          if (($item['notif_type'] ?? '') === 'due_soon') {
              $remKindLabel = 'Auto Due-Soon';
              $remPillClass = 'ov-pill-gold';
          } elseif (strpos((string)($item['notif_title'] ?? ''), 'URGENT OVERDUE REMINDER') === 0) {
              $remKindLabel = 'Manual';
              $remPillClass = 'ov-pill-navy';
          }
          $remHref = (($item['status'] ?? '') === 'Overdue')
              ? (BASE_URL . 'custodian/overdue.php?view=overdue')
              : (BASE_URL . 'common/history.php');
        ?>
          <a href="<?= $remHref ?>" class="ov-queue-item">
            <div class="ov-q-top">
              <span class="ov-pill <?= $remPillClass ?>"><?= e($remKindLabel) ?></span>
              <span class="ov-q-code"><?= e($item['request_code']) ?></span>
            </div>
            <div class="ov-q-title"><?= e($item['eq_name']) ?></div>
            <div class="ov-q-sub">
              <span><?= e($item['full_name']) ?> &middot; <?= e($item['status']) ?></span>
              <span>Sent <?= date('M d, g:i A', strtotime($item['reminded_at'])) ?></span>
            </div>
          </a>
        <?php endforeach; endif; ?>
      </div>

      <!-- Tab: Pending -->
      <div class="ov-queue-list no-visible-scrollbar" id="ovQueuePending" style="display:none;">
        <?php if (empty($pendingWatchlist)): ?>
          <div style="padding:26px 12px;text-align:center;color:#64748B;font-size:12px;">
            No pending approvals in queue.
          </div>
        <?php else: foreach ($pendingWatchlist as $item): ?>
          <a href="<?= BASE_URL ?>common/history.php" class="ov-queue-item">
            <div class="ov-q-top">
              <span class="ov-pill ov-pill-gold"><?= e($item['status']) ?></span>
              <span class="ov-q-code"><?= e($item['request_code']) ?></span>
            </div>
            <div class="ov-q-title"><?= e($item['eq_name']) ?></div>
            <div class="ov-q-sub">
              <span><?= e($item['full_name']) ?></span>
              <span><?= !empty($item['room_destination']) ? e($item['room_destination']) : e($item['school_id']) ?></span>
            </div>
          </a>
        <?php endforeach; endif; ?>
      </div>

      <!-- Tab: Recent -->
      <div class="ov-queue-list no-visible-scrollbar" id="ovQueueRecent" style="display:none;">
        <?php if (empty($recentActivity)): ?>
          <div style="padding:26px 12px;text-align:center;color:#64748B;font-size:12px;">
            No recent borrowing transactions recorded.
          </div>
        <?php else: foreach ($recentActivity as $item): ?>
          <a href="<?= BASE_URL ?>common/history.php" class="ov-queue-item">
            <div class="ov-q-top">
              <span class="ov-pill ov-pill-navy"><?= e($item['status']) ?></span>
              <span class="ov-q-code"><?= e($item['request_code']) ?></span>
            </div>
            <div class="ov-q-title"><?= e($item['eq_name']) ?></div>
            <div class="ov-q-sub">
              <span><?= e($item['full_name']) ?></span>
              <span><?= date('M d, H:i', strtotime($item['created_at'])) ?></span>
            </div>
          </a>
        <?php endforeach; endif; ?>
      </div>
    </div>
  </div>

  <!-- System Audit Trail (Approvals, Releases, User Changes & Penalties) -->
  <div class="ov-card ov-audit-card">
    <div class="ov-card-head" style="margin-bottom:10px; flex-wrap:wrap;">
      <div style="display:flex; align-items:center; gap:8px;">
        <span class="ov-card-title">System Audit Trail</span>
        <span class="ov-pill ov-pill-navy"><?= count($auditLogs) ?> recent</span>
      </div>
      <div class="ov-audit-filters" role="group" aria-label="Filter audit logs">
        <button type="button" class="ov-audit-pill active" onclick="filterAuditLogs('all', this)">All</button>
        <button type="button" class="ov-audit-pill" onclick="filterAuditLogs('approval', this)">Approvals</button>
        <button type="button" class="ov-audit-pill" onclick="filterAuditLogs('release', this)">Releases</button>
        <button type="button" class="ov-audit-pill" onclick="filterAuditLogs('user', this)">Users</button>
        <button type="button" class="ov-audit-pill" onclick="filterAuditLogs('penalty', this)">Penalties</button>
      </div>
    </div>

    <?php if (empty($auditLogs)): ?>
      <div style="padding:26px 12px; text-align:center; color:#64748B; font-size:12.5px;">
        No audit events recorded yet. Approvals, equipment releases, and user account updates will appear here automatically.
      </div>
    <?php else: ?>
      <div class="ov-audit-wrap no-visible-scrollbar">
        <table class="ov-audit-table">
          <thead>
            <tr>
              <th>Timestamp</th>
              <th>Actor</th>
              <th>Action</th>
              <th>Target</th>
              <th>Details</th>
              <th>IP</th>
            </tr>
          </thead>
          <tbody id="ovAuditTableBody">
            <?php foreach ($auditLogs as $al):
              $cat = $al['category'] ?? 'system';
              $actPillClass = 'ov-pill-navy';
              if ($cat === 'approval') $actPillClass = 'ov-pill-gold';
              elseif ($cat === 'release') $actPillClass = 'ov-pill-ok';
              elseif ($cat === 'penalty') $actPillClass = 'ov-pill-red';
            ?>
              <tr class="ov-audit-row" data-category="<?= e($cat) ?>">
                <td class="ov-audit-mono" style="white-space:nowrap; color:#475569;">
                  <?= date('M d, g:i A', strtotime($al['created_at'])) ?>
                </td>
                <td style="white-space:nowrap;">
                  <span style="font-weight:600; color:#080C16;"><?= e($al['actor_name']) ?></span>
                  <span class="ov-pill ov-pill-navy" style="margin-left:4px; text-transform:capitalize;"><?= e($al['actor_role']) ?></span>
                </td>
                <td style="white-space:nowrap;">
                  <span class="ov-pill <?= $actPillClass ?>"><?= e(str_replace('_', ' ', $al['action'])) ?></span>
                </td>
                <td class="ov-audit-mono" style="white-space:nowrap; font-weight:600; color:#152B52;">
                  <?= e($al['target_label']) ?>
                </td>
                <td style="color:#334155; max-width:340px;">
                  <?= e(!empty($al['details']) ? $al['details'] : '—') ?>
                </td>
                <td class="ov-audit-mono" style="white-space:nowrap; color:#64748B;">
                  <?= e(!empty($al['ip_address']) ? $al['ip_address'] : '—') ?>
                </td>
              </tr>
            <?php endforeach; ?>
            <tr id="ovAuditEmptyFilter" style="display:none;">
              <td colspan="6" style="padding:20px; text-align:center; color:#64748B; font-size:12px;">No audit events in this category yet.</td>
            </tr>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
  function filterAuditLogs(cat, btn) {
    document.querySelectorAll('.ov-audit-pill').forEach(function(b) { b.classList.remove('active'); });
    if (btn) btn.classList.add('active');
    var rows = document.querySelectorAll('.ov-audit-row');
    var shown = 0;
    rows.forEach(function(r) {
      var ok = (cat === 'all' || r.getAttribute('data-category') === cat);
      r.style.display = ok ? '' : 'none';
      if (ok) shown++;
    });
    var emptyEl = document.getElementById('ovAuditEmptyFilter');
    if (emptyEl) emptyEl.style.display = (shown === 0) ? '' : 'none';
  }
  function switchQueueTab(tab, btn) {
    var btns = document.querySelectorAll('.ov-tab-btn');
    btns.forEach(function(b) { b.classList.remove('active'); });
    if (btn) btn.classList.add('active');
    document.getElementById('ovQueueOverdue').style.display  = (tab === 'overdue')  ? 'flex' : 'none';
    document.getElementById('ovQueueReminded').style.display = (tab === 'reminded') ? 'flex' : 'none';
    document.getElementById('ovQueuePending').style.display  = (tab === 'pending')  ? 'flex' : 'none';
    document.getElementById('ovQueueRecent').style.display   = (tab === 'recent')   ? 'flex' : 'none';
  }

  // Live Ctrl+K search over recent borrowing activity & equipment
  (function() {
    var searchIndex = <?= json_encode(array_merge(
        array_map(function($r) {
            return [
                'title' => $r['eq_name'] . ' · ' . $r['request_code'],
                'sub'   => $r['full_name'] . ' (' . $r['status'] . ')',
                'tag'   => $r['status'],
                'href'  => ($r['status'] === 'Overdue') ? (BASE_URL . 'custodian/overdue.php?view=overdue') : (BASE_URL . 'common/history.php'),
            ];
        }, $recentActivity),
        array_map(function($eq) {
            return [
                'title' => $eq['name'] . ' [' . $eq['code'] . ']',
                'sub'   => $eq['category'] . ' · ' . (int)$eq['available_quantity'] . '/' . (int)$eq['total_quantity'] . ' available',
                'tag'   => 'Asset',
                'href'  => 'equipment_admin.php',
            ];
        }, $topEquipmentSearch)
    ), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    var input = document.getElementById('ovSearchInput');
    var panel = document.getElementById('ovSearchResults');
    var wrap  = document.getElementById('ovSearchWrap');

    function esc(str) {
      return String(str).replace(/[&<>"']/g, function(m) {
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
      });
    }

    function renderResults(q) {
      var term = (q || '').trim().toLowerCase();
      if (!term) {
        panel.classList.remove('open');
        panel.innerHTML = '';
        return;
      }
      var matches = searchIndex.filter(function(item) {
        return item.title.toLowerCase().indexOf(term) !== -1 || item.sub.toLowerCase().indexOf(term) !== -1;
      }).slice(0, 8);

      if (!matches.length) {
        panel.innerHTML = '<div style="padding:10px 12px;font-size:12px;color:#64748B;">No matching equipment or requests found.</div>';
      } else {
        panel.innerHTML = matches.map(function(m) {
          return '<a class="ov-search-item" href="' + esc(m.href) + '">' +
                   '<div><div style="font-weight:600;color:#080C16;">' + esc(m.title) + '</div>' +
                   '<div style="font-size:11px;color:#64748B;">' + esc(m.sub) + '</div></div>' +
                   '<span class="ov-pill ov-pill-navy">' + esc(m.tag) + '</span>' +
                 '</a>';
        }).join('');
      }
      panel.classList.add('open');
    }

    if (input) {
      input.addEventListener('input', function() { renderResults(this.value); });
      input.addEventListener('focus', function() { if (this.value.trim()) renderResults(this.value); });
    }
    document.addEventListener('keydown', function(e) {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        if (input) { input.focus(); input.select(); }
      } else if (e.key === 'Escape' && panel) {
        panel.classList.remove('open');
      }
    });
    document.addEventListener('click', function(e) {
      if (wrap && panel && !wrap.contains(e.target)) {
        panel.classList.remove('open');
      }
    });
  })();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
