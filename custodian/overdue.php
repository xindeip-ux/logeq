<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/services/custodian_service.php';
requireRole(['custodian', 'admin']);

$currentUser = currentUser();
$isAdminEditorial = in_array(($currentUser['role'] ?? ''), ['admin', 'custodian'], true);
$pdo = getDBConnection();

$message = $_GET['msg'] ?? '';
$activeView = (($_GET['view'] ?? 'overdue') === 'penalties') ? 'penalties' : 'overdue';

[$postMsg, $error] = handleOverduePenaltyPost($pdo, $currentUser, $activeView);
if ($postMsg !== '') {
    $message = $postMsg;
}

$activeTab = ($isAdminEditorial && $activeView === 'penalties') ? 'penalties' : 'overdue';
if ($isAdminEditorial) {
    $useEditorialShell = true;
    $editorialTopbarTitle = ($activeView === 'penalties') ? 'Penalties' : 'Overdue';
}

require_once __DIR__ . '/../includes/header.php';
extract(getOverduePenaltyData($pdo));
?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pages/overdue.css?v=<?= filemtime(__DIR__ . '/../assets/css/pages/overdue.css') ?>">
  <?php
    $cntOverdueStd = 0;
    $cntOverdueWalkin = 0;
    foreach ($overdue as $ovRow) {
        if (($ovRow['borrow_type'] ?? 'standard') === 'temporary') {
            $cntOverdueWalkin++;
        } else {
            $cntOverdueStd++;
        }
    }
  ?>
  <div class="op-ed-shell">
    <?php if ($activeView === 'overdue'): ?>
      <!-- ADMIN VIEW: OVERDUE -->
      <div class="op-ed-toolbar">
        <div class="op-ed-toolbar-left">
          <div class="op-ed-search">
            <span style="color:#64748B;display:inline-flex;"><?= icon('search', 14) ?></span>
            <input type="text" id="overdueSearchInput" placeholder="Search code, borrower, ID, equipment..." oninput="filterOverdueTable()" onkeydown="if(event.key==='Enter') event.preventDefault();" autocomplete="off">
            <span class="op-ed-kbd">Ctrl K</span>
          </div>
          <select id="overdueTypeSelect" class="op-ed-select" onchange="filterOverdueTable()" aria-label="Filter by borrow type">
            <option value="">All Borrow Types</option>
            <option value="standard">Standard Requests</option>
            <option value="temporary">Temporary / Walk-in</option>
          </select>
        </div>
        <button type="button" class="op-ed-btn-primary" onclick="openAddPenaltyModal()">
          <?= icon('plus', 14) ?>
          <span>Record Violation</span>
        </button>
      </div>

      <div class="op-ed-kpi-strip">
        <div class="op-ed-kpi-mini">
          <span class="lbl">Active Overdue</span>
          <span class="val" id="edOvTotalVal" style="color:#DC2626;"><?= number_format($cntOverdue) ?></span>
        </div>
        <div class="op-ed-kpi-mini">
          <span class="lbl">Standard Requests</span>
          <span class="val" id="edOvStdVal"><?= number_format($cntOverdueStd) ?></span>
        </div>
        <div class="op-ed-kpi-mini">
          <span class="lbl">Walk-in / Temporary</span>
          <span class="val" id="edOvWalkinVal" style="color:#D97706;"><?= number_format($cntOverdueWalkin) ?></span>
        </div>
      </div>

      <?php if (empty($overdue)): ?>
        <div class="op-ed-table-card" id="edOvEmptyState" style="padding:38px 20px; text-align:center;">
          <div style="color:#10B981; margin-bottom:6px;"><?= icon('check', 34) ?></div>
          <div style="font-size:14px; font-weight:700; color:#080C16;">No Active Overdue Equipment</div>
          <div style="font-size:12px; color:#64748B; margin-top:4px;">All currently borrowed equipment is within the expected return schedule.</div>
        </div>
      <?php else: ?>
        <div class="op-ed-table-card" id="edOvTableCard">
          <div style="width:100%; overflow-x:auto;" class="no-visible-scrollbar">
            <table class="op-ed-table">
              <thead>
                <tr>
                  <th>Code</th>
                  <th>Borrower</th>
                  <th>Equipment</th>
                  <th>Due Date</th>
                  <th>Sanction Tier</th>
                  <th style="text-align:right;">Action</th>
                </tr>
              </thead>
              <tbody id="overdueTableBody">
                <?php foreach ($overdue as $r):
                  $bType = $r['borrow_type'] ?? 'standard';
                  $searchStr = strtolower(trim(
                      ($r['request_code'] ?? '') . ' ' . ($r['user_name'] ?? '') . ' ' . ($r['school_id'] ?? '') . ' ' .
                      ($r['user_phone'] ?? '') . ' ' . ($r['user_email'] ?? '') . ' ' . ($r['equipment_name'] ?? '') . ' ' .
                      ($r['eq_code'] ?? '') . ' ' . ($r['room_destination'] ?? '') . ' ' . ($r['purpose'] ?? '')
                  ));
                  $conseq = calculateOverdueConsequence(
                      $r['expected_return_date'],
                      $r['eq_category'] ?? '',
                      $r['eq_restriction'] ?? 'Standard',
                      $bType
                  );
                  $overdueDur = $conseq['duration_label'];
                  $borrowedTs = !empty($r['released_at']) ? $r['released_at'] : ($r['borrow_date'] ?? null);
                  $detailPayload = [
                      'id' => (int)$r['id'],
                      'request_code' => $r['request_code'] ?? '',
                      'borrow_type' => $bType,
                      'user_name' => $r['user_name'] ?? '',
                      'school_id' => $r['school_id'] ?? '',
                      'user_role' => $r['user_role'] ?? 'Borrower',
                      'department' => $r['department'] ?? '—',
                      'user_phone' => $r['user_phone'] ?? '',
                      'user_email' => $r['user_email'] ?? '',
                      'equipment_name' => $r['equipment_name'] ?? '',
                      'eq_code' => $r['eq_code'] ?? '',
                      'eq_category' => $r['eq_category'] ?? 'General',
                      'eq_restriction' => $r['eq_restriction'] ?? 'Standard',
                      'quantity' => (int)($r['quantity'] ?? 1),
                      'released_serial' => $r['released_serial'] ?? '',
                      'room_destination' => $r['room_destination'] ?? '',
                      'purpose' => $r['purpose'] ?? '',
                      'borrow_date_formatted' => !empty($borrowedTs) ? date('M j, Y • h:i A', strtotime($borrowedTs)) : '—',
                      'due_date_formatted' => date('M j, Y • h:i A', strtotime($r['expected_return_date'])),
                      'overdue_duration' => $overdueDur,
                      'sanction_badge' => $conseq['sanction_badge'] ?? 'Violation Notice',
                      'rule_summary' => $conseq['rule_summary'] ?? '',
                      'recommended_action' => $conseq['recommended_action'] ?? 'Warning / First Offense Notice',
                      'return_url' => BASE_URL . 'custodian/borrowing_management.php?tx=' . urlencode($r['request_code']) . '&status=Overdue'
                  ];
                ?>
                  <tr class="overdue-row"
                      data-request-id="<?= (int)$r['id'] ?>"
                      data-type="<?= e($bType) ?>"
                      data-search="<?= htmlspecialchars($searchStr, ENT_QUOTES, 'UTF-8') ?>"
                      onclick='openOverdueDetailsModal(<?= json_encode($detailPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'
                      title="Click row to view complete overdue details">
                    <td>
                      <span style="font-family:'JetBrains Mono',ui-monospace,monospace;font-size:11.5px;font-weight:700;color:#152B52;"><?= e($r['request_code']) ?></span>
                      <?php if ($bType === 'temporary'): ?>
                        <div style="margin-top:2px;"><span class="badge" style="background:#FEF3C7;color:#B45309;font-size:9px;padding:1px 5px;">WALK-IN</span></div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <div style="font-weight:600;color:#080C16;"><?= e($r['user_name']) ?></div>
                      <div style="font-size:11px;color:#64748B;font-family:'JetBrains Mono',ui-monospace,monospace;"><?= e($r['school_id']) ?></div>
                    </td>
                    <td>
                      <div style="font-weight:600;color:#080C16;"><?= e($r['equipment_name']) ?> <span style="font-weight:500;color:#64748B;">x<?= (int)$r['quantity'] ?></span></div>
                      <div style="font-size:11px;color:#64748B;font-family:'JetBrains Mono',ui-monospace,monospace;"><?= e($r['eq_code']) ?></div>
                    </td>
                    <td style="white-space:nowrap;">
                      <div style="font-size:11.5px;font-weight:600;color:#DC2626;"><?= date('M j, h:i A', strtotime($r['expected_return_date'])) ?></div>
                      <div style="margin-top:2px;"><span class="badge" style="background:#FEE2E2;color:#B91C1C;font-size:9.5px;padding:1px 6px;"><?= e($overdueDur) ?></span></div>
                    </td>
                    <td>
                      <span class="badge badge-overdue">Overdue</span>
                      <div style="font-size:11px;font-weight:600;color:#B91C1C;margin-top:2px;"><?= e($conseq['sanction_badge'] ?? 'Violation Notice') ?></div>
                    </td>
                    <td style="text-align:right;white-space:nowrap;" onclick="event.stopPropagation();">
                      <div style="display:inline-flex;align-items:center;gap:5px;justify-content:flex-end;">
                        <form method="post" action="overdue.php?view=overdue" data-no-loading onsubmit="return sendReminderAjax(event, this)" style="display:inline;margin:0;"><?= csrfField() ?>
                          <input type="hidden" name="action" value="send_reminder">
                          <input type="hidden" name="ajax" value="1">
                          <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                          <button type="submit" class="op-ed-icon-btn reminder" title="Send Overdue Reminder" aria-label="Send Reminder">
                            <?= icon('send', 13) ?>
                          </button>
                        </form>
                        <button type="button"
                                class="op-ed-icon-btn dark"
                                onclick='openQuickOverdueReturnModal(<?= json_encode($detailPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'
                                title="Process Return"
                                aria-label="Process Return">
                          <?= icon('check', 13) ?>
                        </button>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
                <tr id="overdueNoMatches" style="display:none;">
                  <td colspan="6" style="text-align:center; padding:28px; color:#64748b;">No overdue items match your search filter.</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div id="overduePagination" class="op-ed-pag-bar" style="display:none;">
            <div id="overduePaginationInfo">Page 1 of 1</div>
            <div class="op-ed-pag-chevrons" id="overduePaginationButtons"></div>
          </div>
        </div>
      <?php endif; ?>

    <?php else: ?>
      <!-- ADMIN VIEW: PENALTIES -->
      <div class="op-ed-toolbar">
        <div class="op-ed-toolbar-left">
          <div class="op-ed-search">
            <span style="color:#64748B;display:inline-flex;"><?= icon('search', 14) ?></span>
            <input type="text" id="penaltySearchInput" placeholder="Search TXN code, borrower, item, remarks..." oninput="filterPenaltyTable()" onkeydown="if(event.key==='Enter') event.preventDefault();" autocomplete="off">
            <span class="op-ed-kbd">Ctrl K</span>
          </div>
          <select id="penaltyStatusSelect" class="op-ed-select" onchange="filterPenaltyTable()" aria-label="Filter by status">
            <option value="">All Penalty Statuses</option>
            <option value="Pending Assessment">Pending Assessment</option>
            <option value="Assessed">Assessed (Unsettled)</option>
            <option value="Settled">Settled (Cleared)</option>
            <option value="No Penalty">No Penalty</option>
          </select>
          <select id="penaltyViolationSelect" class="op-ed-select" onchange="filterPenaltyTable()" aria-label="Filter by violation">
            <option value="">All Violation Types</option>
            <option value="Late Return">Late Return / Overdue</option>
            <option value="Minor Damage">Minor Damage</option>
            <option value="Major Damage">Major Damage</option>
            <option value="Lost">Lost / Missing Item</option>
            <option value="Damage / Loss">Damage / Loss Incident</option>
          </select>
        </div>
        <button type="button" class="op-ed-btn-primary" onclick="openAddPenaltyModal()">
          <?= icon('plus', 14) ?>
          <span>Record Violation</span>
        </button>
      </div>

      <div class="op-ed-kpi-strip">
        <div class="op-ed-kpi-mini">
          <span class="lbl">Total Records</span>
          <span class="val"><?= number_format(count($penalties)) ?></span>
        </div>
        <div class="op-ed-kpi-mini" style="cursor:pointer;" onclick="filterPenaltiesByStatus('Pending Assessment')">
          <span class="lbl">Pending Assessment</span>
          <span class="val" style="color:#D97706;"><?= number_format($cntPendingAssessment) ?></span>
        </div>
        <div class="op-ed-kpi-mini" style="cursor:pointer;" onclick="filterPenaltiesByStatus('Assessed')">
          <span class="lbl">Assessed / Unsettled</span>
          <span class="val" style="color:#B91C1C;"><?= number_format($cntAssessed) ?></span>
        </div>
        <div class="op-ed-kpi-mini" style="cursor:pointer;" onclick="filterPenaltiesByStatus('Settled')">
          <span class="lbl">Settled / Cleared</span>
          <span class="val" style="color:#15803D;"><?= number_format($cntSettled) ?></span>
        </div>
      </div>

      <div class="op-ed-table-card">
        <div style="width:100%; overflow-x:auto;" class="no-visible-scrollbar">
          <table class="op-ed-table">
            <thead>
              <tr>
                <th>Code</th>
                <th>Borrower</th>
                <th>Equipment</th>
                <th>Violation</th>
                <th>Sanction &amp; Status</th>
                <th style="text-align:right;">Action</th>
              </tr>
            </thead>
            <tbody id="penaltyTableBody">
              <?php if (empty($penalties)): ?>
                <tr>
                  <td colspan="6" style="text-align:center; padding:30px 20px; color:#64748b;">
                    No penalty or damage/loss records found. Click <strong>Record Violation</strong> above to log a new violation.
                  </td>
                </tr>
              <?php else: ?>
                <?php foreach ($penalties as $p):
                  $vType = $p['violation_type'] ?? 'Damage / Loss Incident';
                  $pAction = $p['penalty_action'] ?? 'Property Office Assessment';
                  $pStatus = $p['penalty_status'] ?? 'Pending Assessment';
                  $badgeClass = 'penalty-badge-pending';
                  if ($pStatus === 'Assessed') $badgeClass = 'penalty-badge-assessed';
                  elseif ($pStatus === 'Settled') $badgeClass = 'penalty-badge-settled';
                  elseif ($pStatus === 'No Penalty') $badgeClass = 'penalty-badge-none';

                  $pSearch = strtolower(trim(
                      ($p['request_code'] ?? '') . ' ' . ($p['record_code'] ?? '') . ' ' .
                      ($p['user_name'] ?? '') . ' ' . ($p['school_id'] ?? '') . ' ' . ($p['user_phone'] ?? '') . ' ' .
                      ($p['user_email'] ?? '') . ' ' . ($p['equipment_name'] ?? '') . ' ' . ($p['eq_code'] ?? '') . ' ' .
                      ($p['room_destination'] ?? '') . ' ' . $vType . ' ' . $pAction . ' ' .
                      ($p['description'] ?? '') . ' ' . ($p['resolution_notes'] ?? '') . ' ' . $pStatus
                  ));
                ?>
                  <tr class="penalty-row"
                      data-status="<?= e($pStatus) ?>"
                      data-violation="<?= htmlspecialchars(strtolower($vType . ' ' . ($p['description'] ?? '')), ENT_QUOTES, 'UTF-8') ?>"
                      data-search="<?= htmlspecialchars($pSearch, ENT_QUOTES, 'UTF-8') ?>"
                      onclick='handlePenaltyRowClick(event, <?= json_encode($p, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                      title="Click row to view full incident &amp; sanction details">
                    <td>
                      <div style="font-family:'JetBrains Mono',ui-monospace,monospace;font-size:11.5px;font-weight:700;color:#152B52;">
                        <?= e(!empty($p['request_code']) ? $p['request_code'] : $p['record_code']) ?>
                      </div>
                      <div style="font-size:10.5px;color:#64748B;margin-top:1px;"><?= date('M j, Y', strtotime($p['created_at'])) ?></div>
                    </td>
                    <td>
                      <div style="font-weight:600;color:#080C16;"><?= e($p['user_name']) ?></div>
                      <div style="font-size:10.5px;color:#64748B;font-family:'JetBrains Mono',ui-monospace,monospace;"><?= e($p['school_id']) ?> &bull; <?= strtoupper(e($p['user_role'])) ?></div>
                    </td>
                    <td>
                      <div style="font-weight:600;color:#080C16;"><?= e($p['equipment_name']) ?></div>
                      <div style="font-size:10.5px;color:#64748B;font-family:'JetBrains Mono',ui-monospace,monospace;"><?= e($p['eq_code']) ?><?= !empty($p['released_serial']) ? ' &bull; SN: ' . e($p['released_serial']) : '' ?></div>
                    </td>
                    <td>
                      <span class="badge" style="background:#FEF3C7;color:#B45309;font-size:10.5px;font-weight:600;padding:2px 8px;">
                        <?= e($vType) ?>
                      </span>
                    </td>
                    <td>
                      <span class="badge <?= $badgeClass ?>" style="font-size:10.5px;font-weight:600;padding:2px 8px;">
                        <?= e($pStatus) ?>
                      </span>
                      <?php if (!empty($pAction)): ?>
                        <div style="font-size:11px;color:#64748B;margin-top:2px;max-width:210px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?= e($pAction) ?>">
                          <?= e($pAction) ?>
                        </div>
                      <?php endif; ?>
                    </td>
                    <td style="text-align:right;" onclick="event.stopPropagation();">
                      <button type="button" class="op-ed-icon-btn dark" onclick='openManagePenaltyModal(<?= json_encode($p, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Manage / Settle Sanction" aria-label="Manage Sanction">
                        <?= icon('edit', 13) ?>
                      </button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
              <tr id="penaltyNoMatches" style="display:none;">
                <td colspan="6" style="text-align:center; padding:28px; color:#64748b;">No penalty records match your search criteria.</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div id="penaltyPagination" class="op-ed-pag-bar" style="display:none;">
          <div id="penaltyPaginationInfo">Page 1 of 1</div>
          <div class="op-ed-pag-chevrons" id="penaltyPaginationButtons"></div>
        </div>
      </div>
    <?php endif; ?>
  </div>
<?php require __DIR__ . '/modals/overdue_modals.php'; ?>

<script>
window.isAdminEditorial = <?= $isAdminEditorial ? 'true' : 'false' ?>;
</script>
<script src="<?= BASE_URL ?>assets/js/pages/overdue.js?v=<?= filemtime(__DIR__ . '/../assets/js/pages/overdue.js') ?>"></script>
<script>
  document.addEventListener('DOMContentLoaded', function() {
    filterOverdueTable(true);
    filterPenaltyTable(true);
    <?php if (!empty($_GET['add_for'])): ?>
      openAddPenaltyModal(<?= (int)$_GET['add_for'] ?>);
    <?php endif; ?>
    <?php if ($isAdminEditorial && $message): ?>
      if (window.CEMS && typeof window.CEMS.toast === 'function') {
        window.CEMS.toast(<?= json_encode($message) ?>, 'success', 6500);
      }
      if (window.history && window.history.replaceState) {
        var cleanUrl = new URL(window.location.href);
        cleanUrl.searchParams.delete('msg');
        window.history.replaceState({}, document.title, cleanUrl.toString());
      }
    <?php endif; ?>
    <?php if ($isAdminEditorial && $error): ?>
      if (window.CEMS && typeof window.CEMS.toast === 'function') {
        window.CEMS.toast(<?= json_encode($error) ?>, 'error', 7500);
      }
    <?php endif; ?>
  });
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
