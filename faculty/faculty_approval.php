<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
$facUser = requireRole(['faculty']);

$activeTab = 'faculty-approvals';
$useEditorialShell = true;
$editorialTopbarTitle = 'Faculty Approvals';
require_once __DIR__ . '/../includes/header.php';

$pdo = getDBConnection();
$facId = (int)($facUser['id'] ?? 0);
if ($pdo && !$facId && !empty($facUser['school_id'])) {
    $ustmt = $pdo->prepare("SELECT id, full_name FROM users WHERE school_id = ?");
    $ustmt->execute([$facUser['school_id']]);
    $rowU = $ustmt->fetch();
    if ($rowU) {
        $facId = (int)$rowU['id'];
        $facUser['name'] = $rowU['full_name'];
    }
}

$message = '';
$msgType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    requireCsrfToken();
    $reqId = (int)($_POST['request_id'] ?? 0);
    $act = $_POST['action'];
    $defaultRemark = ($act === 'approve') ? 'Endorsed for academic/laboratory use.' : 'Request not endorsed by supervising instructor.';
    $remarks = trim($_POST['faculty_remarks'] ?? '');
    if ($remarks === '') {
        $remarks = $defaultRemark;
    }

    $reqData = null;
    if ($pdo && $reqId > 0) {
        $rStmt = $pdo->prepare("
            SELECT br.*, u.full_name as user_name, e.name as equipment_name 
            FROM borrowing_requests br
            JOIN users u ON br.user_id = u.id
            JOIN equipment e ON br.equipment_id = e.id
            WHERE br.id = ?
        ");
        $rStmt->execute([$reqId]);
        $reqData = $rStmt->fetch();
    }

    $facName = !empty($facUser['name']) ? $facUser['name'] : ($facUser['full_name'] ?? 'Faculty Instructor');

    if ($pdo) {
        if (!$reqData) {
            $message = "Borrowing request not found.";
            $msgType = 'warning';
        } elseif ($facId <= 0) {
            $message = "Unable to verify your faculty account identity.";
            $msgType = 'warning';
        } elseif (($reqData['status'] ?? '') !== 'Faculty Approval' || ($reqData['faculty_approval_status'] ?? '') !== 'Pending') {
            $message = "Request " . $reqData['request_code'] . " is no longer awaiting faculty endorsement (current status: " . ($reqData['status'] ?? 'Unknown') . ").";
            $msgType = 'warning';
        } elseif (!empty($reqData['faculty_id']) && (int)$reqData['faculty_id'] !== $facId) {
            $message = "Access denied: Request " . $reqData['request_code'] . " is assigned to another faculty instructor.";
            $msgType = 'warning';
        } elseif ($act === 'approve') {
            $upd = $pdo->prepare("
                UPDATE borrowing_requests 
                SET faculty_approval_status = 'Approved', 
                    faculty_id = ?, 
                    faculty_remarks = ?, 
                    status = 'Pending', 
                    faculty_approval_date = NOW() 
                WHERE id = ? 
                  AND status = 'Faculty Approval' 
                  AND faculty_approval_status = 'Pending' 
                  AND (faculty_id = ? OR faculty_id IS NULL)
            ");
            $upd->execute([$facId, $remarks, $reqId, $facId]);

            if ($upd->rowCount() > 0) {
                $message = "Request " . $reqData['request_code'] . " endorsed successfully and forwarded to the Property Custodian.";
                $msgType = 'success';

                createNotification(
                    $pdo,
                    (int)$reqData['user_id'],
                    "Request Endorsed: " . $reqData['request_code'],
                    "Your request for " . $reqData['equipment_name'] . " was endorsed by " . $facName . " (" . $remarks . ") and forwarded to the custodian.",
                    'faculty_approved',
                    $reqId
                );
                notifyCustodians(
                    $pdo,
                    "Request Endorsed: " . $reqData['request_code'],
                    $facName . " endorsed request from " . $reqData['user_name'] . " for " . $reqData['equipment_name'] . ". Ready for custodian verification.",
                    'custodian_pending',
                    $reqId
                );
                recordAuditLog(
                    $pdo,
                    $facUser,
                    'approval',
                    'FACULTY_APPROVE',
                    'borrowing_request',
                    $reqId,
                    $reqData['request_code'],
                    'Endorsed ' . $reqData['equipment_name'] . ' for ' . $reqData['user_name'] . ' (' . $remarks . ')'
                );
            } else {
                $message = "Request " . $reqData['request_code'] . " was already processed or reassigned.";
                $msgType = 'warning';
            }
        } elseif ($act === 'reject') {
            $upd = $pdo->prepare("
                UPDATE borrowing_requests 
                SET faculty_approval_status = 'Rejected', 
                    faculty_id = ?, 
                    faculty_remarks = ?, 
                    status = 'Rejected', 
                    faculty_approval_date = NOW() 
                WHERE id = ? 
                  AND status = 'Faculty Approval' 
                  AND faculty_approval_status = 'Pending' 
                  AND (faculty_id = ? OR faculty_id IS NULL)
            ");
            $upd->execute([$facId, $remarks, $reqId, $facId]);

            if ($upd->rowCount() > 0) {
                $message = "Request " . $reqData['request_code'] . " has been marked as Rejected.";
                $msgType = 'warning';

                createNotification(
                    $pdo,
                    (int)$reqData['user_id'],
                    "Request Not Endorsed: " . $reqData['request_code'],
                    "Your request for " . $reqData['equipment_name'] . " was not endorsed by " . $facName . ". Remarks: " . $remarks,
                    'faculty_rejected',
                    $reqId
                );

                // Dispatch rejection email
                notifyBorrowRequestDecision($pdo, $reqId, 'Rejected', $remarks);
                recordAuditLog(
                    $pdo,
                    $facUser,
                    'approval',
                    'FACULTY_REJECT',
                    'borrowing_request',
                    $reqId,
                    $reqData['request_code'],
                    'Declined ' . $reqData['equipment_name'] . ' for ' . $reqData['user_name'] . ' (' . $remarks . ')'
                );
            } else {
                $message = "Request " . $reqData['request_code'] . " was already processed or reassigned.";
                $msgType = 'warning';
            }
        }
    }
}

$pending = [];
$history = [];

if ($pdo) {
    $stmtPend = $pdo->prepare("
        SELECT br.*, 
               u.full_name as user_name, u.school_id, u.department, u.year_level, u.section, u.phone,
               e.name as equipment_name, e.code as equipment_code, e.image_path as equipment_image, e.category as equipment_category,
               uf.full_name as assigned_faculty_name
        FROM borrowing_requests br
        JOIN users u ON br.user_id = u.id
        JOIN equipment e ON br.equipment_id = e.id
        LEFT JOIN users uf ON br.faculty_id = uf.id
        WHERE br.status = 'Faculty Approval'
          AND br.faculty_approval_status = 'Pending'
          AND (br.faculty_id = ? OR br.faculty_id IS NULL)
        ORDER BY br.created_at ASC
    ");
    $stmtPend->execute([$facId]);
    $pending = $stmtPend->fetchAll();

    $stmtHist = $pdo->prepare("
        SELECT br.*, 
               u.full_name as user_name, u.school_id, u.department, u.year_level, u.section, u.phone,
               e.name as equipment_name, e.code as equipment_code, e.image_path as equipment_image, e.category as equipment_category,
               uf.full_name as assigned_faculty_name
        FROM borrowing_requests br
        JOIN users u ON br.user_id = u.id
        JOIN equipment e ON br.equipment_id = e.id
        LEFT JOIN users uf ON br.faculty_id = uf.id
        WHERE br.faculty_approval_status IN ('Approved', 'Rejected')
          AND br.faculty_id = ?
        ORDER BY COALESCE(br.faculty_approval_date, br.created_at) DESC
        LIMIT 100
    ");
    $stmtHist->execute([$facId]);
    $history = $stmtHist->fetchAll();
}

$approvedCount = 0;
$rejectedCount = 0;
foreach ($history as $h) {
    if ($h['faculty_approval_status'] === 'Approved') $approvedCount++;
    if ($h['faculty_approval_status'] === 'Rejected') $rejectedCount++;
}
?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pages/faculty_approval.css?v=<?= filemtime(__DIR__ . '/../assets/css/pages/faculty_approval.css') ?>">

<div class="fa-shell">
  <div class="fa-toolbar">
    <div class="fa-search-wrap">
      <span class="fa-search-icon"><?= icon('search', 15) ?></span>
      <input type="search" id="facSearchInput" class="fa-search-input" placeholder="Search student, ID, equipment, room, or code..." oninput="filterFacCards()">
      <span class="fa-kbd">Ctrl K</span>
    </div>
    <div class="fa-tab-group">
      <button type="button" class="fa-tab-btn active" id="tabBtnPending" onclick="switchFacTab('pending')">
        <?= icon('clock', 14) ?>
        <span>Pending Queue</span>
        <span class="fa-tab-count"><?= count($pending) ?></span>
      </button>
      <button type="button" class="fa-tab-btn" id="tabBtnHistory" onclick="switchFacTab('history')">
        <?= icon('history', 14) ?>
        <span>Reviewed History</span>
        <span class="fa-tab-count"><?= count($history) ?></span>
      </button>
    </div>
  </div>

  <div class="fa-kpi-strip">
    <div class="fa-kpi" style="<?= count($pending) > 0 ? 'border-left:3px solid #D97706;' : '' ?>">
      <div>
        <span class="fa-kpi-label">Pending Endorsements</span>
        <span class="fa-kpi-val" style="color:<?= count($pending) > 0 ? '#B45309' : '#0F172A' ?>;"><?= count($pending) ?></span>
        <span class="fa-kpi-sub">Awaiting instructor action</span>
      </div>
      <div class="fa-kpi-icon" style="<?= count($pending) > 0 ? 'background:#FEF3C7;border-color:#FDE68A;color:#B45309;' : '' ?>"><?= icon('clock', 18) ?></div>
    </div>
    <div class="fa-kpi">
      <div>
        <span class="fa-kpi-label">Endorsed Requests</span>
        <span class="fa-kpi-val" style="color:#16A34A;"><?= $approvedCount ?></span>
        <span class="fa-kpi-sub">Forwarded to Custodian</span>
      </div>
      <div class="fa-kpi-icon" style="background:#DCFCE7;border-color:#BBF7D0;color:#16A34A;"><?= icon('check', 18) ?></div>
    </div>
    <div class="fa-kpi">
      <div>
        <span class="fa-kpi-label">Declined / Rejected</span>
        <span class="fa-kpi-val" style="color:#DC2626;"><?= $rejectedCount ?></span>
        <span class="fa-kpi-sub">Not endorsed</span>
      </div>
      <div class="fa-kpi-icon" style="background:#FEE2E2;border-color:#FECACA;color:#DC2626;"><?= icon('x', 18) ?></div>
    </div>
  </div>

  <!-- TAB 1: PENDING QUEUE -->
  <div id="facTabPending" class="fa-table-card">
    <div class="fa-table-wrap">
      <table class="fa-table">
        <colgroup>
          <col style="width:165px;">
          <col style="width:165px;">
          <col style="width:190px;">
          <col style="width:85px;">
          <col style="width:110px;">
          <col style="width:110px;">
          <col style="width:95px;">
        </colgroup>
        <thead>
          <tr>
            <th>Tx Code</th>
            <th>Student</th>
            <th>Equipment</th>
            <th>Room</th>
            <th>Needed</th>
            <th>Due</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody id="facultyPendingList">
          <?php if (empty($pending)): ?>
            <tr>
              <td colspan="7" class="fa-empty">No pending endorsements. All restricted student equipment requests have been reviewed.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($pending as $r):
              $searchBlob = strtolower($r['request_code'] . ' ' . $r['user_name'] . ' ' . $r['school_id'] . ' ' . $r['equipment_name'] . ' ' . ($r['room_destination'] ?? '') . ' ' . $r['purpose']);
            ?>
              <tr class="pending-fac-card" data-search="<?= e($searchBlob) ?>">
                <td style="white-space:nowrap;">
                  <div class="cell-title cell-mono" style="color:#080C16;"><?= e($r['request_code']) ?></div>
                  <div class="cell-sub"><?= date('M j, h:i A', strtotime($r['created_at'])) ?></div>
                </td>
                <td>
                  <div class="cell-title cell-ellipsis" title="<?= e($r['user_name']) ?>"><?= e($r['user_name']) ?></div>
                  <div class="cell-sub cell-mono"><?= e($r['school_id']) ?></div>
                </td>
                <td>
                  <div class="cell-title cell-ellipsis" title="<?= e($r['equipment_name']) ?>"><?= e($r['equipment_name']) ?></div>
                  <div class="cell-sub cell-mono"><?= e($r['equipment_code']) ?> &bull; Qty <?= (int)$r['quantity'] ?></div>
                </td>
                <td>
                  <div class="cell-title cell-ellipsis"><?= e(!empty($r['room_destination']) ? $r['room_destination'] : '—') ?></div>
                </td>
                <td style="white-space:nowrap;">
                  <div class="cell-title"><?= date('M j, Y', strtotime($r['borrow_date'])) ?></div>
                  <div class="cell-sub cell-mono"><?= date('h:i A', strtotime($r['borrow_date'])) ?></div>
                </td>
                <td style="white-space:nowrap;">
                  <div class="cell-title" style="color:#B45309;"><?= date('M j, Y', strtotime($r['expected_return_date'])) ?></div>
                  <div class="cell-sub cell-mono"><?= date('h:i A', strtotime($r['expected_return_date'])) ?></div>
                </td>
                <td style="text-align:right; white-space:nowrap;">
                  <div class="fa-act-group">
                    <button type="button" class="fa-icon-btn is-approve" title="Endorse Request"
                            onclick='openFacDecisionModal(<?= htmlspecialchars(json_encode($r), ENT_QUOTES, "UTF-8") ?>, "approve")'>
                      <?= icon('check', 14) ?>
                    </button>
                    <button type="button" class="fa-icon-btn is-reject" title="Reject Request"
                            onclick='openFacDecisionModal(<?= htmlspecialchars(json_encode($r), ENT_QUOTES, "UTF-8") ?>, "reject")'>
                      <?= icon('x', 14) ?>
                    </button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="fa-footer-bar">
      <span>Page 1 of 1</span>
      <div class="fa-chevrons">
        <button type="button" class="fa-chev-btn" disabled aria-label="Previous"><?= icon('chevron-left', 14) ?></button>
        <button type="button" class="fa-chev-btn" disabled aria-label="Next"><?= icon('chevron-right', 14) ?></button>
      </div>
    </div>
  </div>

  <!-- TAB 2: REVIEWED HISTORY -->
  <div id="facTabHistory" class="fa-table-card" style="display:none;">
    <div class="fa-table-wrap">
      <table class="fa-table">
        <colgroup>
          <col style="width:165px;">
          <col style="width:155px;">
          <col style="width:170px;">
          <col style="width:80px;">
          <col style="width:105px;">
          <col style="width:105px;">
          <col style="width:105px;">
          <col style="width:160px;">
        </colgroup>
        <thead>
          <tr>
            <th>Tx Code</th>
            <th>Student</th>
            <th>Equipment</th>
            <th>Room</th>
            <th>Needed</th>
            <th>Due</th>
            <th>Decision</th>
            <th>Remarks</th>
          </tr>
        </thead>
        <tbody id="facultyHistoryBody">
          <?php if (empty($history)): ?>
            <tr>
              <td colspan="8" class="fa-empty">No reviewed requests yet.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($history as $h):
              $hBlob = strtolower($h['request_code'] . ' ' . $h['user_name'] . ' ' . $h['school_id'] . ' ' . $h['equipment_name'] . ' ' . ($h['room_destination'] ?? '') . ' ' . ($h['faculty_remarks'] ?? ''));
            ?>
              <tr class="history-fac-row" data-search="<?= e($hBlob) ?>">
                <td style="white-space:nowrap;">
                  <div class="cell-title cell-mono" style="color:#080C16;"><?= e($h['request_code']) ?></div>
                  <div class="cell-sub"><?= !empty($h['faculty_approval_date']) ? date('M j, h:i A', strtotime($h['faculty_approval_date'])) : date('M j, Y', strtotime($h['created_at'])) ?></div>
                </td>
                <td>
                  <div class="cell-title cell-ellipsis" title="<?= e($h['user_name']) ?>"><?= e($h['user_name']) ?></div>
                  <div class="cell-sub cell-mono"><?= e($h['school_id']) ?></div>
                </td>
                <td>
                  <div class="cell-title cell-ellipsis" title="<?= e($h['equipment_name']) ?>"><?= e($h['equipment_name']) ?></div>
                  <div class="cell-sub cell-mono"><?= e($h['equipment_code']) ?> &bull; Qty <?= (int)$h['quantity'] ?></div>
                </td>
                <td>
                  <div class="cell-title cell-ellipsis"><?= e(!empty($h['room_destination']) ? $h['room_destination'] : '—') ?></div>
                </td>
                <td style="white-space:nowrap;">
                  <div class="cell-title"><?= date('M j, Y', strtotime($h['borrow_date'])) ?></div>
                  <div class="cell-sub cell-mono"><?= date('h:i A', strtotime($h['borrow_date'])) ?></div>
                </td>
                <td style="white-space:nowrap;">
                  <div class="cell-title"><?= date('M j, Y', strtotime($h['expected_return_date'])) ?></div>
                  <div class="cell-sub cell-mono"><?= date('h:i A', strtotime($h['expected_return_date'])) ?></div>
                </td>
                <td>
                  <?= statusBadge($h['faculty_approval_status']) ?>
                  <div class="cell-sub">Status: <?= e($h['status']) ?></div>
                </td>
                <td>
                  <div class="cell-sub cell-ellipsis" style="color:#334155;" title="<?= e(!empty($h['faculty_remarks']) ? $h['faculty_remarks'] : '—') ?>">
                    <?= e(!empty($h['faculty_remarks']) ? $h['faculty_remarks'] : '—') ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="fa-footer-bar">
      <span>Page 1 of 1</span>
      <div class="fa-chevrons">
        <button type="button" class="fa-chev-btn" disabled aria-label="Previous"><?= icon('chevron-left', 14) ?></button>
        <button type="button" class="fa-chev-btn" disabled aria-label="Next"><?= icon('chevron-right', 14) ?></button>
      </div>
    </div>
  </div>
</div>

<!-- Faculty Endorse / Reject Modal (Minimal Editorial) -->
<div id="facDecisionModal" class="logeq-modal-backdrop" onclick="if(event.target===this) closeFacDecisionModal();">
  <div class="logeq-modal logeq-modal-md" id="facModalCard">
    <div id="facModalHeader" class="logeq-modal-head">
      <div>
        <h3 id="facModalTitle" class="logeq-modal-title">Endorse Borrowing Request</h3>
        <div id="facModalSub" class="logeq-modal-sub cell-mono"></div>
      </div>
      <button type="button" class="logeq-modal-close" onclick="closeFacDecisionModal()" aria-label="Close"><?= icon('x', 16) ?></button>
    </div>
    <form method="post" action="faculty_approval.php">
      <?= csrfField() ?>
      <input type="hidden" name="request_id" id="facModalReqId" value="">
      <input type="hidden" name="action" id="facModalAction" value="approve">

      <div class="logeq-modal-body">
        <div class="logeq-modal-kv">
          <div>
            <span class="logeq-kv-label">Student Borrower</span>
            <span id="facModalStudent" class="logeq-kv-val"></span>
          </div>
          <div>
            <span class="logeq-kv-label">Room / Location</span>
            <span id="facModalRoom" class="logeq-kv-val"></span>
          </div>
          <div style="grid-column:1 / -1;">
            <span class="logeq-kv-label">Equipment &amp; Qty</span>
            <span id="facModalEquip" class="logeq-kv-val" style="color:#0F1E36;"></span>
          </div>
        </div>

        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label" id="facRemarksLabel" style="font-size:11.5px; font-weight:600; color:#334155; margin-bottom:6px; display:block;">Instructor Remarks / Endorsement Note</label>
          <textarea name="faculty_remarks" id="facModalRemarks" class="form-control" rows="3" placeholder="Enter optional endorsement note or reason for rejection..." style="border-radius:8px; border:1px solid #CBD5E1; font-size:13px;"></textarea>
          <div id="facQuickRemarks" style="display:flex; flex-wrap:wrap; gap:6px; margin-top:8px;"></div>
        </div>
      </div>

      <div class="logeq-modal-foot">
        <button type="button" class="logeq-mbtn" onclick="closeFacDecisionModal()">Cancel</button>
        <button type="submit" id="facModalSubmitBtn" class="logeq-mbtn logeq-mbtn-primary" data-loading-text="Submitting...">Confirm Decision</button>
      </div>
    </form>
  </div>
</div>

<script>
function switchFacTab(tab) {
  document.getElementById('facTabPending').style.display = (tab === 'pending') ? 'block' : 'none';
  document.getElementById('facTabHistory').style.display = (tab === 'history') ? 'block' : 'none';
  document.getElementById('tabBtnPending').classList.toggle('active', tab === 'pending');
  document.getElementById('tabBtnHistory').classList.toggle('active', tab === 'history');
  filterFacCards();
}

function filterFacCards() {
  var q = (document.getElementById('facSearchInput').value || '').toLowerCase().trim();
  document.querySelectorAll('.pending-fac-card').forEach(function(el) {
    var blob = el.getAttribute('data-search') || '';
    el.style.display = (q === '' || blob.indexOf(q) !== -1) ? '' : 'none';
  });
  document.querySelectorAll('.history-fac-row').forEach(function(el) {
    var blob = el.getAttribute('data-search') || '';
    el.style.display = (q === '' || blob.indexOf(q) !== -1) ? '' : 'none';
  });
}

document.addEventListener('keydown', function(e) {
  if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
    e.preventDefault();
    var inp = document.getElementById('facSearchInput');
    if (inp) inp.focus();
  }
});

<?php if ($message): ?>
document.addEventListener('DOMContentLoaded', function() {
  if (window.CEMS && typeof CEMS.toast === 'function') {
    CEMS.toast(
      <?= json_encode($message) ?>,
      <?= json_encode($msgType === 'warning' ? 'warning' : 'success') ?>,
      6000,
      <?= json_encode($msgType === 'warning' ? 'Request Declined' : 'Request Endorsed') ?>
    );
  }
});
<?php endif; ?>

function openFacDecisionModal(req, action) {
  document.getElementById('facModalReqId').value = req.id;
  document.getElementById('facModalAction').value = action;
  document.getElementById('facModalSub').innerText = req.request_code;
  document.getElementById('facModalStudent').innerText = req.user_name + ' (' + req.school_id + ')';
  document.getElementById('facModalEquip').innerText = req.equipment_name + ' (x' + req.quantity + ')';
  document.getElementById('facModalRoom').innerText = req.room_destination || 'Campus Lab / Classroom';

  var cardEl = document.getElementById('facModalCard');
  var subEl = document.getElementById('facModalSub');
  var titleEl = document.getElementById('facModalTitle');
  var submitBtn = document.getElementById('facModalSubmitBtn');
  var remarksInput = document.getElementById('facModalRemarks');
  var quickBox = document.getElementById('facQuickRemarks');

  if (action === 'approve') {
    if (cardEl) cardEl.style.borderTopColor = '#F5B82E';
    if (subEl) subEl.style.color = '#64748B';
    titleEl.innerText = 'Endorse Borrowing Request';
    submitBtn.innerText = 'Confirm Endorsement';
    submitBtn.className = 'logeq-mbtn logeq-mbtn-primary';
    submitBtn.setAttribute('data-loading-text', 'Endorsing...');
    remarksInput.value = 'Endorsed for academic / laboratory activity.';
    var pills = ['Endorsed for academic / laboratory activity.', 'Verified class presentation requirement.', 'Approved under instructor supervision.'];
  } else {
    if (cardEl) cardEl.style.borderTopColor = '#DC2626';
    if (subEl) subEl.style.color = '#DC2626';
    titleEl.innerText = 'Reject Borrowing Request';
    submitBtn.innerText = 'Confirm Rejection';
    submitBtn.className = 'logeq-mbtn logeq-mbtn-danger';
    submitBtn.setAttribute('data-loading-text', 'Rejecting...');
    remarksInput.value = '';
    remarksInput.placeholder = 'Please provide the reason for declining this request...';
    var pills = ['Equipment not required for this class session.', 'Incomplete activity details.', 'Schedule conflict with another laboratory class.'];
  }

  quickBox.innerHTML = pills.map(function(p) {
    return '<button type="button" onclick="document.getElementById(\'facModalRemarks\').value=\'' + p.replace(/'/g, "\\'") + '\'" style="background:#f1f5f9;border:1px solid #cbd5e1;color:#334155;border-radius:999px;padding:3px 9px;font-size:11px;font-weight:600;cursor:pointer;">' + p + '</button>';
  }).join('');

  document.getElementById('facDecisionModal').style.display = 'flex';
}

function closeFacDecisionModal() {
  document.getElementById('facDecisionModal').style.display = 'none';
}

document.getElementById('facDecisionModal').addEventListener('click', function(e) {
  if (e.target === this) closeFacDecisionModal();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
