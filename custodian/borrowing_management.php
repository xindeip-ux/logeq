<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/services/custodian_service.php';
$currentUser = requireRole(['custodian']);

$activeTab = 'custodian-requests';
$useEditorialShell = true;
$editorialTopbarTitle = 'Borrowing Management';
require_once __DIR__ . '/../includes/header.php';

$pdo = getDBConnection();
[$message, $error] = handleCustodianBorrowingPost($pdo, $currentUser);
extract(getCustodianBorrowingData($pdo));
$sysSettings = getSystemSettings($pdo);
$walkinEnabled = (($sysSettings['allow_walkin_borrowing'] ?? '1') === '1');
$walkinMaxHours = max(1, (int)($sysSettings['walkin_max_hours'] ?? 4));
?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pages/borrowing_management.css?v=<?= filemtime(__DIR__ . '/../assets/css/pages/borrowing_management.css') ?>">
<div class="bm-shell">
  <?php if ($message): ?>
    <div class="bm-alert bm-alert-ok"><?= e($message) ?></div>
  <?php endif; ?>
  <?php if ($error): ?>
    <div class="bm-alert bm-alert-err"><?= e($error) ?></div>
  <?php endif; ?>

  <!-- Toolbar -->
  <div class="bm-toolbar">
    <div class="bm-toolbar-left">
      <div class="bm-search-box">
        <span style="color:#64748B; display:inline-flex;"><?= icon('search', 14) ?></span>
        <input type="text" id="borrowSearchInput" placeholder="Search code, borrower, phone, room, item..." oninput="filterBorrowingList()" onkeydown="if(event.key==='Enter') event.preventDefault();" autocomplete="off">
        <span class="bm-kbd">Ctrl K</span>
      </div>
      <select id="borrowStatusSelect" class="bm-select" onchange="filterBorrowingList()">
        <option value="">All Statuses</option>
        <option value="Pending">Pending Approval</option>
        <option value="Approved">Ready to Release</option>
        <option value="Borrowed">Active Borrowed</option>
        <option value="Overdue">Overdue</option>
        <option value="Returned">Returned</option>
        <option value="temporary">Temporary / Walk-in Only</option>
      </select>
    </div>

    <button type="button" class="bm-btn-primary" <?= $walkinEnabled ? 'onclick="openWalkinModal()"' : 'disabled title="Quick Walk-in borrowing is disabled in System Settings" style="opacity:0.55;cursor:not-allowed;"' ?>>
      <?= icon('plus', 14) ?>
      <span>Quick Walk-in Borrow</span>
    </button>
  </div>

  <!-- 4 Mini KPI Cards -->
  <div class="bm-kpi-strip">
    <div class="bm-kpi-mini" onclick="document.getElementById('borrowStatusSelect').value='Pending'; filterBorrowingList();">
      <div>
        <div class="lbl">Pending Approval</div>
        <div class="sub">Awaiting review</div>
      </div>
      <div class="val" style="color:<?= $cntPending > 0 ? '#B45309' : '#080C16' ?>;"><?= $cntPending ?></div>
    </div>
    <div class="bm-kpi-mini" onclick="document.getElementById('borrowStatusSelect').value='Approved'; filterBorrowingList();">
      <div>
        <div class="lbl">Ready to Release</div>
        <div class="sub">Approved for pickup</div>
      </div>
      <div class="val" style="color:#152B52;"><?= $cntApproved ?></div>
    </div>
    <div class="bm-kpi-mini" onclick="document.getElementById('borrowStatusSelect').value='Borrowed'; filterBorrowingList();">
      <div>
        <div class="lbl">Active Borrowed</div>
        <div class="sub">Currently checked out</div>
      </div>
      <div class="val" style="color:#15803D;"><?= $cntBorrowed ?></div>
    </div>
    <div class="bm-kpi-mini" onclick="document.getElementById('borrowStatusSelect').value='Overdue'; filterBorrowingList();">
      <div>
        <div class="lbl">Overdue</div>
        <div class="sub">Past return deadline</div>
      </div>
      <div class="val" style="color:<?= $cntOverdue > 0 ? '#DC2626' : '#64748B' ?>;"><?= $cntOverdue ?></div>
    </div>
  </div>

  <!-- Table Card -->
  <div class="bm-table-card">
    <div class="bm-table-wrap">
      <table class="bm-table">
        <thead>
          <tr>
            <th>Tx Code</th>
            <th>Borrower</th>
            <th>Equipment</th>
            <th>Serial</th>
            <th>Room</th>
            <th>Borrowed</th>
            <th>Due</th>
            <th>Returned</th>
            <th>Status</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($requests as $r): 
            $bSearchText = strtolower(trim(($r['request_code'] ?? '') . ' ' . ($r['user_name'] ?? '') . ' ' . ($r['school_id'] ?? '') . ' ' . ($r['equipment_name'] ?? '') . ' ' . ($r['equipment_code'] ?? '') . ' ' . ($r['purpose'] ?? '') . ' ' . ($r['room_destination'] ?? '') . ' ' . ($r['borrow_type'] ?? '') . ' ' . ($r['user_phone'] ?? '') . ' ' . ($r['status'] ?? '') . ' ' . ($r['released_serial'] ?? '')));
            $relTimeRaw = !empty($r['released_at']) ? $r['released_at'] : (in_array($r['status'], ['Borrowed', 'Overdue', 'Returned'], true) && !empty($r['borrow_date']) ? $r['borrow_date'] : null);
          ?>
            <tr class="borrow-row"
                data-status="<?= e($r['status']) ?>"
                data-type="<?= e($r['borrow_type'] ?? 'standard') ?>"
                data-search="<?= htmlspecialchars($bSearchText, ENT_QUOTES, 'UTF-8') ?>"
                onclick='openCustodianDetailModal(<?= json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                title="Click to view full borrowing details">
              <td style="white-space:nowrap;">
                <div class="bm-cell-title bm-cell-mono" style="font-size:12px;"><?= e($r['request_code']) ?></div>
                <div class="bm-cell-sub"><?= (($r['borrow_type'] ?? '') === 'temporary') ? 'Walk-in' : 'Standard' ?></div>
              </td>
              <td style="white-space:nowrap;">
                <div class="bm-cell-title"><?= e($r['user_name']) ?></div>
                <div class="bm-cell-sub bm-cell-mono"><?= e($r['school_id']) ?></div>
              </td>
              <td style="white-space:nowrap;">
                <div class="bm-cell-title"><?= e($r['equipment_name']) ?></div>
                <div class="bm-cell-sub bm-cell-mono"><?= e($r['equipment_code']) ?> &bull; Qty <?= (int)$r['quantity'] ?></div>
              </td>
              <td class="bm-cell-mono" style="white-space:nowrap; color:#334155;">
                <?= !empty($r['released_serial']) ? e($r['released_serial']) : '<span style="color:#94A3B8;">&mdash;</span>' ?>
              </td>
              <td style="white-space:nowrap; color:#334155; font-size:12px;">
                <?= !empty($r['room_destination']) ? e($r['room_destination']) : '<span style="color:#94A3B8;">&mdash;</span>' ?>
              </td>
              <td style="white-space:nowrap;">
                <?php if (!empty($relTimeRaw)): ?>
                  <div class="bm-cell-title"><?= date('M j, Y', strtotime($relTimeRaw)) ?></div>
                  <div class="bm-cell-sub bm-cell-mono"><?= date('h:i A', strtotime($relTimeRaw)) ?></div>
                <?php else: ?>
                  <div class="bm-cell-sub">Req: <?= date('M j, Y', strtotime($r['created_at'])) ?></div>
                  <div class="bm-cell-sub bm-cell-mono"><?= date('h:i A', strtotime($r['created_at'])) ?></div>
                <?php endif; ?>
              </td>
              <td style="white-space:nowrap;">
                <?php if (!empty($r['expected_return_date'])): ?>
                  <div class="bm-cell-title" style="color:<?= $r['status'] === 'Overdue' ? '#DC2626' : '#080C16' ?>;">
                    <?= date('M j, Y', strtotime($r['expected_return_date'])) ?>
                  </div>
                  <div class="bm-cell-sub bm-cell-mono" style="color:<?= $r['status'] === 'Overdue' ? '#DC2626' : '#64748B' ?>;">
                    <?= date('h:i A', strtotime($r['expected_return_date'])) ?>
                  </div>
                <?php else: ?>
                  <span style="color:#94A3B8;">&mdash;</span>
                <?php endif; ?>
              </td>
              <td style="white-space:nowrap;">
                <?php if (!empty($r['actual_return_date'])): ?>
                  <div class="bm-cell-title" style="color:#059669;"><?= date('M j, Y', strtotime($r['actual_return_date'])) ?></div>
                  <div class="bm-cell-sub bm-cell-mono" style="color:#059669;"><?= date('h:i A', strtotime($r['actual_return_date'])) ?></div>
                <?php else: ?>
                  <span style="color:#94A3B8;">&mdash;</span>
                <?php endif; ?>
              </td>
              <td style="white-space:nowrap;">
                <div style="display:flex; flex-direction:column; align-items:flex-start; gap:3px;">
                  <?= statusBadge($r['status']) ?>
                  <?php if (!empty($r['condition_after']) && $r['condition_after'] !== 'Good'): ?>
                    <span class="badge" style="background:#fef2f2; color:#dc2626; border:1px solid #fecaca; font-size:9.5px; padding:1px 6px; font-weight:700;">
                      <?= e($r['condition_after']) ?>
                    </span>
                  <?php endif; ?>
                </div>
              </td>
              <td onclick="event.stopPropagation();" style="text-align:right; white-space:nowrap;">
                <div style="display:inline-flex; align-items:center; gap:5px; justify-content:flex-end;">
                  <?php if ($r['status'] === 'Pending'): ?>
                    <button type="button" class="bm-icon-btn danger" onclick="openRejectModal(<?= $r['id'] ?>, '<?= e(addslashes($r['user_name'])) ?>', '<?= e(addslashes($r['equipment_name'])) ?>')" title="Reject Request" aria-label="Reject Request">
                      <?= icon('x', 13) ?>
                    </button>
                    <button type="button" class="bm-icon-btn dark" onclick="openApproveModal(<?= $r['id'] ?>, '<?= e(addslashes($r['user_name'])) ?>', '<?= e(addslashes($r['equipment_name'])) ?>')" title="Approve Request" aria-label="Approve Request">
                      <?= icon('check', 13) ?>
                    </button>
                  <?php elseif ($r['status'] === 'Approved'): ?>
                    <button type="button" class="bm-icon-btn dark" onclick='openReleaseModal(<?= json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Verify &amp; Release Equipment" aria-label="Verify and Release">
                      <?= icon('package', 13) ?>
                    </button>
                  <?php elseif ($r['status'] === 'Borrowed' || $r['status'] === 'Overdue'): ?>
                    <form method="post" action="overdue.php" data-no-loading onsubmit="return sendReminderAjax(event, this)" style="display:inline; margin:0;"><?= csrfField() ?>
                      <input type="hidden" name="action" value="send_reminder">
                      <input type="hidden" name="ajax" value="1">
                      <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                      <button type="submit" class="bm-icon-btn reminder" title="Send Return Reminder" aria-label="Send Reminder">
                        <?= icon('send', 13) ?>
                      </button>
                    </form>
                    <button type="button" class="bm-icon-btn dark" onclick='openReturnModal(<?= json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Process Return" aria-label="Process Return">
                      <?= icon('check', 13) ?>
                    </button>
                  <?php elseif ($r['status'] === 'Returned'): ?>
                    <a href="overdue.php?view=penalties&amp;add_for=<?= (int)$r['id'] ?>" class="bm-icon-btn reminder" title="Add or Manage Penalty" aria-label="Add or Manage Penalty">
                      <?= icon('shield', 13) ?>
                    </a>
                  <?php else: ?>
                    <span style="color:#94A3B8; font-size:11px;">&mdash;</span>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if(empty($requests)): ?>
            <tr><td colspan="10" style="text-align:center;padding:24px;color:#94a3b8;">No requests found.</td></tr>
          <?php endif; ?>
          <tr id="borrowNoMatches" style="display:none;">
            <td colspan="10" style="text-align:center;padding:30px;color:#64748b;">No borrowing records found matching your search.</td>
          </tr>
        </tbody>
      </table>
    </div>
    <div id="borrowPagination" class="bm-pag-bar" style="display:none;">
      <div id="borrowPaginationInfo">Page 1 of 1</div>
      <div class="bm-pag-chevrons" id="borrowPaginationButtons"></div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/modals/borrowing_modals.php'; ?>

<script>
window.LOGEQ_BASE_URL = <?= json_encode(BASE_URL) ?>;
window.LOGEQ_PKG_ICON = <?= json_encode(icon('package', 22)) ?>;
</script>
<script src="<?= BASE_URL ?>assets/js/pages/borrowing_management.js?v=<?= filemtime(__DIR__ . '/../assets/js/pages/borrowing_management.js') ?>"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
