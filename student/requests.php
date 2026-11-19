<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['student', 'faculty']);

$activeTab = 'requests';
$useEditorialShell = true;
$editorialTopbarTitle = 'My Requests';
require_once __DIR__ . '/../includes/header.php';

$pdo = getDBConnection();
$user = currentUser();

if ($pdo && empty($user['id']) && !empty($user['school_id'])) {
    $ustmt = $pdo->prepare("SELECT id FROM users WHERE school_id = ?");
    $ustmt->execute([$user['school_id']]);
    $user['id'] = $ustmt->fetchColumn();
}

$flashMsg = '';
$flashType = 'success';

// Handle Cancel Request Action for Pending / Faculty Approval requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cancel_request') {
    requireCsrfToken();
    $cancelId = (int)($_POST['request_id'] ?? 0);
    if ($pdo && $cancelId > 0 && !empty($user['id'])) {
        $chkStmt = $pdo->prepare("SELECT * FROM borrowing_requests WHERE id = ? AND user_id = ?");
        $chkStmt->execute([$cancelId, $user['id']]);
        $reqRow = $chkStmt->fetch();
        if ($reqRow && in_array($reqRow['status'], ['Pending', 'Faculty Approval'], true)) {
            // Ensure approval enum columns support 'Cancelled' on strict-mode SQL servers
            try {
                $colStmt = $pdo->query("SHOW COLUMNS FROM borrowing_requests WHERE Field IN ('faculty_approval_status', 'custodian_approval_status')");
                foreach ($colStmt->fetchAll(PDO::FETCH_ASSOC) as $colInfo) {
                    $field = $colInfo['Field'] ?? '';
                    $typeStr = (string)($colInfo['Type'] ?? '');
                    if ($field === 'faculty_approval_status' && stripos($typeStr, "'Cancelled'") === false) {
                        $pdo->exec("ALTER TABLE borrowing_requests MODIFY COLUMN faculty_approval_status ENUM('Pending','Approved','Rejected','N/A','Cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'N/A'");
                    } elseif ($field === 'custodian_approval_status' && stripos($typeStr, "'Cancelled'") === false) {
                        $pdo->exec("ALTER TABLE borrowing_requests MODIFY COLUMN custodian_approval_status ENUM('Pending','Approved','Rejected','Cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending'");
                    }
                }
            } catch (Exception $e) {}

            $upd = $pdo->prepare("
                UPDATE borrowing_requests 
                SET status = 'Cancelled', 
                    custodian_approval_status = 'Cancelled',
                    faculty_approval_status = CASE WHEN faculty_approval_status = 'Pending' THEN 'Cancelled' ELSE faculty_approval_status END
                WHERE id = ? AND user_id = ? AND status IN ('Pending', 'Faculty Approval')
            ");
            if ($upd->execute([$cancelId, $user['id']]) && $upd->rowCount() > 0) {
                $flashMsg = 'Borrowing request ' . $reqRow['request_code'] . ' has been cancelled.';
                $flashType = 'warning';
                createNotification(
                    $pdo,
                    (int)$user['id'],
                    'Request Cancelled: ' . $reqRow['request_code'],
                    'You cancelled your borrowing request (' . $reqRow['request_code'] . ').',
                    'request_cancelled',
                    $cancelId
                );
            } else {
                $flashMsg = 'Unable to cancel request ' . $reqRow['request_code'] . '. Its status may have changed.';
                $flashType = 'danger';
            }
        } else {
            $flashMsg = 'Only requests that are still Pending or awaiting Faculty Approval can be cancelled.';
            $flashType = 'danger';
        }
    }
}

$requests = [];
if ($pdo && !empty($user['id'])) {
    $stmt = $pdo->prepare("
        SELECT br.*, 
               e.name as equipment_name, 
               e.code as equipment_code, 
               e.image_path,
               e.category as equipment_category,
               e.location as equipment_location,
               u_fac.full_name as faculty_name,
               u_cust.full_name as custodian_name,
               u_rel.full_name as released_by_name,
               COALESCE((SELECT dlr.penalty_status FROM damage_loss_records dlr WHERE dlr.borrowing_request_id = br.id ORDER BY dlr.id DESC LIMIT 1), br.penalty_status) AS penalty_status
        FROM borrowing_requests br
        JOIN equipment e ON br.equipment_id = e.id
        LEFT JOIN users u_fac ON br.faculty_id = u_fac.id
        LEFT JOIN users u_cust ON br.custodian_id = u_cust.id
        LEFT JOIN users u_rel ON br.released_by = u_rel.id
        WHERE br.user_id = ?
        ORDER BY br.created_at DESC
    ");
    $stmt->execute([$user['id']]);
    $requests = $stmt->fetchAll();

    foreach ($requests as &$r) {
        $relRaw = !empty($r['released_at']) ? $r['released_at'] : (in_array($r['status'], ['Borrowed', 'Overdue', 'Returned'], true) && !empty($r['borrow_date']) ? $r['borrow_date'] : null);
        $r['formatted_request_date'] = !empty($r['created_at']) ? date('M d, Y • h:i A', strtotime($r['created_at'])) : '—';
        $r['formatted_borrow_date'] = !empty($r['borrow_date']) ? date('M d, Y', strtotime($r['borrow_date'])) : (!empty($r['request_date']) ? date('M d, Y', strtotime($r['request_date'])) : 'N/A');
        $r['formatted_return_date'] = !empty($r['expected_return_date']) ? date('M d, Y • h:i A', strtotime($r['expected_return_date'])) : '—';
        $r['formatted_released_at'] = !empty($relRaw) ? date('M d, Y • h:i A', strtotime($relRaw)) : null;
        $r['formatted_actual_return'] = !empty($r['actual_return_date']) ? date('M d, Y • h:i A', strtotime($r['actual_return_date'])) : null;
        if (($r['status'] ?? '') === 'Cancelled') {
            if (($r['faculty_approval_status'] ?? '') === '') {
                $r['faculty_approval_status'] = 'Cancelled';
            }
            if (($r['custodian_approval_status'] ?? '') === '') {
                $r['custodian_approval_status'] = 'Cancelled';
            }
        }
        $r['status_badge_html'] = statusBadge($r['status']);
        $r['faculty_badge_html'] = statusBadge($r['faculty_approval_status']);
        $r['custodian_badge_html'] = statusBadge($r['custodian_approval_status']);
    }
    unset($r);
}
?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pages/student_requests.css?v=<?= filemtime(__DIR__ . '/../assets/css/pages/student_requests.css') ?>">

<?php if (empty($requests)): ?>
  <div class="empty-state">
    <div class="icon"><?= icon('clipboard', 48) ?></div>
    <h3>No requests yet</h3>
    <p>Browse the equipment catalog and submit your first borrowing request.</p>
    <a href="equipment.php" class="btn btn-primary btn-sm mt-3">Browse Equipment</a>
  </div>
<?php else: ?>
  <!-- Editorial Filter & Search Toolbar -->
  <div class="rq-toolbar">
    <div class="rq-search-wrap">
      <span class="rq-search-icon"><?= icon('search', 15) ?></span>
      <input type="search" id="reqSearchInput" class="rq-search-input" placeholder="Search code, equipment, room..." oninput="filterRequests(true)">
      <span class="rq-kbd">Ctrl K</span>
    </div>
    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
      <div class="filter-chips" id="reqStatusChips">
        <button type="button" class="chip active" data-status="all" onclick="setReqStatusFilter('all', this)">All (<?= count($requests) ?>)</button>
        <button type="button" class="chip" data-status="pending" onclick="setReqStatusFilter('pending', this)">Pending</button>
        <button type="button" class="chip" data-status="borrowed" onclick="setReqStatusFilter('borrowed', this)">Borrowed</button>
        <button type="button" class="chip" data-status="overdue" onclick="setReqStatusFilter('overdue', this)">Overdue</button>
        <button type="button" class="chip" data-status="returned" onclick="setReqStatusFilter('returned', this)">Returned</button>
        <button type="button" class="chip" data-status="cancelled" onclick="setReqStatusFilter('cancelled', this)">Cancelled</button>
      </div>
      <a href="equipment.php" class="rq-btn-primary"><?= icon('plus', 14) ?> New Request</a>
    </div>
  </div>

  <div class="rq-ed-card">
    <div class="rq-ed-wrap">
      <table class="rq-ed-table">
        <colgroup>
          <col style="width:165px;">
          <col style="width:210px;">
          <col style="width:95px;">
          <col style="width:120px;">
          <col style="width:120px;">
          <col style="width:110px;">
          <col style="width:90px;">
        </colgroup>
        <thead>
          <tr>
            <th>Tx Code</th>
            <th>Equipment</th>
            <th>Room</th>
            <th>Borrowed / Needed</th>
            <th>Due / Returned</th>
            <th>Status</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody id="requestsListContainer">
          <?php foreach ($requests as $r):
            $stLower = strtolower($r['status']);
            $catGroup = 'all';
            if (in_array($stLower, ['pending', 'faculty approval', 'approved'], true)) $catGroup = 'pending';
            elseif ($stLower === 'borrowed') $catGroup = 'borrowed';
            elseif ($stLower === 'overdue') $catGroup = 'overdue';
            elseif ($stLower === 'returned') $catGroup = 'returned';
            elseif (in_array($stLower, ['rejected', 'cancelled'], true)) $catGroup = 'cancelled';

            $canCancel = in_array($r['status'], ['Pending', 'Faculty Approval'], true);
            $searchBlob = strtolower($r['request_code'] . ' ' . $r['equipment_name'] . ' ' . $r['equipment_code'] . ' ' . ($r['room_destination'] ?? '') . ' ' . $r['purpose'] . ' ' . $r['status']);
            $startTs = (!empty($r['released_at']) && in_array($r['status'], ['Borrowed', 'Overdue', 'Returned'], true)) ? $r['released_at'] : $r['borrow_date'];
            $endTs = !empty($r['actual_return_date']) ? $r['actual_return_date'] : $r['expected_return_date'];
          ?>
            <tr class="req-card"
                data-status-group="<?= e($catGroup) ?>"
                data-search="<?= e($searchBlob) ?>"
                onclick="openRequestModal(<?= htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8') ?>)">
              <td style="white-space:nowrap;">
                <div class="rq-cell-title rq-cell-mono"><?= e($r['request_code']) ?></div>
                <div class="rq-cell-sub"><?= (($r['borrow_type'] ?? '') === 'temporary') ? 'Walk-in' : 'Standard' ?></div>
              </td>
              <td>
                <div class="rq-cell-title rq-ellipsis" title="<?= e($r['equipment_name']) ?>"><?= e($r['equipment_name']) ?></div>
                <div class="rq-cell-sub rq-cell-mono"><?= e($r['equipment_code']) ?> &bull; Qty <?= (int)$r['quantity'] ?></div>
              </td>
              <td>
                <div class="rq-cell-title rq-ellipsis"><?= e(!empty($r['room_destination']) ? $r['room_destination'] : '—') ?></div>
              </td>
              <td style="white-space:nowrap;">
                <?php if (!empty($startTs)): ?>
                  <div class="rq-cell-title"><?= date('M j, Y', strtotime($startTs)) ?></div>
                  <div class="rq-cell-sub rq-cell-mono"><?= date('h:i A', strtotime($startTs)) ?></div>
                <?php else: ?>
                  <span class="rq-cell-sub">&mdash;</span>
                <?php endif; ?>
              </td>
              <td style="white-space:nowrap;">
                <?php if (!empty($endTs)): ?>
                  <div class="rq-cell-title" style="<?= !empty($r['actual_return_date']) ? 'color:#059669;' : ($r['status'] === 'Overdue' ? 'color:#DC2626;' : '') ?>">
                    <?= date('M j, Y', strtotime($endTs)) ?>
                  </div>
                  <div class="rq-cell-sub rq-cell-mono"><?= date('h:i A', strtotime($endTs)) ?></div>
                <?php else: ?>
                  <span class="rq-cell-sub">&mdash;</span>
                <?php endif; ?>
              </td>
              <td style="white-space:nowrap;">
                <?= statusBadge($r['status']) ?>
              </td>
              <td style="text-align:right; white-space:nowrap;" onclick="event.stopPropagation();">
                <div class="rq-act-group">
                  <?php if ($canCancel): ?>
                    <button type="button" class="rq-icon-btn is-cancel" title="Cancel Request"
                            onclick='openCancelModal(<?= (int)$r["id"] ?>, <?= json_encode($r["request_code"]) ?>, <?= json_encode($r["equipment_name"]) ?>)'>
                      <?= icon('x', 14) ?>
                    </button>
                  <?php endif; ?>
                  <button type="button" class="rq-icon-btn" title="Print Borrowing Slip"
                          onclick='printSlip(<?= json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                    <?= icon('printer', 14) ?>
                  </button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          <tr id="reqEmptyFilterState" style="display:none;">
            <td colspan="7" style="padding:36px 20px; text-align:center; color:#64748B; font-size:13px;">
              No matching requests found. Try adjusting your status filter or search keywords.
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <div id="reqPagination" class="rq-ed-pag-bar">
      <span id="reqPaginationInfo">Page 1 of 1</span>
      <div class="rq-ed-chevrons">
        <button type="button" class="rq-ed-chev-btn" id="reqPrevBtn" onclick="goReqPage(reqCurrentPage - 1)" aria-label="Previous"><?= icon('chevron-left', 14) ?></button>
        <button type="button" class="rq-ed-chev-btn" id="reqNextBtn" onclick="goReqPage(reqCurrentPage + 1)" aria-label="Next"><?= icon('chevron-right', 14) ?></button>
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- Cancel Confirmation Modal (Minimal Editorial) -->
<div id="cancelReqModal" class="logeq-modal-backdrop" onclick="if(event.target===this) closeCancelModal();">
  <div class="logeq-modal logeq-modal-sm">
    <div class="logeq-modal-head">
      <div>
        <h3 class="logeq-modal-title">Cancel Request</h3>
        <div class="logeq-modal-sub">Withdraw pending borrowing request</div>
      </div>
      <button type="button" class="logeq-modal-close" onclick="closeCancelModal()" aria-label="Close"><?= icon('x', 16) ?></button>
    </div>
    <form method="post" action="requests.php">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="cancel_request">
      <input type="hidden" name="request_id" id="cancelReqIdInput" value="">
      <div class="logeq-modal-body">
        <p style="font-size:13.5px; color:#475569; line-height:1.5; margin:0;">
          Cancel request <strong id="cancelReqCodeText" class="font-mono" style="color:#0F1E36;"></strong> for <strong id="cancelReqEqText" style="color:#0F172A;"></strong>?
        </p>
      </div>
      <div class="logeq-modal-foot">
        <button type="button" class="logeq-mbtn" onclick="closeCancelModal()">Keep</button>
        <button type="submit" class="logeq-mbtn logeq-mbtn-danger">Yes, Cancel</button>
      </div>
    </form>
  </div>
</div>

<!-- Borrowing Details Modal (Minimal Editorial) -->
<div id="requestDetailModal" class="logeq-modal-backdrop" onclick="if(event.target===this) closeRequestModal();">
  <div class="logeq-modal logeq-modal-md">
    <div class="logeq-modal-head">
      <div>
        <div style="display:flex; align-items:center; gap:8px;">
          <h2 class="logeq-modal-title">Borrowing Details</h2>
          <span id="mStatusBadge"></span>
        </div>
        <div class="logeq-modal-sub font-mono" id="mReqCode"></div>
      </div>
      <button type="button" class="logeq-modal-close" onclick="closeRequestModal()" aria-label="Close">
        <?= icon('x', 16) ?>
      </button>
    </div>

    <div class="logeq-modal-body">
      <div class="logeq-modal-kv" style="margin-bottom:12px; display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;">
        <div style="display:flex; gap:10px; align-items:center;">
          <div id="mEqImg" style="width:44px; height:44px; flex-shrink:0;"></div>
          <div>
            <div style="font-size:14px; font-weight:700; color:#0F172A; line-height:1.25;" id="mEqName"></div>
            <div style="font-size:11.5px; color:#64748B; margin-top:2px;">
              <span class="font-mono" id="mEqCode" style="color:#0F1E36; font-weight:600;"></span>
              <span style="margin:0 5px; color:#CBD5E1;">&bull;</span>
              <span id="mEqCategory"></span>
            </div>
          </div>
        </div>
        <div id="mSerialContainer" style="text-align:right;"></div>
      </div>

      <div class="logeq-modal-kv">
        <div>
          <span class="logeq-kv-label">Qty &amp; Room</span>
          <span class="logeq-kv-val"><span id="mQty"></span> unit(s) &bull; <span id="mRoomDest"></span></span>
        </div>
        <div>
          <span class="logeq-kv-label">Purpose</span>
          <span class="logeq-kv-val" id="mPurpose"></span>
        </div>
        <div>
          <span class="logeq-kv-label">Requested On</span>
          <span id="mRequestedAt" class="logeq-kv-val font-mono" style="font-size:11.5px;">—</span>
        </div>
        <div>
          <span class="logeq-kv-label">Expected Return</span>
          <span id="mDueAt" class="logeq-kv-val font-mono" style="font-size:11.5px; color:#B45309;">—</span>
        </div>
        <div>
          <span class="logeq-kv-label">Borrowed (Released)</span>
          <span id="mBorrowedAt" class="logeq-kv-val font-mono" style="font-size:11.5px;">—</span>
        </div>
        <div>
          <span class="logeq-kv-label">Returned (Actual)</span>
          <span id="mReturnedAt" class="logeq-kv-val font-mono" style="font-size:11.5px; color:#15803D;">—</span>
        </div>
      </div>

      <div class="logeq-modal-kv" style="grid-template-columns:1fr; gap:6px; margin-bottom:0;">
        <div id="mFacSection" style="display:none; justify-content:space-between; align-items:center; gap:8px;">
          <div style="min-width:0; flex:1; font-size:12px;">
            <span style="font-weight:600; color:#334155;">Faculty:</span> <span id="mFacName" style="color:#64748B;"></span>
            <span id="mFacRemarksRow" style="display:none; font-size:11px; color:#64748B; font-style:italic; margin-left:6px;"></span>
          </div>
          <span id="mFacBadge" style="flex-shrink:0;"></span>
        </div>
        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
          <div style="min-width:0; flex:1; font-size:12px;">
            <span style="font-weight:600; color:#334155;">Custodian:</span> <span id="mCustName" style="color:#64748B;"></span>
            <span id="mCustRemarksRow" style="display:none; font-size:11px; color:#64748B; font-style:italic; margin-left:6px;"></span>
          </div>
          <span id="mCustBadge" style="flex-shrink:0;"></span>
        </div>
      </div>

      <div id="mDamageSection" style="display:none; margin-top:12px; background:#FEF2F2; border:1px solid #FECACA; border-radius:9px; padding:10px 12px; font-size:12px;">
        <div style="font-weight:700; color:#991B1B; display:flex; align-items:center; justify-content:space-between; gap:6px;">
          <span style="display:inline-flex; align-items:center; gap:5px;"><?= icon('alert', 13) ?> Accountability Note</span>
          <span id="mDamageSanctionBadge" style="font-size:11px; font-weight:700; color:#7F1D1D;"></span>
        </div>
        <div id="mDamageContent" style="color:#7F1D1D; margin-top:3px; font-size:11.5px;"></div>
      </div>
    </div>

    <div class="logeq-modal-foot" style="justify-content:space-between;">
      <button type="button" class="logeq-mbtn" onclick="closeRequestModal()">Close</button>
      <button type="button" class="logeq-mbtn logeq-mbtn-primary" id="mPrintBtn" onclick="printFromModal()">
        <?= icon('printer', 14) ?> Print Slip
      </button>
    </div>
  </div>
</div>

<script>
var currentModalData = null;
var activeStatusFilter = 'all';

function formatRealtimeDate(d) {
    var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    var m = months[d.getMonth()];
    var day = d.getDate();
    var yr = d.getFullYear();
    var hrs = d.getHours();
    var mins = String(d.getMinutes()).padStart(2, '0');
    var ampm = hrs >= 12 ? 'PM' : 'AM';
    hrs = hrs % 12;
    if (hrs === 0) hrs = 12;
    return m + ' ' + day + ', ' + yr + ' ' + hrs + ':' + mins + ' ' + ampm;
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function openCancelModal(id, code, eqName) {
    document.getElementById('cancelReqIdInput').value = id;
    document.getElementById('cancelReqCodeText').textContent = code;
    document.getElementById('cancelReqEqText').textContent = eqName;
    document.getElementById('cancelReqModal').style.display = 'flex';
}
function closeCancelModal() {
    document.getElementById('cancelReqModal').style.display = 'none';
}

function openRequestModal(data) {
    currentModalData = data;
    var codeHtml = escapeHtml(data.request_code);
    if (data.borrow_type === 'temporary') {
        codeHtml += ' <span class="badge" style="background:rgba(245,184,46,0.2); color:#F5B82E; border:1px solid rgba(245,184,46,0.45); font-size:10px; font-weight:700; margin-left:6px;">WALK-IN</span>';
    }
    document.getElementById('mReqCode').innerHTML = codeHtml;
    document.getElementById('mStatusBadge').innerHTML = data.status_badge_html;
    document.getElementById('mEqName').textContent = data.equipment_name;
    document.getElementById('mEqCode').textContent = data.equipment_code;
    document.getElementById('mEqCategory').textContent = data.equipment_category || 'Equipment';
    document.getElementById('mQty').textContent = data.quantity;
    document.getElementById('mRoomDest').textContent = data.room_destination || 'Campus Use';
    document.getElementById('mPurpose').textContent = data.purpose;

    document.getElementById('mBorrowedAt').textContent = data.formatted_released_at || '—';
    document.getElementById('mReturnedAt').textContent = data.formatted_actual_return || '—';
    document.getElementById('mRequestedAt').textContent = data.formatted_request_date || '—';
    document.getElementById('mDueAt').textContent = data.formatted_return_date || '—';

    var imgContainer = document.getElementById('mEqImg');
    if (data.image_path) {
        imgContainer.innerHTML = '<img src="' + <?= json_encode(BASE_URL) ?> + escapeHtml(data.image_path) + '" style="width:100%; height:100%; object-fit:contain; padding:3px; background:#fff; border-radius:8px; border:1px solid #e2e8f0;" alt="Eq">';
    } else {
        imgContainer.innerHTML = '<div style="width:100%; height:100%; background:#f1f5f9; display:flex; align-items:center; justify-content:center; color:#94a3b8; border-radius:8px; border:1px solid #e2e8f0;"><?= icon('package', 22) ?></div>';
    }

    var serialContainer = document.getElementById('mSerialContainer');
    if (data.released_serial && data.released_serial.trim() !== '') {
        serialContainer.innerHTML = '<div style="font-size:10px; font-weight:700; text-transform:uppercase; color:#64748b; margin-bottom:2px;">Serial No.</div>' +
            '<span class="font-mono" style="font-size:12.5px; font-weight:800; color:#080C16; background:#FEF3C7; padding:3px 9px; border-radius:6px; border:1px solid #FDE68A; display:inline-block;">' + escapeHtml(data.released_serial) + '</span>';
    } else {
        serialContainer.innerHTML = '<div style="font-size:10px; font-weight:700; text-transform:uppercase; color:#94a3b8; margin-bottom:2px;">Serial No.</div>' +
            '<span style="font-size:11px; color:#64748b; font-weight:600; background:#f1f5f9; padding:3px 8px; border-radius:6px; display:inline-block;">Not Assigned</span>';
    }

    var facSection = document.getElementById('mFacSection');
    var facRemarksRow = document.getElementById('mFacRemarksRow');
    if (data.faculty_approval_status && data.faculty_approval_status !== 'N/A') {
        facSection.style.display = 'flex';
        document.getElementById('mFacName').textContent = data.faculty_name ? ' (' + data.faculty_name + ')' : '';
        document.getElementById('mFacBadge').innerHTML = data.faculty_badge_html;
        if (data.faculty_remarks && data.faculty_remarks.trim() !== '') {
            facRemarksRow.style.display = 'inline';
            facRemarksRow.textContent = '— "' + data.faculty_remarks + '"';
        } else {
            facRemarksRow.style.display = 'none';
        }
    } else {
        facSection.style.display = 'none';
        facRemarksRow.style.display = 'none';
    }

    document.getElementById('mCustName').textContent = data.custodian_name ? ' (' + data.custodian_name + ')' : '';
    document.getElementById('mCustBadge').innerHTML = data.custodian_badge_html;
    var custRemarksRow = document.getElementById('mCustRemarksRow');
    if (data.custodian_remarks && data.custodian_remarks.trim() !== '') {
        custRemarksRow.style.display = 'inline';
        custRemarksRow.textContent = '— "' + data.custodian_remarks + '"';
    } else {
        custRemarksRow.style.display = 'none';
    }

    var damageSec = document.getElementById('mDamageSection');
    var damageContent = document.getElementById('mDamageContent');
    var sanctionBadge = document.getElementById('mDamageSanctionBadge');
    var hasConditionIssue = (data.condition_after && data.condition_after !== 'Good' && data.condition_after !== '');
    var hasDamageDesc = (data.damage_description && data.damage_description.trim() !== '');
    if (hasConditionIssue || hasDamageDesc) {
        damageSec.style.display = 'block';
        sanctionBadge.textContent = (data.penalty_status && data.penalty_status !== 'No Penalty') ? data.penalty_status : '';
        var parts = [];
        if (hasConditionIssue) parts.push('Condition: <strong>' + escapeHtml(data.condition_after) + '</strong>');
        if (hasDamageDesc) parts.push(escapeHtml(data.damage_description));
        damageContent.innerHTML = parts.join(' &bull; ');
    } else {
        damageSec.style.display = 'none';
    }

    document.getElementById('requestDetailModal').style.display = 'flex';
}

function closeRequestModal() {
    document.getElementById('requestDetailModal').style.display = 'none';
    currentModalData = null;
}

function printFromModal() {
    if (currentModalData) {
        printSlip(currentModalData);
    }
}

window.addEventListener('click', function(e) {
    if (e.target === document.getElementById('requestDetailModal')) closeRequestModal();
    if (e.target === document.getElementById('cancelReqModal')) closeCancelModal();
});

function printSlip(txCode) {
    var now = new Date();
    var printedTime = formatRealtimeDate(now);
    
    var r = null;
    if (typeof txCode === 'object' && txCode !== null) {
        r = txCode;
        txCode = r.request_code;
    } else if (currentModalData && currentModalData.request_code === txCode) {
        r = currentModalData;
    }
    
    var eqName = r ? escapeHtml(r.equipment_name) : 'Campus Equipment';
    var eqCode = r ? escapeHtml(r.equipment_code) : '';
    var qty = r ? r.quantity : '1';
    var purpose = r ? escapeHtml(r.purpose) : 'Academic';
    var roomDest = (r && r.room_destination) ? escapeHtml(r.room_destination) : 'Campus / Laboratory';
    var reqDate = (r && r.formatted_request_date) ? escapeHtml(r.formatted_request_date) : printedTime;
    var returnDate = (r && r.formatted_return_date) ? escapeHtml(r.formatted_return_date) : 'N/A';
    var serial = (r && r.released_serial && r.released_serial.trim() !== '') ? escapeHtml(r.released_serial) : 'Pending Release (To be assigned by Custodian)';

    var borrowerName = <?= json_encode($user['full_name'] ?? $user['name'] ?? 'Student') ?>;
    var borrowerId = <?= json_encode($user['school_id'] ?? '') ?>;
    var borrowerRole = <?= json_encode(strtoupper($user['role'] ?? 'STUDENT')) ?>;
    var borrowerDept = <?= json_encode($user['department'] ?? 'USTP Jasaan Campus') ?>;
    var borrowerPhone = <?= json_encode($user['phone'] ?? '') ?>;
    var borrowerEmail = <?= json_encode($user['email'] ?? '') ?>;
    var borrowerContact = borrowerPhone ? (borrowerPhone + (borrowerEmail ? ' | ' + borrowerEmail : '')) : (borrowerEmail || 'On Official Student Record');

    var win = window.open('', '_blank');
    win.document.write('<!DOCTYPE html><html><head><title>LOGEQ Borrowing Slip - ' + txCode + '</title>');
    win.document.write('<style>' +
        '@page { size: portrait; margin: 15mm; }' +
        'body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; padding: 20px; color: #080C16; max-width: 650px; margin: 0 auto; }' +
        '.header-img { display: block; max-height: 55px; margin: 0 auto 6px auto; }' +
        '.univ-title { font-family: "Times New Roman", serif; font-size: 14px; font-weight: bold; text-align: center; text-transform: uppercase; letter-spacing: 0.5px; }' +
        '.campuses { font-size: 10px; color: #64748b; text-align: center; font-style: italic; margin-top: 2px; }' +
        '.unit-title { font-size: 11px; font-weight: bold; color: #080C16; text-align: center; text-transform: uppercase; margin-top: 3px; }' +
        '.slip-bar { border-top: 2px solid #080C16; border-bottom: 2.5px solid #F5B82E; padding: 8px 0; margin: 15px 0; text-align: center; }' +
        '.slip-title { font-size: 16px; font-weight: 800; color: #080C16; text-transform: uppercase; letter-spacing: 0.5px; margin: 0; }' +
        '.slip-meta { font-size: 11px; color: #64748b; margin-top: 3px; }' +
        '.box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px; margin-bottom: 15px; font-size: 12px; }' +
        '.grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 8px; }' +
        '.field-label { font-size: 10px; font-weight: 700; text-transform: uppercase; color: #64748b; }' +
        '.field-val { font-size: 13px; font-weight: 700; color: #0f172a; margin-top: 2px; }' +
        '.code-badge { font-family: monospace; font-size: 16px; font-weight: 800; color: #152B52; letter-spacing: 1px; }' +
        '.serial-highlight { font-family: monospace; font-size: 13px; font-weight: 700; background: #eff6ff; color: #080C16; padding: 3px 8px; border-radius: 4px; display: inline-block; border: 1px solid #bfdbfe; }' +
        '.sig-row { display: flex; justify-content: space-between; margin-top: 40px; font-size: 11px; }' +
        '.sig-box { width: 45%; }' +
        '.sig-line { border-bottom: 1px solid #334155; margin-top: 35px; }' +
        '.footer { display: flex; justify-content: space-between; align-items: flex-end; border-top: 1px solid #cbd5e1; padding-top: 8px; margin-top: 30px; font-size: 10px; color: #64748b; }' +
        '</style></head><body>');
    
    win.document.write('<div style="text-align:center;">' +
        '<img src="' + <?= json_encode(BASE_URL) ?> + 'assets/img/logeq-logo.png" class="header-img" alt="LOGEQ Logo">' +
        '<div class="univ-title">University of Science and Technology of Southern Philippines</div>' +
        '<div class="campuses">LOGEQ — Web-Based ICT Equipment Borrowing &amp; Accountability</div>' +
        '<div class="unit-title">USTP Jasaan Campus &bull; Property &amp; Supply Management Unit</div>' +
        '</div>');

    win.document.write('<div class="slip-bar">' +
        '<h1 class="slip-title">Official Equipment Borrowing Slip</h1>' +
        '<div class="slip-meta">Date &amp; Time Printed: <strong>' + printedTime + '</strong></div>' +
        '</div>');

    win.document.write('<div class="box" style="margin-bottom:12px;">' +
        '<div style="font-weight:700; font-size:12px; color:#080C16; text-transform:uppercase; letter-spacing:0.5px; border-bottom:1px dashed #cbd5e1; padding-bottom:4px; margin-bottom:8px;">Borrower Information</div>' +
        '<div class="grid">' +
        '<div><span class="field-label">Borrower Name:</span><div class="field-val">' + borrowerName + '</div></div>' +
        '<div><span class="field-label">School ID &amp; Role:</span><div class="field-val">' + borrowerId + ' (' + borrowerRole + ')</div></div>' +
        '<div><span class="field-label">Department / College:</span><div class="field-val">' + borrowerDept + '</div></div>' +
        '<div><span class="field-label">Contact Phone / Email:</span><div class="field-val">' + borrowerContact + '</div></div>' +
        '</div>' +
        '</div>');

    win.document.write('<div class="box">' +
        '<div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px dashed #cbd5e1; padding-bottom:8px;">' +
        '<div><span class="field-label">Transaction Code:</span><div class="code-badge">' + txCode + '</div></div>' +
        '<div><span class="field-label">Unit Serial Number:</span><div><span class="serial-highlight">' + serial + '</span></div></div>' +
        '</div>' +
        '<div class="grid">' +
        '<div><span class="field-label">Equipment Name:</span><div class="field-val">' + eqName + ' (' + eqCode + ')</div></div>' +
        '<div><span class="field-label">Quantity:</span><div class="field-val">' + qty + ' unit(s)</div></div>' +
        '<div><span class="field-label">Purpose:</span><div class="field-val">' + purpose + '</div></div>' +
        '<div><span class="field-label">Room Destination:</span><div class="field-val" style="color:#152B52; font-weight:700;">' + roomDest + '</div></div>' +
        '<div><span class="field-label">Date &amp; Time Requested:</span><div class="field-val">' + reqDate + '</div></div>' +
        '<div><span class="field-label">Expected Return Deadline:</span><div class="field-val" style="color:#b91c1c;">' + returnDate + '</div></div>' +
        '</div>' +
        '</div>');

    win.document.write('<div style="font-size:11px; color:#475569; line-height:1.5; margin-bottom:20px;">' +
        '<strong>Reminder:</strong> Please present this printed slip together with your validated Campus ID to the Equipment Custodian office upon checkout and return. Ensure the equipment condition is inspected before receiving.' +
        '</div>');

    win.document.write('<div class="sig-row">' +
        '<div class="sig-box"><div class="sig-line"></div><div style="font-weight:bold; margin-top:4px;">Borrower Signature over Printed Name</div><div style="color:#64748b;">Student / Faculty</div></div>' +
        '<div class="sig-box" style="text-align:right;"><div class="sig-line"></div><div style="font-weight:bold; margin-top:4px;">Authorized Releasing Officer</div><div style="color:#64748b;">Property &amp; Supply Unit</div></div>' +
        '</div>');

    win.document.write('<div class="footer">' +
        '<div><div>LOGEQ &bull; USTP Jasaan Campus</div><div>Property &amp; Supply Management Office</div></div>' +
        '<div>Printed via LOGEQ Portal</div>' +
        '</div>');

    win.document.write('<script>window.print();<\/script></body></html>');
    win.document.close();
}

var reqCurrentPage = 1;
var reqPageSize = 10;

function setReqStatusFilter(status, btnEl) {
    activeStatusFilter = status;
    document.querySelectorAll('#reqStatusChips .chip').forEach(function(c) {
        c.classList.remove('active');
    });
    if (btnEl) btnEl.classList.add('active');
    filterRequests(true);
}

function filterRequests(resetPage) {
    if (resetPage) reqCurrentPage = 1;
    var qEl = document.getElementById('reqSearchInput');
    var q = qEl ? qEl.value.toLowerCase().trim() : '';
    var allCards = Array.from(document.querySelectorAll('#requestsListContainer > .req-card'));
    var matched = allCards.filter(function(card) {
        var stGroup = card.getAttribute('data-status-group') || 'all';
        var blob = card.getAttribute('data-search') || '';
        var matchTab = (activeStatusFilter === 'all' || stGroup === activeStatusFilter);
        var matchSearch = (q === '' || blob.indexOf(q) !== -1);
        return matchTab && matchSearch;
    });

    allCards.forEach(function(c) { c.style.display = 'none'; });

    var totalCards = matched.length;
    var totalPages = Math.ceil(totalCards / reqPageSize) || 1;
    if (reqCurrentPage > totalPages) reqCurrentPage = 1;

    var startIndex = (reqCurrentPage - 1) * reqPageSize;
    var endIndex = Math.min(startIndex + reqPageSize, totalCards);

    for (var i = startIndex; i < endIndex; i++) {
        matched[i].style.display = '';
    }

    var emptyEl = document.getElementById('reqEmptyFilterState');
    if (emptyEl) {
        emptyEl.style.display = (totalCards === 0) ? '' : 'none';
    }

    renderReqPagination(totalCards, totalPages);
}

function renderReqPagination(totalCards, totalPages) {
    var pagContainer = document.getElementById('reqPagination');
    var infoEl = document.getElementById('reqPaginationInfo');
    var prevBtn = document.getElementById('reqPrevBtn');
    var nextBtn = document.getElementById('reqNextBtn');
    if (!pagContainer || !infoEl) return;

    pagContainer.style.display = 'flex';
    infoEl.innerText = 'Page ' + reqCurrentPage + ' of ' + totalPages;
    if (prevBtn) prevBtn.disabled = (reqCurrentPage <= 1);
    if (nextBtn) nextBtn.disabled = (reqCurrentPage >= totalPages);
}

function goReqPage(p) {
    reqCurrentPage = p;
    filterRequests(false);
    var head = document.querySelector('.rq-toolbar') || document.querySelector('.page-head');
    if (head) {
        head.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}
document.addEventListener('keydown', function(e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        var inp = document.getElementById('reqSearchInput');
        if (inp) inp.focus();
    }
});
document.addEventListener('DOMContentLoaded', function() {
    filterRequests(true);
    <?php if ($flashMsg): ?>
    if (window.CEMS && typeof CEMS.toast === 'function') {
        CEMS.toast(
            <?= json_encode($flashMsg) ?>,
            <?= json_encode($flashType === 'danger' ? 'error' : 'success') ?>,
            6000,
            <?= json_encode($flashType === 'danger' ? 'Request Error' : 'Request Updated') ?>
        );
    }
    <?php endif; ?>
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
