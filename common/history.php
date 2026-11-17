<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

$user = currentUser();
$isAdminEditorial = in_array(($user['role'] ?? ''), ['admin', 'custodian'], true);
$activeTab = 'history';
if ($isAdminEditorial) {
    $useEditorialShell = true;
    $editorialTopbarTitle = 'Transaction History';
}
require_once __DIR__ . '/../includes/header.php';

$pdo = getDBConnection();
$requests = [];

if ($pdo) {
    $where = "";
    $params = [];
    $uid = $user['id'] ?? null;
    if (!$uid && !empty($user['school_id'])) {
        $ustmt = $pdo->prepare("SELECT id FROM users WHERE school_id = ?");
        $ustmt->execute([$user['school_id']]);
        $uid = $ustmt->fetchColumn();
    }

    if ($user['role'] === 'student') {
        $where = "WHERE br.user_id = ?";
        $params[] = $uid;
    } elseif ($user['role'] === 'faculty') {
        $where = "WHERE (br.user_id = ? OR br.faculty_id = ?)";
        $params[] = $uid;
        $params[] = $uid;
    }

    $stmt = $pdo->prepare("
        SELECT br.*, 
               u.full_name AS user_name, u.school_id, u.role AS user_role, u.phone AS user_phone, u.email AS user_email, u.department,
               e.name AS equipment_name, e.code AS eq_code, e.category AS eq_category,
               u_fac.full_name AS faculty_name
        FROM borrowing_requests br
        JOIN users u ON br.user_id = u.id
        JOIN equipment e ON br.equipment_id = e.id
        LEFT JOIN users u_fac ON br.faculty_id = u_fac.id
        $where
        ORDER BY br.created_at DESC
    ");
    $stmt->execute($params);
    $requests = $stmt->fetchAll();
}

$cntTotal = count($requests);
$cntActive = 0;
$cntReturned = 0;
$cntOverdue = 0;
foreach ($requests as $row) {
    $st = $row['status'] ?? '';
    if ($st === 'Borrowed' || $st === 'Approved') $cntActive++;
    elseif ($st === 'Returned') $cntReturned++;
    elseif ($st === 'Overdue') $cntOverdue++;
}
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pages/history.css?v=<?= filemtime(__DIR__ . '/../assets/css/pages/history.css') ?>">

<?php if ($isAdminEditorial): ?>
  <!-- Admin Editorial Toolbar -->
  <div class="hist-ed-toolbar">
    <div class="hist-ed-search">
      <span style="color:#64748B; display:inline-flex;"><?= icon('search', 14) ?></span>
      <input type="text" id="histSearchInput" placeholder="Search code, borrower, ID, equipment, room..." oninput="filterHistoryTable()" aria-label="Search Transactions">
      <span class="hist-ed-kbd">Ctrl K</span>
    </div>

    <select id="histStatusSelect" class="hist-ed-select" onchange="filterHistoryTable()" aria-label="Filter by Status">
      <option value="">All Statuses</option>
      <option value="Pending">Pending</option>
      <option value="Faculty Approval">Faculty Approval</option>
      <option value="Approved">Approved</option>
      <option value="Borrowed">Borrowed</option>
      <option value="Returned">Returned</option>
      <option value="Overdue">Overdue</option>
      <option value="Rejected">Rejected</option>
      <option value="Cancelled">Cancelled</option>
    </select>

    <select id="histTypeSelect" class="hist-ed-select" onchange="filterHistoryTable()" aria-label="Filter by Borrow Type">
      <option value="">All Borrow Types</option>
      <option value="standard">Standard Online</option>
      <option value="temporary">Walk-in / Temporary</option>
    </select>
  </div>

  <!-- Minimal KPI Strip -->
  <div class="hist-ed-kpi-strip">
    <div class="hist-ed-kpi-card">
      <span class="lbl">Total Transactions</span>
      <span class="val" style="color:#080C16;"><?= number_format($cntTotal) ?></span>
    </div>
    <div class="hist-ed-kpi-card">
      <span class="lbl">Active / Approved</span>
      <span class="val" style="color:#152B52;"><?= number_format($cntActive) ?></span>
    </div>
    <div class="hist-ed-kpi-card">
      <span class="lbl">Returned</span>
      <span class="val" style="color:#059669;"><?= number_format($cntReturned) ?></span>
    </div>
    <div class="hist-ed-kpi-card">
      <span class="lbl">Overdue</span>
      <span class="val" style="color:#DC2626;"><?= number_format($cntOverdue) ?></span>
    </div>
  </div>

  <div class="hist-ed-card">
    <div class="no-visible-scrollbar" style="width:100%; overflow-x:auto;">
      <table class="hist-ed-table">
        <colgroup>
          <col style="width:15%;">
          <col style="width:16.5%;">
          <col style="width:17%;">
          <col style="width:7%;">
          <col style="width:11.5%;">
          <col style="width:11.5%;">
          <col style="width:11.5%;">
          <col style="width:10%;">
        </colgroup>
        <thead>
          <tr>
            <th>Tx Code</th>
            <th>Borrower</th>
            <th>Equipment</th>
            <th>Room</th>
            <th>Borrowed</th>
            <th>Due</th>
            <th>Returned</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($requests as $r):
            $bType = $r['borrow_type'] ?? 'standard';
            $searchStr = strtolower(trim(
                ($r['request_code'] ?? '') . ' ' .
                ($r['user_name'] ?? '') . ' ' .
                ($r['school_id'] ?? '') . ' ' .
                ($r['user_phone'] ?? '') . ' ' .
                ($r['user_email'] ?? '') . ' ' .
                ($r['equipment_name'] ?? '') . ' ' .
                ($r['eq_code'] ?? '') . ' ' .
                ($r['room_destination'] ?? '') . ' ' .
                ($r['purpose'] ?? '') . ' ' .
                ($r['status'] ?? '')
            ));

            $borrowedRaw = !empty($r['released_at']) ? $r['released_at'] : ($r['borrow_date'] ?? null);
            $hasBorrowedTime = !empty($r['released_at']) || in_array($r['status'], ['Borrowed', 'Overdue', 'Returned'], true);
            $dueColor = ($r['status'] === 'Overdue') ? '#DC2626' : (($r['status'] === 'Borrowed') ? '#B45309' : '#0F172A');

            $modalPayload = [
                'request_code' => $r['request_code'] ?? '—',
                'borrow_type' => $bType,
                'status' => $r['status'] ?? 'Pending',
                'user_name' => $r['user_name'] ?? '—',
                'school_id' => $r['school_id'] ?? '—',
                'user_role' => ucfirst($r['user_role'] ?? 'Student'),
                'department' => $r['department'] ?? 'General Campus',
                'user_phone' => $r['user_phone'] ?? '',
                'user_email' => $r['user_email'] ?? '',
                'faculty_name' => $r['faculty_name'] ?? '',
                'faculty_status' => $r['faculty_approval_status'] ?? 'N/A',
                'equipment_name' => $r['equipment_name'] ?? '—',
                'eq_code' => $r['eq_code'] ?? '—',
                'eq_category' => $r['eq_category'] ?? 'General',
                'quantity' => (int)($r['quantity'] ?? 1),
                'released_serial' => $r['released_serial'] ?? '',
                'room_destination' => $r['room_destination'] ?? '—',
                'purpose' => $r['purpose'] ?? '—',
                'requested_at' => !empty($r['created_at']) ? date('M j, Y • h:i A', strtotime($r['created_at'])) : '—',
                'borrowed_at' => ($hasBorrowedTime && !empty($borrowedRaw)) ? date('M j, Y • h:i A', strtotime($borrowedRaw)) : 'Not yet released',
                'due_at' => !empty($r['expected_return_date']) ? date('M j, Y • h:i A', strtotime($r['expected_return_date'])) : '—',
                'returned_at' => !empty($r['actual_return_date']) ? date('M j, Y • h:i A', strtotime($r['actual_return_date'])) : '—',
                'condition_before' => $r['condition_before'] ?? 'Good',
                'condition_after' => $r['condition_after'] ?? '',
                'damage_description' => $r['damage_description'] ?? '',
                'custodian_remarks' => $r['custodian_remarks'] ?? '',
                'rejection_reason' => $r['rejection_reason'] ?? ''
            ];
          ?>
            <tr class="hist-row"
                data-status="<?= e($r['status']) ?>"
                data-type="<?= e($bType) ?>"
                data-search="<?= htmlspecialchars($searchStr, ENT_QUOTES, 'UTF-8') ?>"
                onclick='openHistoryDetailModal(<?= json_encode($modalPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'
                title="Click row to view full transaction details">
              <td>
                <div class="hist-cell-mono" style="font-weight:600; color:#0F1E36; white-space:nowrap;"><?= e($r['request_code']) ?></div>
                <div class="hist-cell-sub"><?= ($bType === 'temporary') ? 'Walk-in' : 'Standard' ?></div>
              </td>
              <td>
                <div class="hist-cell-title"><?= e($r['user_name']) ?></div>
                <div class="hist-cell-sub hist-cell-mono"><?= e($r['school_id']) ?></div>
              </td>
              <td>
                <div class="hist-cell-title"><?= e($r['equipment_name']) ?></div>
                <div class="hist-cell-sub hist-cell-mono"><?= e($r['eq_code']) ?> &bull; Qty <?= (int)$r['quantity'] ?></div>
              </td>
              <td style="font-size:12px; color:#334155;"><?= e(!empty($r['room_destination']) ? $r['room_destination'] : '—') ?></td>
              <td>
                <?php if ($hasBorrowedTime && !empty($borrowedRaw)): ?>
                  <div class="hist-cell-title" style="font-size:12px;"><?= date('M j, Y', strtotime($borrowedRaw)) ?></div>
                  <div class="hist-cell-sub hist-cell-mono"><?= date('h:i A', strtotime($borrowedRaw)) ?></div>
                <?php else: ?>
                  <div style="font-size:11.5px; color:#64748B; font-weight:500;">Not released</div>
                  <div class="hist-cell-sub hist-cell-mono">Req <?= !empty($r['created_at']) ? date('M j, g:i A', strtotime($r['created_at'])) : '—' ?></div>
                <?php endif; ?>
              </td>
              <td>
                <?php if (!empty($r['expected_return_date'])): ?>
                  <div class="hist-cell-title" style="font-size:12px; color:<?= $dueColor ?>;"><?= date('M j, Y', strtotime($r['expected_return_date'])) ?></div>
                  <div class="hist-cell-sub hist-cell-mono" style="color:<?= ($r['status'] === 'Overdue') ? '#DC2626' : '#64748B' ?>;"><?= date('h:i A', strtotime($r['expected_return_date'])) ?></div>
                <?php else: ?>
                  <span style="color:#94A3B8;">&mdash;</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if (!empty($r['actual_return_date'])): ?>
                  <div class="hist-cell-title" style="font-size:12px; color:#059669;"><?= date('M j, Y', strtotime($r['actual_return_date'])) ?></div>
                  <div class="hist-cell-sub hist-cell-mono"><?= date('h:i A', strtotime($r['actual_return_date'])) ?></div>
                <?php else: ?>
                  <span style="color:#94A3B8;">&mdash;</span>
                <?php endif; ?>
              </td>
              <td><?= statusBadge($r['status']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($requests)): ?>
            <tr><td colspan="8" style="text-align:center; padding:28px; color:#64748B;">No transaction history found.</td></tr>
          <?php endif; ?>
          <tr id="histNoMatches" style="display:none;">
            <td colspan="8" style="text-align:center; padding:28px; color:#64748B;">No transactions match your search criteria.</td>
          </tr>
        </tbody>
      </table>
    </div>
    <div id="histEdPagination" class="hist-ed-pag-bar" style="display:none;">
      <div id="histEdPaginationInfo">Page 1 of 1</div>
      <div class="hist-ed-pag-chevrons">
        <button type="button" id="histEdPrevBtn" class="hist-ed-chev-btn" aria-label="Previous Page" title="Previous Page">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
        </button>
        <button type="button" id="histEdNextBtn" class="hist-ed-chev-btn" aria-label="Next Page" title="Next Page">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
        </button>
      </div>
    </div>
  </div>

<?php else: ?>
  <div class="page-head">
    <div>
      <h1>Transaction History</h1>
      <p>Complete borrowing transaction log with real-time timestamps, borrower details, and usage locations.</p>
    </div>
  </div>

  <!-- Search & Filter Bar (Classic) -->
  <div class="hist-filter-bar">
    <div style="flex:1 1 320px; min-width:220px;">
      <div class="input-icon-wrap" style="position:relative;">
        <span class="icon-left" style="color:#94a3b8;"><?= icon('search', 16) ?></span>
        <input type="text" id="histSearchInput" class="form-control" placeholder="Search Transaction Code, Borrower, Phone, Equipment, Room..." oninput="filterHistoryTable()" style="margin:0; padding-left:38px; height:40px; font-size:13px; border-radius:8px;">
      </div>
    </div>
    <div style="flex:0 1 210px; min-width:165px;">
      <select id="histStatusSelect" class="form-control" onchange="filterHistoryTable()" style="margin:0; height:40px; font-size:13px; border-radius:8px; background:#fff;">
        <option value="">All Statuses</option>
        <option value="Pending">Pending</option>
        <option value="Faculty Approval">Faculty Approval</option>
        <option value="Approved">Approved</option>
        <option value="Borrowed">Borrowed</option>
        <option value="Returned">Returned</option>
        <option value="Overdue">Overdue</option>
        <option value="Rejected">Rejected</option>
        <option value="Cancelled">Cancelled</option>
      </select>
    </div>
    <div style="flex:0 1 210px; min-width:165px;">
      <select id="histTypeSelect" class="form-control" onchange="filterHistoryTable()" style="margin:0; height:40px; font-size:13px; border-radius:8px; background:#fff;">
        <option value="">All Borrow Types</option>
        <option value="standard">Standard Requests</option>
        <option value="temporary">Temporary / Walk-in</option>
      </select>
    </div>
  </div>

  <div class="table-wrap" style="background:#fff; border-radius:12px; border:1px solid #e2e8f0; overflow:hidden;">
    <table class="data-table" style="margin:0;">
      <thead>
        <tr>
          <th>Code</th>
          <th>Borrower</th>
          <th>Equipment</th>
          <th>Room</th>
          <th>Real-Time Schedule</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($requests as $r):
          $bType = $r['borrow_type'] ?? 'standard';
          $searchStr = strtolower(trim(
              ($r['request_code'] ?? '') . ' ' .
              ($r['user_name'] ?? '') . ' ' .
              ($r['school_id'] ?? '') . ' ' .
              ($r['user_phone'] ?? '') . ' ' .
              ($r['user_email'] ?? '') . ' ' .
              ($r['equipment_name'] ?? '') . ' ' .
              ($r['eq_code'] ?? '') . ' ' .
              ($r['room_destination'] ?? '') . ' ' .
              ($r['purpose'] ?? '') . ' ' .
              ($r['status'] ?? '')
          ));

          $borrowedRaw = !empty($r['released_at']) ? $r['released_at'] : ($r['borrow_date'] ?? null);
          $hasBorrowedTime = !empty($r['released_at']) || in_array($r['status'], ['Borrowed', 'Overdue', 'Returned'], true);

          $modalPayload = [
              'request_code' => $r['request_code'] ?? '—',
              'borrow_type' => $bType,
              'status' => $r['status'] ?? 'Pending',
              'user_name' => $r['user_name'] ?? '—',
              'school_id' => $r['school_id'] ?? '—',
              'user_role' => ucfirst($r['user_role'] ?? 'Student'),
              'department' => $r['department'] ?? 'General Campus',
              'user_phone' => $r['user_phone'] ?? '',
              'user_email' => $r['user_email'] ?? '',
              'faculty_name' => $r['faculty_name'] ?? '',
              'faculty_status' => $r['faculty_approval_status'] ?? 'N/A',
              'equipment_name' => $r['equipment_name'] ?? '—',
              'eq_code' => $r['eq_code'] ?? '—',
              'eq_category' => $r['eq_category'] ?? 'General',
              'quantity' => (int)($r['quantity'] ?? 1),
              'released_serial' => $r['released_serial'] ?? '',
              'room_destination' => $r['room_destination'] ?? '—',
              'purpose' => $r['purpose'] ?? '—',
              'requested_at' => !empty($r['created_at']) ? date('M j, Y • h:i A', strtotime($r['created_at'])) : '—',
              'borrowed_at' => ($hasBorrowedTime && !empty($borrowedRaw)) ? date('M j, Y • h:i A', strtotime($borrowedRaw)) : 'Not yet released',
              'due_at' => !empty($r['expected_return_date']) ? date('M j, Y • h:i A', strtotime($r['expected_return_date'])) : '—',
              'returned_at' => !empty($r['actual_return_date']) ? date('M j, Y • h:i A', strtotime($r['actual_return_date'])) : '—',
              'condition_before' => $r['condition_before'] ?? 'Good',
              'condition_after' => $r['condition_after'] ?? '',
              'damage_description' => $r['damage_description'] ?? '',
              'custodian_remarks' => $r['custodian_remarks'] ?? '',
              'rejection_reason' => $r['rejection_reason'] ?? ''
          ];
        ?>
          <tr class="hist-row"
              data-status="<?= e($r['status']) ?>"
              data-type="<?= e($bType) ?>"
              data-search="<?= htmlspecialchars($searchStr, ENT_QUOTES, 'UTF-8') ?>"
              onclick='openHistoryDetailModal(<?= json_encode($modalPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'
              title="Click row to view full transaction details">
            <td class="font-mono font-bold text-navy text-xs" style="white-space:nowrap;">
              <div><?= e($r['request_code']) ?></div>
              <?php if ($bType === 'temporary'): ?>
                <span class="badge" style="background:#FFF8EB; color:#B45309; border:1px solid #FDE68A; font-size:9px; padding:1px 5px; font-weight:700; margin-top:3px; display:inline-block;">WALK-IN</span>
              <?php endif; ?>
            </td>
            <td>
              <div class="font-bold text-sm" style="color:#0f172a;"><?= e($r['user_name']) ?></div>
              <div class="text-xs text-muted font-mono"><?= e($r['school_id']) ?></div>
            </td>
            <td>
              <div class="font-bold text-sm" style="color:#0f172a;"><?= e($r['equipment_name']) ?> <span style="font-weight:normal; color:#64748b;">x<?= (int)$r['quantity'] ?></span></div>
              <div class="text-xs text-muted font-mono"><?= e($r['eq_code']) ?></div>
            </td>
            <td style="white-space:nowrap;">
              <?php if (!empty($r['room_destination'])): ?>
                <span style="font-size:11.5px; color:#080C16; font-weight:700; display:inline-flex; align-items:center; gap:4px; background:#f8fafc; padding:3px 8px; border-radius:6px; border:1px solid #cbd5e1;">
                  <span style="color:#D97706; display:inline-flex;"><?= icon('map-pin', 12) ?></span>
                  <span><?= e($r['room_destination']) ?></span>
                </span>
              <?php else: ?>
                <span class="text-xs text-muted">&mdash;</span>
              <?php endif; ?>
            </td>
            <td class="font-mono text-xs" style="white-space:nowrap;">
              <?php if ($hasBorrowedTime && !empty($borrowedRaw)): ?>
                <div style="color:#0f172a; font-weight:700; font-size:11.5px;">
                  Borrowed: <?= date('M j, h:i A', strtotime($borrowedRaw)) ?>
                </div>
              <?php else: ?>
                <div style="color:#64748b; font-size:11.5px;">
                  Req: <?= date('M j, h:i A', strtotime($r['created_at'])) ?>
                </div>
              <?php endif; ?>
              <?php if (!empty($r['actual_return_date'])): ?>
                <div style="color:#15803d; font-weight:700; font-size:11.5px; margin-top:2px;">
                  Returned: <?= date('M j, h:i A', strtotime($r['actual_return_date'])) ?>
                </div>
              <?php elseif (!empty($r['expected_return_date'])): ?>
                <div class="text-muted" style="font-size:11px; margin-top:2px;">
                  Due: <?= date('M j, h:i A', strtotime($r['expected_return_date'])) ?>
                </div>
              <?php endif; ?>
            </td>
            <td style="white-space:nowrap;">
              <?= statusBadge($r['status']) ?>
              <?php if (!empty($r['condition_after'])): ?>
                <div class="text-xs" style="margin-top:3px; color:<?= $r['condition_after'] === 'Good' ? '#64748b' : '#b91c1c' ?>; font-weight:<?= $r['condition_after'] === 'Good' ? '500' : '700' ?>;">
                  Cond: <?= e($r['condition_after']) ?>
                </div>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($requests)): ?>
          <tr><td colspan="6" style="text-align:center; padding:24px; color:#64748b;">No transaction history found.</td></tr>
        <?php endif; ?>
        <tr id="histNoMatches" style="display:none;">
          <td colspan="6" style="text-align:center; padding:28px; color:#64748b;">No transactions match your search criteria.</td>
        </tr>
      </tbody>
    </table>
    <div id="histPagination" class="cems-pagination" style="display:none;">
      <div class="cems-pagination-info" id="histPaginationInfo"></div>
      <div class="cems-pagination-buttons" id="histPaginationButtons"></div>
    </div>
  </div>
<?php endif; ?>

<!-- =========================================================================
     TRANSACTION HISTORY DETAILS MODAL (Minimal Editorial)
     ========================================================================= -->
<div id="historyDetailModal" class="logeq-modal-backdrop" onclick="if(event.target===this) closeHistoryDetailModal();">
  <div class="logeq-modal logeq-modal-md" style="max-width:560px;">
    <div class="logeq-modal-head">
      <div>
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
          <h3 class="logeq-modal-title">Transaction Details</h3>
          <span id="hdmStatusBadge" class="badge" style="font-size:10px; padding:2px 8px; font-weight:700;">Status</span>
          <span id="hdmWalkinBadge" class="badge" style="display:none; background:#FEF3C7; color:#92400E; border:1px solid #FDE68A; font-size:9.5px; padding:1px 6px; font-weight:700;">WALK-IN</span>
        </div>
        <div id="hdmCode" class="logeq-modal-sub font-mono" style="margin-top:2px;">TXN-0000</div>
      </div>
      <button type="button" class="logeq-modal-close" onclick="closeHistoryDetailModal()" aria-label="Close"><?= icon('x', 16) ?></button>
    </div>

    <!-- Scrollable Body (Hidden Scrollbar) -->
    <div class="logeq-modal-body" style="display:flex; flex-direction:column; gap:12px;">
      <!-- Borrower & Equipment Summary -->
      <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px 14px;">
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px 14px; font-size:12.5px;">
          <div>
            <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase; letter-spacing:0.4px;">Borrower</div>
            <div id="hdmUserName" style="font-weight:800; color:#080C16; margin-top:2px;">—</div>
            <div id="hdmUserSub" class="font-mono text-muted" style="font-size:11.5px; margin-top:1px;">—</div>
          </div>
          <div>
            <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase; letter-spacing:0.4px;">Contact Details</div>
            <div id="hdmUserPhone" class="font-mono" style="margin-top:2px; font-size:12px; font-weight:600; color:#0f172a;">—</div>
            <div id="hdmUserEmail" style="margin-top:1px; font-size:11.5px; color:#64748b; word-break:break-all;">—</div>
          </div>
          <div style="padding-top:8px; border-top:1px solid #e2e8f0;">
            <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase; letter-spacing:0.4px;">Equipment &amp; Serial</div>
            <div id="hdmEquipmentName" style="font-weight:800; color:#080C16; margin-top:2px;">—</div>
            <div id="hdmEquipmentSub" class="font-mono text-muted" style="font-size:11.5px; margin-top:1px;">—</div>
          </div>
          <div style="padding-top:8px; border-top:1px solid #e2e8f0;">
            <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase; letter-spacing:0.4px;">Room Destination &amp; Purpose</div>
            <div id="hdmRoom" style="font-weight:800; color:#B45309; margin-top:2px;">—</div>
            <div id="hdmPurpose" style="font-size:11.5px; color:#475569; margin-top:1px;">—</div>
          </div>
        </div>
      </div>

      <!-- Real-Time Borrowing & Return Timeline -->
      <div style="background:#FFF8EB; border:1px solid #FDE68A; border-radius:10px; padding:12px 14px;">
        <div style="font-size:10.5px; text-transform:uppercase; color:#92400E; font-weight:800; letter-spacing:0.5px; margin-bottom:8px; display:flex; align-items:center; gap:6px;">
          <?= icon('clock', 13) ?> Real-Time Borrowing &amp; Return Log
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; font-size:12px;">
          <div style="background:#fff; border:1px solid #FDE68A; border-radius:8px; padding:8px 10px;">
            <div style="color:#64748b; font-size:10px; font-weight:700; text-transform:uppercase;">Borrowed (Released)</div>
            <div id="hdmBorrowedAt" class="font-mono" style="font-weight:800; color:#080C16; font-size:12px; margin-top:2px;">—</div>
          </div>
          <div style="background:#fff; border:1px solid #FDE68A; border-radius:8px; padding:8px 10px;">
            <div style="color:#64748b; font-size:10px; font-weight:700; text-transform:uppercase;">Returned (Actual)</div>
            <div id="hdmReturnedAt" class="font-mono" style="font-weight:800; color:#15803d; font-size:12px; margin-top:2px;">—</div>
          </div>
          <div style="background:#fff; border:1px solid #e2e8f0; border-radius:8px; padding:7px 10px;">
            <div style="color:#64748b; font-size:10px; font-weight:700; text-transform:uppercase;">Requested On</div>
            <div id="hdmRequestedAt" class="font-mono" style="font-weight:600; color:#475569; font-size:11.5px; margin-top:2px;">—</div>
          </div>
          <div style="background:#fff; border:1px solid #e2e8f0; border-radius:8px; padding:7px 10px;">
            <div style="color:#64748b; font-size:10px; font-weight:700; text-transform:uppercase;">Expected Return Deadline</div>
            <div id="hdmDueAt" class="font-mono" style="font-weight:700; color:#B45309; font-size:11.5px; margin-top:2px;">—</div>
          </div>
        </div>
      </div>

      <!-- Condition & Remarks -->
      <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px 14px;">
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; font-size:12px;">
          <div>
            <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase;">Release Condition</div>
            <div id="hdmCondBefore" style="font-weight:700; color:#0f172a; margin-top:2px;">Good</div>
          </div>
          <div>
            <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase;">Return Condition</div>
            <div id="hdmCondAfter" style="font-weight:800; color:#0f172a; margin-top:2px;">—</div>
          </div>
        </div>
        <div id="hdmNotesWrap" style="display:none; margin-top:8px; padding-top:8px; border-top:1px dashed #cbd5e1; font-size:12px;">
          <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase; margin-bottom:2px;">Remarks / Incident Notes</div>
          <div id="hdmNotesText" style="color:#334155; line-height:1.45;">—</div>
        </div>
      </div>
    </div>

    <!-- Footer -->
    <div style="background:#f8fafc; border-top:1px solid #e2e8f0; padding:11px 18px; display:flex; justify-content:flex-end; align-items:center; flex-shrink:0;">
      <button type="button" class="btn btn-primary btn-sm" onclick="closeHistoryDetailModal()" style="background:linear-gradient(135deg, #080C16 0%, #152B52 100%); border-color:#080C16; color:#F5B82E; font-weight:800; padding:7px 18px;">
        Close
      </button>
    </div>
  </div>
</div>

<script>window.isHistEditorial = <?= $isAdminEditorial ? 'true' : 'false' ?>;</script>
<script src="<?= BASE_URL ?>assets/js/pages/history.js?v=<?= filemtime(__DIR__ . '/../assets/js/pages/history.js') ?>"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
