<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['custodian']);

$activeTab = 'dashboard';
$useEditorialShell = true;
$editorialTopbarTitle = 'Overview';
require_once __DIR__ . '/../includes/header.php';

$pdo = getDBConnection();

$availableCount = 0;
$totalUnits = 0;
$pendingApproval = 0;
$readyToRelease = 0;
$borrowedAll = 0;
$walkinActive = 0;
$overdueCount = 0;
$unsettledPenalties = 0;
$dueSoonCount = 0;
$deployedUnits = 0;
$utilizationRate = 0.0;
$todayRequests = 0;
$todayReturns = 0;

$categoryStats = [];
$topDemandList = [];
$maxCustBorrow = 1;
$overdueWatchlist = [];
$remindedWatchlist = [];
$pendingWatchlist = [];
$recentActivity = [];
$lowStockList = [];
$topEquipmentSearch = [];
$lastSyncFile = __DIR__ . '/../logs/last_overdue_sync.txt';
$lastAutoSyncTs = is_file($lastSyncFile) ? (int)@file_get_contents($lastSyncFile) : 0;

if ($pdo) {
    ensurePenaltySchema($pdo);
    syncOverdueStatuses($pdo);

    $eqAgg = $pdo->query("SELECT COALESCE(SUM(available_quantity),0) AS avail, COALESCE(SUM(total_quantity),0) AS total FROM equipment WHERE is_active = 1")->fetch();
    $availableCount = (int)($eqAgg['avail'] ?? 0);
    $totalUnits = (int)($eqAgg['total'] ?? 0);
    $deployedUnits = max(0, $totalUnits - $availableCount);
    $utilizationRate = $totalUnits > 0 ? round(($deployedUnits / $totalUnits) * 100, 1) : 0.0;

    $reqStmt = $pdo->query("SELECT status, borrow_type FROM borrowing_requests");
    while ($r = $reqStmt->fetch()) {
        if ($r['status'] === 'Pending') {
            $pendingApproval++;
        } elseif ($r['status'] === 'Approved') {
            $readyToRelease++;
        } elseif ($r['status'] === 'Borrowed') {
            $borrowedAll++;
            if (($r['borrow_type'] ?? '') === 'temporary') $walkinActive++;
        } elseif ($r['status'] === 'Overdue') {
            $overdueCount++;
            if (($r['borrow_type'] ?? '') === 'temporary') $walkinActive++;
        }
    }

    try {
        $unsettledPenalties = (int)$pdo->query("SELECT COUNT(*) FROM damage_loss_records WHERE penalty_status IN ('Pending Assessment', 'Assessed')")->fetchColumn();
    } catch (Exception $e) {
        $unsettledPenalties = 0;
    }

    try {
        $dueSoonCount = (int)$pdo->query("SELECT COUNT(*) FROM borrowing_requests WHERE status = 'Borrowed' AND expected_return_date BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 24 HOUR)")->fetchColumn();
    } catch (Exception $e) {
        $dueSoonCount = 0;
    }

    // Today's Desk Flow
    $todayTxnsStmt = $pdo->query("
        SELECT 
            COALESCE(SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END), 0) AS today_requests,
            COALESCE(SUM(CASE WHEN status = 'Returned' AND DATE(actual_return_date) = CURDATE() THEN 1 ELSE 0 END), 0) AS today_returns
        FROM borrowing_requests
    ")->fetch();
    $todayRequests = (int)($todayTxnsStmt['today_requests'] ?? 0);
    $todayReturns = (int)($todayTxnsStmt['today_returns'] ?? 0);

    // Category Stock Health (Available vs Borrowed vs Maintenance)
    $catRows = $pdo->query("
        SELECT category,
               COALESCE(SUM(total_quantity), 0) AS total_qty,
               COALESCE(SUM(CASE WHEN status != 'Under Maintenance' THEN available_quantity ELSE 0 END), 0) AS avail_qty,
               COALESCE(SUM(CASE WHEN status = 'Under Maintenance' THEN total_quantity ELSE 0 END), 0) AS maint_qty
        FROM equipment
        WHERE is_active = 1
        GROUP BY category
        ORDER BY total_qty DESC
    ")->fetchAll();
    foreach ($catRows as $cr) {
        $tot = max(1, (int)$cr['total_qty']);
        $av  = min($tot, (int)$cr['avail_qty']);
        $mnt = min($tot - $av, (int)$cr['maint_qty']);
        $bor = max(0, $tot - $av - $mnt);
        $categoryStats[] = [
            'category' => $cr['category'],
            'total'    => (int)$cr['total_qty'],
            'avail'    => $av,
            'borrowed' => $bor,
            'maint'    => $mnt,
            'pct_avail' => round(($av / $tot) * 100, 1),
            'pct_bor'   => round(($bor / $tot) * 100, 1),
            'pct_maint' => round(($mnt / $tot) * 100, 1),
        ];
    }

    // High-Demand Equipment (Top Borrowed Assets)
    $topDemandList = $pdo->query("
        SELECT e.id, e.code, e.name, e.category, e.total_quantity, e.available_quantity,
               COUNT(br.id) AS borrow_count,
               COALESCE(SUM(CASE WHEN br.status IN ('Borrowed', 'Overdue') THEN br.quantity ELSE 0 END), 0) AS currently_active
        FROM equipment e
        LEFT JOIN borrowing_requests br ON e.id = br.equipment_id
        WHERE e.is_active = 1
        GROUP BY e.id, e.code, e.name, e.category, e.total_quantity, e.available_quantity
        ORDER BY borrow_count DESC, e.name ASC
        LIMIT 4
    ")->fetchAll();
    foreach ($topDemandList as $td) {
        if ((int)$td['borrow_count'] > $maxCustBorrow) {
            $maxCustBorrow = (int)$td['borrow_count'];
        }
    }

    // Campus Queue Watchlists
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
        LIMIT 8
    ")->fetchAll();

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

    $pendingWatchlist = $pdo->query("
        SELECT br.id, br.request_code, br.status, br.borrow_date, br.room_destination,
               u.full_name, u.school_id, e.name AS eq_name, e.code AS eq_code
        FROM borrowing_requests br
        JOIN users u ON br.user_id = u.id
        JOIN equipment e ON br.equipment_id = e.id
        WHERE br.status IN ('Pending', 'Approved')
        ORDER BY br.created_at DESC
        LIMIT 8
    ")->fetchAll();

    $recentActivity = $pdo->query("
        SELECT br.id, br.request_code, br.status, br.created_at, br.room_destination,
               u.full_name, u.school_id, e.name AS eq_name, e.code AS eq_code
        FROM borrowing_requests br
        JOIN users u ON br.user_id = u.id
        JOIN equipment e ON br.equipment_id = e.id
        ORDER BY br.created_at DESC
        LIMIT 10
    ")->fetchAll();

    $lowStockList = $pdo->query("
        SELECT id, code, name, category, available_quantity, total_quantity, status, condition_status
        FROM equipment
        WHERE is_active = 1
          AND (available_quantity <= 1 OR status = 'Under Maintenance' OR condition_status IN ('Damaged', 'Needs Repair'))
        ORDER BY available_quantity ASC, name ASC
        LIMIT 5
    ")->fetchAll();

    $topEquipmentSearch = $pdo->query("
        SELECT code, name, category, available_quantity, total_quantity
        FROM equipment
        WHERE is_active = 1
        ORDER BY available_quantity ASC, name ASC
        LIMIT 20
    ")->fetchAll();
}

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

// SVG Donut Ring geometry for Physical Asset Utilization
$ringR = 36;
$ringCirc = 2 * M_PI * $ringR;
$ringDash = ($utilizationRate / 100) * $ringCirc;
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pages/custodian_dashboard.css?v=<?= filemtime(__DIR__ . '/../assets/css/pages/custodian_dashboard.css') ?>">

<div class="ov-shell">
  <!-- Toolbar -->
  <div class="ov-toolbar">
    <div class="ov-search-wrap" id="ovSearchWrap">
      <div class="ov-search-box">
        <span style="color:#64748B; display:inline-flex;"><?= icon('search', 14) ?></span>
        <input type="text" id="ovSearchInput" placeholder="Search transactions, equipment, borrowers..." autocomplete="off">
        <span class="ov-kbd">Ctrl K</span>
      </div>
      <div class="ov-search-results" id="ovSearchResults"></div>
    </div>

    <div class="ov-toolbar-actions">
      <a href="borrowing_management.php" class="ov-export-btn">
        <?= icon('clipboard', 14) ?>
        <span>Borrowing Desk</span>
      </a>
      <a href="inventory.php" class="ov-btn-outline">
        <?= icon('package', 14) ?>
        <span>Inventory</span>
      </a>
      <a href="<?= BASE_URL ?>admin/reports.php" class="ov-btn-outline">
        <?= icon('file', 14) ?>
        <span>Reports</span>
      </a>
    </div>
  </div>

  <!-- Main 2-Column Editorial Grid -->
  <div class="ov-grid">
    <!-- Left Column: Custodian KPIs + Category Stock Chart + Utilization Ring & Top Demand -->
    <div class="ov-left-col">
      <!-- Row 1 KPIs -->
      <div class="ov-kpi-row">
        <a href="borrowing_management.php" class="ov-kpi-card">
          <div class="ov-kpi-label">
            <span>Pending Approval</span>
            <span style="color:<?= $pendingApproval > 0 ? '#D97706' : '#94A3B8' ?>;"><?= icon('clock', 14) ?></span>
          </div>
          <div class="ov-kpi-val" style="color:<?= $pendingApproval > 0 ? '#B45309' : '#080C16' ?>;"><?= number_format($pendingApproval) ?></div>
          <div class="ov-kpi-foot">
            <span class="ov-pill <?= $pendingApproval > 0 ? 'ov-pill-gold' : 'ov-pill-ok' ?>"><?= $pendingApproval > 0 ? 'Needs review' : 'All clear' ?></span>
          </div>
        </a>

        <a href="borrowing_management.php" class="ov-kpi-card">
          <div class="ov-kpi-label">
            <span>Ready to Release</span>
            <span style="color:#152B52;"><?= icon('check', 14) ?></span>
          </div>
          <div class="ov-kpi-val"><?= number_format($readyToRelease) ?></div>
          <div class="ov-kpi-foot">
            <span class="ov-pill ov-pill-navy">Approved for pickup</span>
          </div>
        </a>

        <a href="borrowing_management.php" class="ov-kpi-card">
          <div class="ov-kpi-label">
            <span>Active Borrowed</span>
            <span style="color:#152B52;"><?= icon('package', 14) ?></span>
          </div>
          <div class="ov-kpi-val"><?= number_format($borrowedAll) ?></div>
          <div class="ov-kpi-foot">
            <span class="ov-pill ov-pill-navy"><?= $walkinActive ?> walk-in</span>
            <span>currently out</span>
          </div>
        </a>
      </div>

      <!-- Row 2 KPIs -->
      <div class="ov-kpi-row">
        <a href="overdue.php?view=overdue" class="ov-kpi-card">
          <div class="ov-kpi-label">
            <span>Overdue Items</span>
            <span style="color:<?= $overdueCount > 0 ? '#DC2626' : '#94A3B8' ?>;"><?= icon('alert', 14) ?></span>
          </div>
          <div class="ov-kpi-val" style="color:<?= $overdueCount > 0 ? '#DC2626' : '#080C16' ?>;"><?= number_format($overdueCount) ?></div>
          <div class="ov-kpi-foot">
            <span class="ov-pill <?= $overdueCount > 0 ? 'ov-pill-red' : 'ov-pill-ok' ?>"><?= $overdueCount > 0 ? 'Past due time' : 'None overdue' ?></span>
          </div>
        </a>

        <a href="overdue.php?view=penalties" class="ov-kpi-card">
          <div class="ov-kpi-label">
            <span>Active Penalties</span>
            <span style="color:<?= $unsettledPenalties > 0 ? '#DC2626' : '#94A3B8' ?>;"><?= icon('shield', 14) ?></span>
          </div>
          <div class="ov-kpi-val" style="color:<?= $unsettledPenalties > 0 ? '#DC2626' : '#080C16' ?>;"><?= number_format($unsettledPenalties) ?></div>
          <div class="ov-kpi-foot">
            <span class="ov-pill <?= $unsettledPenalties > 0 ? 'ov-pill-gold' : 'ov-pill-ok' ?>"><?= $unsettledPenalties > 0 ? 'Unsettled' : 'Cleared' ?></span>
          </div>
        </a>

        <a href="inventory.php" class="ov-kpi-card">
          <div class="ov-kpi-label">
            <span>Available Stock</span>
            <span style="color:#152B52;"><?= icon('box', 14) ?></span>
          </div>
          <div class="ov-kpi-val"><?= number_format($availableCount) ?> <span style="font-size:13px; font-weight:500; color:#64748B;">/ <?= number_format($totalUnits) ?></span></div>
          <div class="ov-kpi-foot">
            <span class="ov-pill ov-pill-navy"><?= $utilizationRate ?>% deployed</span>
          </div>
        </a>
      </div>

      <!-- Custodian Chart 1: Inventory Health by Category (Stacked Horizontal Bar Chart) -->
      <div class="ov-card">
        <div class="ov-card-head">
          <span class="ov-card-title">Inventory Stock Health by Category</span>
          <a href="inventory.php" class="ov-chip-btn">Manage Stock</a>
        </div>
        <?php if (empty($categoryStats)): ?>
          <div style="padding:20px; text-align:center; font-size:12px; color:#64748B;">No active equipment categories found.</div>
        <?php else: ?>
          <div class="cust-cat-list">
            <?php foreach ($categoryStats as $cs): ?>
              <div class="cust-cat-row">
                <div class="cust-cat-top">
                  <span class="cust-cat-name"><?= e($cs['category']) ?></span>
                  <span class="cust-cat-nums"><?= $cs['avail'] ?> avail &middot; <?= $cs['borrowed'] ?> out<?= $cs['maint'] > 0 ? ' &middot; ' . $cs['maint'] . ' maint' : '' ?> (<?= $cs['total'] ?> total)</span>
                </div>
                <div class="cust-stack-track" title="<?= e($cs['category']) ?>: <?= $cs['avail'] ?> Available, <?= $cs['borrowed'] ?> Borrowed, <?= $cs['maint'] ?> Maintenance">
                  <?php if ($cs['pct_avail'] > 0): ?><div class="cust-seg-avail" style="width:<?= $cs['pct_avail'] ?>%;"></div><?php endif; ?>
                  <?php if ($cs['pct_bor'] > 0):   ?><div class="cust-seg-bor" style="width:<?= $cs['pct_bor'] ?>%;"></div><?php endif; ?>
                  <?php if ($cs['pct_maint'] > 0): ?><div class="cust-seg-maint" style="width:<?= $cs['pct_maint'] ?>%;"></div><?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="cust-legend">
            <span><i style="background:#152B52;"></i> Available</span>
            <span><i style="background:#F5B82E;"></i> Checked Out</span>
            <span><i style="background:#DC2626;"></i> Maintenance</span>
          </div>
        <?php endif; ?>
      </div>

      <!-- Custodian Charts 2 & 3: Fleet Utilization Donut Ring + High-Demand Equipment -->
      <div class="ov-bottom-row">
        <div class="ov-card">
          <div class="ov-card-head">
            <span class="ov-card-title">Fleet Utilization &amp; Today's Flow</span>
            <span class="ov-pill ov-pill-navy">Live</span>
          </div>
          <div style="display:flex; align-items:center; gap:16px; margin-top:4px;">
            <svg width="92" height="92" viewBox="0 0 92 92" style="flex-shrink:0;" aria-label="Asset Utilization Ring">
              <circle cx="46" cy="46" r="<?= $ringR ?>" fill="none" stroke="#E2E8F0" stroke-width="9" />
              <circle cx="46" cy="46" r="<?= $ringR ?>" fill="none" stroke="<?= $utilizationRate > 75 ? '#DC2626' : ($utilizationRate > 40 ? '#F5B82E' : '#152B52') ?>" stroke-width="9" stroke-linecap="round"
                      stroke-dasharray="<?= number_format($ringDash, 2, '.', '') ?> <?= number_format($ringCirc, 2, '.', '') ?>"
                      transform="rotate(-90 46 46)" />
              <text x="46" y="49" text-anchor="middle" font-size="14" font-weight="700" fill="#080C16" font-family="Plus Jakarta Sans, sans-serif"><?= $utilizationRate ?>%</text>
            </svg>
            <div style="flex:1; display:grid; grid-template-columns:1fr 1fr; gap:8px;">
              <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:8px 10px;">
                <div style="font-size:10px; font-weight:600; color:#64748B;">Deployed</div>
                <div style="font-family:'JetBrains Mono',monospace; font-size:16px; font-weight:700; color:#080C16;"><?= $deployedUnits ?></div>
              </div>
              <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:8px 10px;">
                <div style="font-size:10px; font-weight:600; color:#64748B;">In Storage</div>
                <div style="font-family:'JetBrains Mono',monospace; font-size:16px; font-weight:700; color:#152B52;"><?= $availableCount ?></div>
              </div>
              <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:8px 10px;">
                <div style="font-size:10px; font-weight:600; color:#64748B;">Today's Req</div>
                <div style="font-family:'JetBrains Mono',monospace; font-size:16px; font-weight:700; color:#080C16;"><?= $todayRequests ?></div>
              </div>
              <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:8px 10px;">
                <div style="font-size:10px; font-weight:600; color:#64748B;">Checked In</div>
                <div style="font-family:'JetBrains Mono',monospace; font-size:16px; font-weight:700; color:#059669;"><?= $todayReturns ?></div>
              </div>
            </div>
          </div>
        </div>

        <div class="ov-card">
          <div class="ov-card-head">
            <span class="ov-card-title">High-Demand Equipment</span>
            <a href="<?= BASE_URL ?>admin/reports.php" class="ov-chip-btn">Full Report</a>
          </div>
          <?php if (empty($topDemandList)): ?>
            <div style="padding:18px; text-align:center; font-size:12px; color:#64748B;">No borrowing history recorded yet.</div>
          <?php else: ?>
            <div style="display:flex; flex-direction:column; gap:9px;">
              <?php foreach ($topDemandList as $idx => $td):
                $bCount = (int)$td['borrow_count'];
                $pctOfMax = $maxCustBorrow > 0 ? round(($bCount / $maxCustBorrow) * 100) : 0;
              ?>
                <div>
                  <div style="display:flex; justify-content:space-between; align-items:center; font-size:12px; margin-bottom:3px; gap:8px;">
                    <span style="font-weight:600; color:#080C16; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                      <span style="font-family:'JetBrains Mono',monospace; font-size:10.5px; color:#64748B;">#<?= $idx + 1 ?></span> <?= e($td['name']) ?>
                    </span>
                    <span style="font-family:'JetBrains Mono',monospace; font-size:11px; font-weight:700; color:#152B52; flex-shrink:0;"><?= $bCount ?>x</span>
                  </div>
                  <div class="cust-meter-track">
                    <div class="cust-meter-fill" style="width:<?= $pctOfMax ?>%; background:<?= $idx === 0 ? '#F5B82E' : '#152B52' ?>;"></div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Right Tall Column: Campus Queue (from Admin) + Stock Watchlist -->
    <div class="ov-right-col">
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
            <span style="font-size:10.5px;font-weight:500;color:#64748B;"><?= (int)($overdueCount + $pendingApproval + $readyToRelease) ?> active</span>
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
            <a href="borrowing_management.php" class="ov-queue-item">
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

      <!-- Stock & Maintenance Watchlist -->
      <?php if (!empty($lowStockList)): ?>
        <div class="ov-card">
          <div class="ov-card-head" style="margin-bottom:8px;">
            <span class="ov-card-title">Stock &amp; Maintenance Watchlist</span>
            <a href="inventory.php" class="ov-chip-btn">Inventory</a>
          </div>
          <div style="display:flex; flex-direction:column; gap:6px;">
            <?php foreach ($lowStockList as $ls):
              $av = (int)$ls['available_quantity'];
              $tot = (int)$ls['total_quantity'];
            ?>
              <a href="inventory.php?search=<?= urlencode($ls['code']) ?>" style="display:flex; align-items:center; justify-content:space-between; gap:8px; padding:6px 9px; border-radius:8px; background:#F8FAFC; border:1px solid #E2E8F0; text-decoration:none; color:#080C16;">
                <div style="min-width:0;">
                  <div style="font-weight:600; font-size:12px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?= e($ls['name']) ?></div>
                  <div style="font-family:'JetBrains Mono',monospace; font-size:10px; color:#64748B;"><?= e($ls['code']) ?> &middot; <?= $av ?>/<?= $tot ?></div>
                </div>
                <?php if ($ls['status'] === 'Under Maintenance'): ?>
                  <span class="ov-pill ov-pill-gold">Maint.</span>
                <?php elseif ($av === 0): ?>
                  <span class="ov-pill ov-pill-red">Out</span>
                <?php else: ?>
                  <span class="ov-pill ov-pill-gold">Low</span>
                <?php endif; ?>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
function switchQueueTab(tab, btn) {
  var btns = document.querySelectorAll('.ov-tab-btn');
  btns.forEach(function(b) { b.classList.remove('active'); });
  if (btn) btn.classList.add('active');
  document.getElementById('ovQueueOverdue').style.display  = (tab === 'overdue')  ? 'flex' : 'none';
  document.getElementById('ovQueueReminded').style.display = (tab === 'reminded') ? 'flex' : 'none';
  document.getElementById('ovQueuePending').style.display  = (tab === 'pending')  ? 'flex' : 'none';
  document.getElementById('ovQueueRecent').style.display   = (tab === 'recent')   ? 'flex' : 'none';
}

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
              'href'  => 'inventory.php?search=' . urlencode($eq['code']),
          ];
      }, $topEquipmentSearch)
  ), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

  var inp = document.getElementById('ovSearchInput');
  var panel = document.getElementById('ovSearchResults');
  var wrap = document.getElementById('ovSearchWrap');
  if (!inp || !panel || !wrap) return;

  function esc(str) {
    return String(str).replace(/[&<>"']/g, function(m) {
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
    });
  }

  function renderResults(q) {
    var needle = (q || '').trim().toLowerCase();
    if (!needle) {
      panel.classList.remove('open');
      panel.innerHTML = '';
      return;
    }
    var matches = searchIndex.filter(function(it) {
      return (it.title && it.title.toLowerCase().indexOf(needle) !== -1) ||
             (it.sub && it.sub.toLowerCase().indexOf(needle) !== -1) ||
             (it.tag && it.tag.toLowerCase().indexOf(needle) !== -1);
    }).slice(0, 8);

    if (!matches.length) {
      panel.innerHTML = '<div style="padding:10px; font-size:12px; color:#64748B; text-align:center;">No matching records</div>';
    } else {
      panel.innerHTML = matches.map(function(it) {
        return '<a class="ov-search-item" href="' + esc(it.href) + '">' +
          '<div><strong>' + esc(it.title) + '</strong><div style="font-size:11px; color:#64748B;">' + esc(it.sub) + '</div></div>' +
          '<span class="ov-pill ov-pill-navy">' + esc(it.tag) + '</span>' +
          '</a>';
      }).join('');
    }
    panel.classList.add('open');
  }

  inp.addEventListener('input', function() { renderResults(inp.value); });
  document.addEventListener('click', function(e) {
    if (!wrap.contains(e.target)) panel.classList.remove('open');
  });
  document.addEventListener('keydown', function(e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
      e.preventDefault();
      inp.focus();
      inp.select();
    }
  });
})();

<?php if ($overdueCount > 0 || $dueSoonCount > 0): ?>
document.addEventListener('DOMContentLoaded', function() {
  if (window.CEMS && typeof window.CEMS.toast === 'function') {
    <?php
      $toastParts = [];
      if ($overdueCount > 0) {
          $toastParts[] = $overdueCount . ' overdue item(s) past return deadline';
      }
      if ($dueSoonCount > 0) {
          $toastParts[] = $dueSoonCount . ' item(s) due within 24 hours';
      }
      $toastMsg = implode(' · ', $toastParts) . '.';
      $toastTitle = $overdueCount > 0 ? 'Overdue Reminder' : 'Return Reminder';
    ?>
    window.CEMS.toast(<?= json_encode($toastMsg) ?>, 'warning', 6500, <?= json_encode($toastTitle) ?>);
  }
});
<?php endif; ?>
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
