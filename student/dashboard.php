<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['student', 'faculty']);

$activeTab = 'dashboard';
$useEditorialShell = true;
$editorialTopbarTitle = 'Overview';
require_once __DIR__ . '/../includes/header.php';

$user = currentUser();
$pdo = getDBConnection();
$sysSettings = getSystemSettings($pdo);

$availableCount = 0;
$myRequests = [];
$activeReq = 0;
$borrowed = 0;
$myOverdue = 0;
$myPenalties = [];
$pendingFacultyApprovals = 0;
$categories = [];

if ($pdo) {
    ensurePenaltySchema($pdo);
    syncOverdueStatuses($pdo);

    // Get total available equipment
    $eqStmt = $pdo->query("SELECT COALESCE(SUM(available_quantity),0) as total_avail FROM equipment WHERE is_active = 1");
    $availableCount = (int)$eqStmt->fetchColumn();

    // Get categories with counts
    $catStmt = $pdo->query("
        SELECT category, COUNT(*) AS item_count, COALESCE(SUM(available_quantity),0) AS avail_units
        FROM equipment
        WHERE is_active = 1 AND category IS NOT NULL AND category != ''
        GROUP BY category
        ORDER BY avail_units DESC
        LIMIT 6
    ");
    $categories = $catStmt->fetchAll();

    // Get user requests
    $reqStmt = $pdo->prepare("
        SELECT br.*, 
               u.full_name as user_name, u.school_id, u.role as user_role,
               e.name as equipment_name, e.code as eq_code,
               COALESCE((SELECT dlr.penalty_status FROM damage_loss_records dlr WHERE dlr.borrowing_request_id = br.id ORDER BY dlr.id DESC LIMIT 1), br.penalty_status) AS penalty_status
        FROM borrowing_requests br
        JOIN users u ON br.user_id = u.id
        JOIN equipment e ON br.equipment_id = e.id
        WHERE br.user_id = ?
        ORDER BY br.created_at DESC
    ");
    $reqStmt->execute([$user['id']]);
    $myRequests = $reqStmt->fetchAll();

    foreach ($myRequests as $r) {
        if (in_array($r['status'], ['Pending', 'Faculty Approval', 'Approved'], true)) {
            $activeReq++;
        }
        if ($r['status'] === 'Borrowed') {
            $borrowed++;
        }
        if ($r['status'] === 'Overdue') {
            $myOverdue++;
        }
    }

    // Check unsettled penalties for this user
    try {
        $penStmt = $pdo->prepare("
            SELECT dlr.*, br.request_code, e.name AS equipment_name
            FROM damage_loss_records dlr
            JOIN borrowing_requests br ON dlr.borrowing_request_id = br.id
            JOIN equipment e ON br.equipment_id = e.id
            WHERE br.user_id = ? AND dlr.penalty_status IN ('Pending Assessment', 'Assessed')
            ORDER BY dlr.created_at DESC
        ");
        $penStmt->execute([$user['id']]);
        $myPenalties = $penStmt->fetchAll();
    } catch (Exception $e) {
        $myPenalties = [];
    }

    // If faculty, check pending endorsements assigned to this instructor
    $facDashId = (int)($user['id'] ?? 0);
    if ($user['role'] === 'faculty' && $facDashId > 0) {
        $pendFacStmt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM borrowing_requests 
            WHERE status = 'Faculty Approval'
              AND faculty_approval_status = 'Pending'
              AND (faculty_id = ? OR faculty_id IS NULL)
        ");
        $pendFacStmt->execute([$facDashId]);
        $pendingFacultyApprovals = (int)$pendFacStmt->fetchColumn();
    }
}

$alertTotal = (int)($myOverdue + count($myPenalties));
$maxCatAvail = 1;
foreach ($categories as $cat) {
    $avail = (int)($cat['avail_units'] ?? 0);
    if ($avail > $maxCatAvail) {
        $maxCatAvail = $avail;
    }
}
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pages/student_dashboard.css?v=<?= filemtime(__DIR__ . '/../assets/css/pages/student_dashboard.css') ?>">

<div class="ov-shell">
  <div class="ov-toolbar">
    <div class="ov-search-wrap">
      <span class="ov-search-icon"><?= icon('search', 15) ?></span>
      <input type="text" id="ovQuickSearch" class="ov-search-input" placeholder="Filter recent requests by code, equipment, room...">
      <span class="ov-kbd">Ctrl K</span>
    </div>
    <div class="ov-actions">
      <?php if ($user['role'] === 'faculty'): ?>
        <a href="<?= BASE_URL ?>faculty/faculty_approval.php" class="ov-btn <?= $pendingFacultyApprovals > 0 ? 'ov-btn-gold' : '' ?>">
          <?= icon('shield', 14) ?> Endorsements<?= $pendingFacultyApprovals > 0 ? ' (' . $pendingFacultyApprovals . ')' : '' ?>
        </a>
      <?php endif; ?>
      <a href="equipment.php" class="ov-btn"><?= icon('package', 14) ?> Browse Catalog</a>
      <a href="borrow_request.php" class="ov-btn ov-btn-primary"><?= icon('plus', 14) ?> New Borrow Request</a>
    </div>
  </div>

  <div class="ov-kpi-strip">
    <?php if ($user['role'] === 'faculty'): ?>
      <a href="<?= BASE_URL ?>faculty/faculty_approval.php" class="ov-kpi <?= $pendingFacultyApprovals > 0 ? 'is-warn' : '' ?>">
        <div>
          <span class="ov-kpi-label">Pending Endorsements</span>
          <span class="ov-kpi-val" style="color:<?= $pendingFacultyApprovals > 0 ? '#B45309' : '#0F172A' ?>;"><?= $pendingFacultyApprovals ?></span>
          <span class="ov-kpi-sub">Student requests awaiting review</span>
        </div>
        <div class="ov-kpi-icon"><?= icon('shield', 18) ?></div>
      </a>
    <?php endif; ?>

    <a href="equipment.php" class="ov-kpi">
      <div>
        <span class="ov-kpi-label">Available Equipment</span>
        <span class="ov-kpi-val"><?= $availableCount ?></span>
        <span class="ov-kpi-sub">Units ready for checkout</span>
      </div>
      <div class="ov-kpi-icon"><?= icon('package', 18) ?></div>
    </a>

    <a href="requests.php" class="ov-kpi <?= $activeReq > 0 ? 'is-warn' : '' ?>">
      <div>
        <span class="ov-kpi-label">Active Requests</span>
        <span class="ov-kpi-val" style="color:<?= $activeReq > 0 ? '#B45309' : '#0F172A' ?>;"><?= $activeReq ?></span>
        <span class="ov-kpi-sub">Awaiting or approved</span>
      </div>
      <div class="ov-kpi-icon"><?= icon('clock', 18) ?></div>
    </a>

    <a href="requests.php" class="ov-kpi">
      <div>
        <span class="ov-kpi-label">Borrowed Items</span>
        <span class="ov-kpi-val"><?= $borrowed ?></span>
        <span class="ov-kpi-sub">Currently in your custody</span>
      </div>
      <div class="ov-kpi-icon"><?= icon('clipboard', 18) ?></div>
    </a>

    <a href="requests.php" class="ov-kpi <?= $alertTotal > 0 ? 'is-danger' : '' ?>">
      <div>
        <span class="ov-kpi-label">Overdue &amp; Penalties</span>
        <span class="ov-kpi-val" style="color:<?= $alertTotal > 0 ? '#DC2626' : '#0F172A' ?>;"><?= $alertTotal ?></span>
        <span class="ov-kpi-sub"><?= $myOverdue ?> overdue &bull; <?= count($myPenalties) ?> penalty</span>
      </div>
      <div class="ov-kpi-icon"><?= icon('alert', 18) ?></div>
    </a>
  </div>

  <div class="ov-grid">
    <div class="ov-card">
      <div class="ov-card-head">
        <h2 class="ov-card-title">Recent Borrowing Activity</h2>
        <a href="requests.php" class="ov-card-link">View all &rarr;</a>
      </div>
      <div class="ov-table-wrap">
        <table class="ov-table" id="ovRecentTable">
          <thead>
            <tr>
              <th>Tx Code</th>
              <th>Equipment</th>
              <th>Purpose &amp; Room</th>
              <th>Requested</th>
              <th>Due</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach (array_slice($myRequests, 0, 8) as $r): ?>
              <?php
                $searchStr = strtolower(
                    ($r['request_code'] ?? '') . ' ' .
                    ($r['equipment_name'] ?? '') . ' ' .
                    ($r['eq_code'] ?? '') . ' ' .
                    ($r['purpose'] ?? '') . ' ' .
                    ($r['room_destination'] ?? '') . ' ' .
                    ($r['status'] ?? '')
                );
              ?>
              <tr data-search="<?= e($searchStr) ?>">
                <td style="white-space:nowrap;">
                  <div class="cell-title font-mono" style="color:#080C16; font-size:11.5px;"><?= e($r['request_code']) ?></div>
                  <div class="cell-sub"><?= (($r['borrow_type'] ?? '') === 'temporary') ? 'Walk-in' : 'Standard' ?></div>
                </td>
                <td>
                  <div class="cell-title"><?= e($r['equipment_name']) ?></div>
                  <div class="cell-sub font-mono" style="font-size:11px;"><?= e($r['eq_code']) ?></div>
                </td>
                <td style="max-width:185px;">
                  <div class="cell-title" style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="<?= e($r['purpose']) ?>"><?= e($r['purpose']) ?></div>
                  <div class="cell-sub"><?= !empty($r['room_destination']) ? e($r['room_destination']) : '—' ?></div>
                </td>
                <td style="white-space:nowrap;">
                  <div class="cell-title"><?= date('M j, Y', strtotime($r['created_at'])) ?></div>
                  <div class="cell-sub font-mono" style="font-size:11px;"><?= date('h:i A', strtotime($r['created_at'])) ?></div>
                </td>
                <td style="white-space:nowrap;">
                  <?php if (!empty($r['expected_return_date'])): ?>
                    <div class="cell-title"><?= date('M j, Y', strtotime($r['expected_return_date'])) ?></div>
                    <div class="cell-sub font-mono" style="font-size:11px;"><?= date('h:i A', strtotime($r['expected_return_date'])) ?></div>
                  <?php else: ?>
                    <span class="cell-sub">&mdash;</span>
                  <?php endif; ?>
                </td>
                <td style="white-space:nowrap;">
                  <?= statusBadge($r['status']) ?>
                  <?php if (!empty($r['penalty_status']) && $r['penalty_status'] !== 'No Penalty'): ?>
                    <div class="cell-sub" style="color:#B45309; font-weight:600;">Penalty: <?= e($r['penalty_status']) ?></div>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (empty($myRequests)): ?>
              <tr>
                <td colspan="6" class="ov-empty">No recent borrowing activity found.</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="ov-card">
      <div class="ov-card-head">
        <h2 class="ov-card-title">Category Availability</h2>
        <a href="equipment.php" class="ov-card-link">Full Catalog &rarr;</a>
      </div>
      <?php if (!empty($categories)): ?>
        <div class="ov-cat-list">
          <?php foreach ($categories as $cat): ?>
            <?php
              $avail = (int)($cat['avail_units'] ?? 0);
              $pct = $maxCatAvail > 0 ? max(8, (int)round(($avail / $maxCatAvail) * 100)) : 0;
            ?>
            <a href="equipment.php?cat=<?= urlencode($cat['category']) ?>" class="ov-cat-item">
              <div class="ov-cat-row">
                <span><?= e($cat['category']) ?></span>
                <span class="ov-cat-count"><?= $avail ?> units</span>
              </div>
              <div class="ov-bar-track">
                <div class="ov-bar-fill" style="width:<?= $pct ?>%;"></div>
              </div>
            </a>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="ov-empty">No equipment categories available.</div>
      <?php endif; ?>
      <div class="ov-office-meta">
        <div><strong>Office Hours:</strong> <?= e($sysSettings['office_hours']) ?></div>
        <div><strong>Custodian:</strong> <?= e($sysSettings['designated_custodian']) ?></div>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
  var searchInput = document.getElementById('ovQuickSearch');
  var table = document.getElementById('ovRecentTable');
  if (searchInput && table) {
    var rows = Array.prototype.slice.call(table.querySelectorAll('tbody tr[data-search]'));
    searchInput.addEventListener('input', function() {
      var q = searchInput.value.trim().toLowerCase();
      rows.forEach(function(row) {
        var hay = row.getAttribute('data-search') || '';
        row.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
      });
    });
    document.addEventListener('keydown', function(e) {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        searchInput.focus();
      }
    });
  }

  <?php if ($myOverdue > 0 || !empty($myPenalties)): ?>
    if (window.CEMS && typeof CEMS.toast === 'function') {
      CEMS.toast(
        <?= json_encode(
            ($myOverdue > 0 ? "You have {$myOverdue} overdue item(s). " : '') .
            (!empty($myPenalties) ? "You have " . count($myPenalties) . " active penalty record(s)." : '')
        ) ?>,
        'error',
        7000,
        'Accountability Notice'
      );
    }
  <?php endif; ?>

  <?php if ($user['role'] === 'faculty' && $pendingFacultyApprovals > 0): ?>
    if (window.CEMS && typeof CEMS.toast === 'function') {
      CEMS.toast(
        <?= json_encode("There are {$pendingFacultyApprovals} student request(s) awaiting your faculty endorsement.") ?>,
        'warning',
        6500,
        'Endorsement Needed'
      );
    }
  <?php endif; ?>
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
