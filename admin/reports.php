<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/services/reports_service.php';
$currentUser = requireRole(['admin', 'custodian']);

$isAdminEditorial = in_array(($currentUser['role'] ?? ''), ['admin', 'custodian'], true);
$activeTab = 'reports';
$pdo = getDBConnection();

extract(buildReportsContext($pdo, $currentUser, $isAdminEditorial));

if ($isAdminEditorial) {
    $useEditorialShell = true;
    $editorialTopbarTitle = 'Reports';
}
require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pages/reports.css?v=<?= filemtime(__DIR__ . '/../assets/css/pages/reports.css') ?>">
  <!-- Editorial Filter Card (Print & Export Only) -->
  <form method="GET" action="reports.php" class="rep-ed-filter-card no-print">
    <input type="hidden" name="per_page" value="<?= (int)$perPage ?>">

    <div class="rep-ed-field type-field">
      <label class="rep-ed-field-lbl" for="repTypeSelect">Report type</label>
      <select id="repTypeSelect" name="type" class="rep-ed-select type-main" onchange="this.form.submit()">
        <option value="all" <?= $type === 'all' ? 'selected' : '' ?>>All Report Types</option>
        <option value="borrowing" <?= $type === 'borrowing' ? 'selected' : '' ?>>Borrowing Transactions</option>
        <option value="inventory" <?= $type === 'inventory' ? 'selected' : '' ?>>Equipment Inventory</option>
        <option value="overdue" <?= $type === 'overdue' ? 'selected' : '' ?>>Overdue Equipment</option>
        <option value="usage" <?= $type === 'usage' ? 'selected' : '' ?>>Equipment Utilization</option>
        <option value="damage" <?= $type === 'damage' ? 'selected' : '' ?>>Damage / Loss Incidents</option>
        <option value="user_history" <?= $type === 'user_history' ? 'selected' : '' ?>>User Borrowing Audit</option>
      </select>
    </div>

    <div class="rep-ed-field date-field">
      <label class="rep-ed-field-lbl" for="repStartDate">From date</label>
      <input id="repStartDate" type="date" name="start_date" class="rep-ed-date" value="<?= e($startDate) ?>" onchange="this.form.submit()">
    </div>

    <div class="rep-ed-field date-field">
      <label class="rep-ed-field-lbl" for="repEndDate">To date</label>
      <input id="repEndDate" type="date" name="end_date" class="rep-ed-date" value="<?= e($endDate) ?>" onchange="this.form.submit()">
    </div>

    <?php if ($type === 'borrowing' || $type === 'all'): ?>
      <div class="rep-ed-field">
        <label class="rep-ed-field-lbl" for="repStatusSelect">Status</label>
        <select id="repStatusSelect" name="status" class="rep-ed-select" onchange="this.form.submit()">
          <option value="">All statuses</option>
          <option value="Pending" <?= $status === 'Pending' ? 'selected' : '' ?>>Pending</option>
          <option value="Faculty Approval" <?= $status === 'Faculty Approval' ? 'selected' : '' ?>>Faculty Approval</option>
          <option value="Approved" <?= $status === 'Approved' ? 'selected' : '' ?>>Approved</option>
          <option value="Borrowed" <?= $status === 'Borrowed' ? 'selected' : '' ?>>Borrowed</option>
          <option value="Returned" <?= $status === 'Returned' ? 'selected' : '' ?>>Returned</option>
          <option value="Overdue" <?= $status === 'Overdue' ? 'selected' : '' ?>>Overdue</option>
          <option value="Rejected" <?= $status === 'Rejected' ? 'selected' : '' ?>>Rejected</option>
          <option value="Cancelled" <?= $status === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
        </select>
      </div>

      <div class="rep-ed-field">
        <label class="rep-ed-field-lbl" for="repBorrowTypeSelect">Borrow type</label>
        <select id="repBorrowTypeSelect" name="borrow_type" class="rep-ed-select" onchange="this.form.submit()">
          <option value="">All types</option>
          <option value="standard" <?= $borrowType === 'standard' ? 'selected' : '' ?>>Standard Online</option>
          <option value="temporary" <?= $borrowType === 'temporary' ? 'selected' : '' ?>>Walk-in / Temporary</option>
        </select>
      </div>
    <?php endif; ?>

    <?php if ($type === 'inventory' || $type === 'all'): ?>
      <div class="rep-ed-field">
        <label class="rep-ed-field-lbl" for="repConditionSelect">Condition</label>
        <select id="repConditionSelect" name="condition" class="rep-ed-select" onchange="this.form.submit()">
          <option value="">All conditions</option>
          <option value="Good" <?= $condition === 'Good' ? 'selected' : '' ?>>Good</option>
          <option value="Fair" <?= $condition === 'Fair' ? 'selected' : '' ?>>Fair</option>
          <option value="Needs Repair" <?= $condition === 'Needs Repair' ? 'selected' : '' ?>>Needs Repair</option>
          <option value="Damaged" <?= $condition === 'Damaged' ? 'selected' : '' ?>>Damaged</option>
          <option value="Lost" <?= $condition === 'Lost' ? 'selected' : '' ?>>Lost</option>
        </select>
      </div>
    <?php endif; ?>

    <?php if ($type === 'inventory' || $type === 'borrowing' || $type === 'usage' || $type === 'all'): ?>
      <div class="rep-ed-field">
        <label class="rep-ed-field-lbl" for="repCategorySelect">Category</label>
        <select id="repCategorySelect" name="category" class="rep-ed-select" onchange="this.form.submit()">
          <option value="">All categories</option>
          <?php foreach ($allCategories as $cat): ?>
            <option value="<?= e($cat) ?>" <?= $category === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>

    <?php if ($type === 'user_history' || $type === 'overdue' || $type === 'damage'): ?>
      <div class="rep-ed-field">
        <label class="rep-ed-field-lbl" for="repRoleSelect">Role</label>
        <select id="repRoleSelect" name="role" class="rep-ed-select" onchange="this.form.submit()">
          <option value="">All roles</option>
          <option value="student" <?= $roleFilter === 'student' ? 'selected' : '' ?>>Student</option>
          <option value="faculty" <?= $roleFilter === 'faculty' ? 'selected' : '' ?>>Faculty</option>
          <option value="custodian" <?= $roleFilter === 'custodian' ? 'selected' : '' ?>>Custodian</option>
          <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
        </select>
      </div>
    <?php endif; ?>

    <div class="rep-ed-actions">
      <button type="button" class="rep-ed-btn-primary" onclick="triggerPrint()">
        <?= icon('printer', 14) ?> Print
      </button>
    </div>
  </form>

  <!-- Minimal KPI Summary Strip -->
  <?php if (!empty($edKpis)): ?>
    <div class="rep-ed-kpi-strip no-print">
      <?php foreach ($edKpis as $kpi): ?>
        <div class="rep-ed-kpi-card">
          <span class="lbl"><?= e($kpi['label']) ?></span>
          <span class="val" style="color:<?= e($kpi['color']) ?>;"><?= e($kpi['value']) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

<div class="<?= $isAdminEditorial ? 'rep-ed-card' : 'card report-card-container' ?>" id="printableArea" style="padding:0;">

  <!-- Official USTP Letterhead Header (Print Only) -->
  <div class="print-header" style="padding:20px 24px 0 24px;">
      <div style="text-align:center; margin-bottom:8px;">
          <img src="<?= BASE_URL ?>assets/img/ustp_header_logo.png" alt="USTP Header Logos" style="height:65px; max-width:100%; object-fit:contain; display:inline-block;">
      </div>

      <div style="text-align:center; margin-bottom:12px;">
          <div style="font-family:'Times New Roman', Georgia, serif; font-size:15px; font-weight:bold; letter-spacing:0.8px; color:#0f172a; text-transform:uppercase;">
              University of Science and Technology of Southern Philippines
          </div>
          <div style="font-size:10.5px; color:#475569; margin-top:2px; font-style:italic;">
              Alubijid | Balubal | Cagayan de Oro | Claveria | Jasaan | Oroquieta | Panaon | Villanueva
          </div>
          <div style="font-size:12px; font-weight:700; color:#122746; margin-top:5px; text-transform:uppercase; letter-spacing:0.5px;">
              Jasaan Campus &bull; Property &amp; Supply Management Unit
          </div>
      </div>

      <div style="border-top:2px solid #122746; border-bottom:1px solid #cbd5e1; padding:10px 0; margin-bottom:18px; text-align:center;">
          <h2 style="margin:0; font-size:17px; font-weight:800; color:#122746; text-transform:uppercase; letter-spacing:0.5px;">
              <?php
                if ($type === 'all') echo 'Comprehensive Master Equipment & Circulation Report (All Types)';
                elseif ($type === 'inventory') echo 'Equipment Inventory & Stock Report';
                elseif ($type === 'borrowing') echo 'Official Borrowing Transactions Report';
                elseif ($type === 'overdue') echo 'Overdue Equipment & Accountability Report';
                elseif ($type === 'usage') echo 'Equipment Utilization & Frequency Report';
                elseif ($type === 'damage') echo 'Damage and Loss Incident Report';
                elseif ($type === 'user_history') echo 'User Borrowing & Compliance Audit Log';
              ?>
          </h2>
          <div style="margin:5px 0 0; font-size:11.5px; color:#475569;">
              Date &amp; Time Printed: <strong class="dynamic-print-time"><?= date('F j, Y g:i:s A') ?></strong>
              <?php if ($startDate || $endDate): ?>
                &nbsp;|&nbsp; Coverage Period: <strong><?= $startDate ? date('M j, Y', strtotime($startDate)) : 'Beginning' ?></strong> to <strong><?= $endDate ? date('M j, Y', strtotime($endDate)) : 'Present' ?></strong>
              <?php endif; ?>
              <?php if ($type === 'all'): ?>
                &nbsp;|&nbsp; Report Scope: <strong>Consolidated Master Operations (All Types)</strong>
                &nbsp;|&nbsp; Total Records: <strong><?= count($allBorrowing) ?> Borrows &bull; <?= count($allOverdue) ?> Overdue &bull; <?= count($allDamage) ?> Incidents &bull; <?= count($allInventory) ?> Inventory Items</strong>
              <?php else: ?>
                <?php if ($status): ?>&nbsp;|&nbsp; Status Filter: <strong><?= e($status) ?></strong><?php endif; ?>
                <?php if ($borrowType): ?>&nbsp;|&nbsp; Borrow Type: <strong><?= $borrowType === 'temporary' ? 'Walk-in' : 'Standard' ?></strong><?php endif; ?>
                <?php if ($roleFilter): ?>&nbsp;|&nbsp; Role: <strong><?= e(ucfirst($roleFilter)) ?></strong><?php endif; ?>
                &nbsp;|&nbsp; Total Records: <strong><?= count($results) ?></strong>
              <?php endif; ?>
          </div>
      </div>
  </div>

  <?php
    $tblClass = $isAdminEditorial ? 'rep-ed-table' : 'data-table';
    $wrapClass = $isAdminEditorial ? 'no-visible-scrollbar' : 'table-wrap';

    if (!function_exists('renderReportTable')):
    function renderReportTable($kind, $rows, $offset, $perPage, $tblClass, $wrapClass, $emptyText) {
        $colSpecs = [
            'borrowing'    => [['Tx Code','13%'], ['Requested','15%'], ['Borrower','17%'], ['Equipment','17%'], ['Room','8%'], ['Type','8%'], ['Due Date','13%'], ['Status','9%']],
            'overdue'      => [['Tx Code','14%'], ['Borrower','19%'], ['Contact','15%'], ['Equipment','18%'], ['Requested','13%'], ['Due Deadline','12%'], ['Status','9%']],
            'damage'       => [['Tx Code','14%'], ['Equipment','19%'], ['Borrower','19%'], ['Condition','13%'], ['Return Date','15%'], ['Remarks','20%']],
            'inventory'    => [['Code','13%'], ['Equipment','25%'], ['Category','19%'], ['Location','14%'], ['Condition','14%'], ['Stock','15%']],
            'usage'        => [['Code','18%'], ['Equipment','40%'], ['Category','24%'], ['Total Borrows','18%']],
            'user_history' => [['School ID','16%'], ['Borrower','34%'], ['Role','16%'], ['Total Borrows','17%'], ['Overdue','17%']],
        ];
        $cols = $colSpecs[$kind] ?? [];
        $colCount = count($cols);
        ?>
        <div class="<?= $wrapClass ?>" style="width:100%; overflow-x:auto;">
          <table class="<?= $tblClass ?>" style="width:100%;">
            <colgroup>
              <?php foreach ($cols as $c): ?>
                <col style="width:<?= $c[1] ?>;">
              <?php endforeach; ?>
            </colgroup>
            <thead>
              <tr>
                <?php foreach ($cols as $c): ?>
                  <th><?= $c[0] ?></th>
                <?php endforeach; ?>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $idx => $r):
                  $hideRow = ($idx < $offset || $idx >= ($offset + $perPage));
              ?>
                <tr class="<?= $hideRow ? 'print-only-row' : '' ?>">
                  <?php if ($kind === 'borrowing'): ?>
                    <td class="rep-cell-mono" style="font-weight:600; color:#0F1E36;"><?= e($r['request_code']) ?></td>
                    <td style="font-size:12px; color:#334155;"><?= date('M j, Y, g:i A', strtotime($r['created_at'])) ?></td>
                    <td>
                      <div class="rep-cell-title"><?= e($r['user_name']) ?></div>
                      <div class="rep-cell-sub rep-cell-mono"><?= e($r['school_id']) ?></div>
                    </td>
                    <td>
                      <div class="rep-cell-title"><?= e($r['equipment_name']) ?></div>
                      <div class="rep-cell-sub rep-cell-mono"><?= e($r['eq_code']) ?> &bull; Qty <?= (int)$r['quantity'] ?></div>
                    </td>
                    <td style="font-size:12px; color:#334155;"><?= e(!empty($r['room_destination']) ? $r['room_destination'] : '—') ?></td>
                    <td style="font-size:12px; color:#334155;"><?= (($r['borrow_type'] ?? '') === 'temporary') ? 'Walk-in' : 'Standard' ?></td>
                    <td style="font-size:12px; color:#334155;"><?= !empty($r['expected_return_date']) ? date('M j, g:i A', strtotime($r['expected_return_date'])) : '—' ?></td>
                    <td><?= statusBadge($r['status']) ?></td>

                  <?php elseif ($kind === 'overdue'): ?>
                    <td class="rep-cell-mono" style="font-weight:600; color:#0F1E36;"><?= e($r['request_code']) ?></td>
                    <td>
                      <div class="rep-cell-title"><?= e($r['user_name']) ?></div>
                      <div class="rep-cell-sub rep-cell-mono"><?= e($r['school_id']) ?></div>
                    </td>
                    <td class="rep-cell-mono" style="font-size:11.5px; color:#334155;">
                      <?= e(!empty($r['user_phone']) ? $r['user_phone'] : (!empty($r['user_email']) ? $r['user_email'] : '—')) ?>
                    </td>
                    <td>
                      <div class="rep-cell-title"><?= e($r['equipment_name']) ?></div>
                      <div class="rep-cell-sub rep-cell-mono"><?= e($r['eq_code']) ?></div>
                    </td>
                    <td style="font-size:12px; color:#334155;"><?= date('M j, Y, g:i A', strtotime($r['created_at'])) ?></td>
                    <td style="font-size:12px; color:#DC2626; font-weight:600;"><?= !empty($r['expected_return_date']) ? date('M j, Y, g:i A', strtotime($r['expected_return_date'])) : '—' ?></td>
                    <td><?= statusBadge($r['status']) ?></td>

                  <?php elseif ($kind === 'damage'): ?>
                    <td class="rep-cell-mono" style="font-weight:600; color:#0F1E36;"><?= e($r['request_code']) ?></td>
                    <td>
                      <div class="rep-cell-title"><?= e($r['equipment_name']) ?></div>
                      <div class="rep-cell-sub rep-cell-mono"><?= e($r['eq_code']) ?></div>
                    </td>
                    <td>
                      <div class="rep-cell-title"><?= e($r['user_name']) ?></div>
                      <div class="rep-cell-sub rep-cell-mono"><?= e($r['school_id']) ?></div>
                    </td>
                    <td style="color:#DC2626; font-weight:600;"><?= e($r['condition_after']) ?></td>
                    <td style="font-size:12px; color:#334155;"><?= !empty($r['actual_return_date']) ? date('M j, Y, g:i A', strtotime($r['actual_return_date'])) : date('M j, Y, g:i A', strtotime($r['created_at'])) ?></td>
                    <td style="font-size:12px; color:#475569;"><?= e($r['damage_description'] ?: '—') ?></td>

                  <?php elseif ($kind === 'inventory'): ?>
                    <td class="rep-cell-mono" style="font-weight:600; color:#0F1E36;"><?= e($r['code']) ?></td>
                    <td class="rep-cell-title"><?= e($r['name']) ?></td>
                    <td style="font-size:12px; color:#334155;"><?= e($r['category']) ?></td>
                    <td style="font-size:12px; color:#334155;"><?= e(!empty($r['location']) ? $r['location'] : '—') ?></td>
                    <td style="font-size:12px; color:#334155;"><?= e($r['condition_status']) ?></td>
                    <td class="rep-cell-mono" style="font-weight:600; color:#080C16;"><?= (int)$r['available_quantity'] ?> / <?= (int)$r['total_quantity'] ?></td>

                  <?php elseif ($kind === 'usage'): ?>
                    <td class="rep-cell-mono" style="font-weight:600; color:#0F1E36;"><?= e($r['code']) ?></td>
                    <td class="rep-cell-title"><?= e($r['name']) ?></td>
                    <td style="font-size:12px; color:#334155;"><?= e($r['category']) ?></td>
                    <td class="rep-cell-mono" style="font-weight:700; color:#080C16;"><?= (int)$r['total_borrows'] ?></td>

                  <?php elseif ($kind === 'user_history'): ?>
                    <td class="rep-cell-mono" style="font-weight:600; color:#0F1E36;"><?= e($r['school_id']) ?></td>
                    <td>
                      <div class="rep-cell-title"><?= e($r['full_name']) ?></div>
                      <?php $uContact = !empty($r['user_email']) ? $r['user_email'] : ($r['user_phone'] ?? ''); ?>
                      <?php if ($uContact !== ''): ?>
                        <div class="rep-cell-sub"><?= e($uContact) ?></div>
                      <?php endif; ?>
                    </td>
                    <td style="font-size:12px; color:#334155;"><?= e(ucfirst($r['role'])) ?></td>
                    <td class="rep-cell-mono" style="font-weight:600;"><?= (int)$r['total_borrows'] ?></td>
                    <td class="rep-cell-mono" style="<?= $r['overdue_count'] > 0 ? 'color:#DC2626;font-weight:700;' : '' ?>"><?= (int)$r['overdue_count'] ?></td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
              <?php if (empty($rows)): ?>
                <tr><td colspan="<?= $colCount ?>" style="text-align:center; padding:26px; color:#64748B;"><?= e($emptyText) ?></td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
        <?php
    }
    endif;
  ?>

  <?php if ($type === 'all'): ?>
      <div style="<?= $isAdminEditorial ? '' : 'padding: 18px 20px;' ?>">
      <!-- PART 1: BORROWING TRANSACTIONS -->
      <div class="report-section" style="<?= $isAdminEditorial ? '' : 'margin-bottom:32px;' ?>">
          <?php if ($isAdminEditorial): ?>
            <div class="rep-ed-sec-head first">
              <span class="rep-ed-sec-title">1. Borrowing Transactions</span>
              <span class="rep-ed-sec-count"><?= count($allBorrowing) ?></span>
            </div>
          <?php else: ?>
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #122746; padding-bottom:6px; margin-bottom:10px;">
                <h3 style="margin:0; font-size:14px; font-weight:800; color:#122746; text-transform:uppercase; letter-spacing:0.5px;">1. Official Borrowing Transactions &amp; Circulation Log</h3>
                <span style="font-size:11px; font-weight:700; background:#e0f2fe; color:#0369a1; padding:2px 8px; border-radius:4px;">Total: <?= count($allBorrowing) ?></span>
            </div>
          <?php endif; ?>
          <?php renderReportTable('borrowing', $allBorrowing, $offset, $perPage, $tblClass, $wrapClass, 'No borrowing records found for this period.'); ?>
      </div>

      <!-- PART 2: OVERDUE EQUIPMENT -->
      <div class="report-section" style="<?= $isAdminEditorial ? '' : 'margin-bottom:32px;' ?>">
          <?php if ($isAdminEditorial): ?>
            <div class="rep-ed-sec-head">
              <span class="rep-ed-sec-title" style="color:#B91C1C;">2. Overdue Equipment</span>
              <span class="rep-ed-sec-count" style="color:#B91C1C; border-color:#FECACA; background:#FEF2F2;"><?= count($allOverdue) ?></span>
            </div>
          <?php else: ?>
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #dc2626; padding-bottom:6px; margin-bottom:10px;">
                <h3 style="margin:0; font-size:14px; font-weight:800; color:#dc2626; text-transform:uppercase; letter-spacing:0.5px;">2. Overdue Equipment &amp; Accountability</h3>
                <span style="font-size:11px; font-weight:700; background:#fee2e2; color:#b91c1c; padding:2px 8px; border-radius:4px;">Total: <?= count($allOverdue) ?></span>
            </div>
          <?php endif; ?>
          <?php renderReportTable('overdue', $allOverdue, $offset, $perPage, $tblClass, $wrapClass, 'No overdue equipment for this filter.'); ?>
      </div>

      <!-- PART 3: DAMAGE & LOSS INCIDENTS -->
      <div class="report-section" style="<?= $isAdminEditorial ? '' : 'margin-bottom:32px;' ?>">
          <?php if ($isAdminEditorial): ?>
            <div class="rep-ed-sec-head">
              <span class="rep-ed-sec-title" style="color:#B45309;">3. Damage &amp; Loss Incidents</span>
              <span class="rep-ed-sec-count" style="color:#B45309; border-color:#FDE68A; background:#FFFBEB;"><?= count($allDamage) ?></span>
            </div>
          <?php else: ?>
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #b45309; padding-bottom:6px; margin-bottom:10px;">
                <h3 style="margin:0; font-size:14px; font-weight:800; color:#b45309; text-transform:uppercase; letter-spacing:0.5px;">3. Damage &amp; Loss Incident Reports</h3>
                <span style="font-size:11px; font-weight:700; background:#fef3c7; color:#92400e; padding:2px 8px; border-radius:4px;">Total: <?= count($allDamage) ?></span>
            </div>
          <?php endif; ?>
          <?php renderReportTable('damage', $allDamage, $offset, $perPage, $tblClass, $wrapClass, 'No damaged or lost equipment recorded.'); ?>
      </div>

      <!-- PART 4: EQUIPMENT INVENTORY & STOCK -->
      <div class="report-section" style="<?= $isAdminEditorial ? '' : 'margin-bottom:32px;' ?>">
          <?php if ($isAdminEditorial): ?>
            <div class="rep-ed-sec-head">
              <span class="rep-ed-sec-title">4. Equipment Inventory</span>
              <span class="rep-ed-sec-count"><?= count($allInventory) ?></span>
            </div>
          <?php else: ?>
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #122746; padding-bottom:6px; margin-bottom:10px;">
                <h3 style="margin:0; font-size:14px; font-weight:800; color:#122746; text-transform:uppercase; letter-spacing:0.5px;">4. Equipment Inventory &amp; Stock Status</h3>
                <span style="font-size:11px; font-weight:700; background:#f1f5f9; color:#475569; padding:2px 8px; border-radius:4px;">Total: <?= count($allInventory) ?></span>
            </div>
          <?php endif; ?>
          <?php renderReportTable('inventory', $allInventory, $offset, $perPage, $tblClass, $wrapClass, 'No equipment items found.'); ?>
      </div>

      <!-- PART 5: UTILIZATION FREQUENCY -->
      <div class="report-section" style="margin-bottom:0;">
          <?php if ($isAdminEditorial): ?>
            <div class="rep-ed-sec-head">
              <span class="rep-ed-sec-title">5. Equipment Utilization</span>
              <span class="rep-ed-sec-count"><?= count($allUsage) ?></span>
            </div>
          <?php else: ?>
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #122746; padding-bottom:6px; margin-bottom:10px;">
                <h3 style="margin:0; font-size:14px; font-weight:800; color:#122746; text-transform:uppercase; letter-spacing:0.5px;">5. Equipment Utilization &amp; Demand</h3>
                <span style="font-size:11px; font-weight:700; background:#f1f5f9; color:#475569; padding:2px 8px; border-radius:4px;">Total: <?= count($allUsage) ?></span>
            </div>
          <?php endif; ?>
          <?php renderReportTable('usage', $allUsage, $offset, $perPage, $tblClass, $wrapClass, 'No utilization data found.'); ?>
      </div>
      </div>

  <?php else: ?>
      <!-- SINGLE REPORT TABLE DISPLAY -->
      <?php renderReportTable($type, $results, $offset, $perPage, $tblClass, $wrapClass, 'No records found for this report filter.'); ?>
  <?php endif; ?>

  <!-- Interactive Pagination Bar (Screen Only, Print still prints all records) -->
  <?php
    $displayCount = ($type === 'all') ? $maxSectionCount : $totalRecords;
    $startItem = $displayCount > 0 ? ($offset + 1) : 0;
    $endItem = min($displayCount, $offset + $perPage);
  ?>
  <?php if ($isAdminEditorial): ?>
    <div class="rep-ed-pag-bar no-print">
      <div>Page <?= $page ?> of <?= $totalPages ?><?= ($type === 'all') ? ' · per section' : '' ?></div>
      <div class="rep-ed-pag-chevrons">
        <a href="<?= e(buildReportUrl(max(1, $page - 1))) ?>" class="rep-ed-chev-btn <?= $page <= 1 ? 'disabled' : '' ?>" title="Previous Page" aria-label="Previous Page">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
        </a>
        <a href="<?= e(buildReportUrl(min($totalPages, $page + 1))) ?>" class="rep-ed-chev-btn <?= $page >= $totalPages ? 'disabled' : '' ?>" title="Next Page" aria-label="Next Page">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
        </a>
      </div>
    </div>
  <?php else: ?>
    <div class="pagination-bar no-print">
        <div style="display:flex; align-items:center; gap:14px; flex-wrap:wrap;">
            <span>
                Showing <strong style="color:#0f172a;"><?= $startItem ?></strong> to <strong style="color:#0f172a;"><?= $endItem ?></strong> of <strong style="color:#0f172a;"><?= $displayCount ?></strong> records
                <?php if ($type === 'all'): ?><span style="color:#64748b; font-size:11.5px;">(per report section)</span><?php endif; ?>
            </span>
            <div style="display:inline-flex; align-items:center; gap:6px;">
                <label style="font-size:12px; color:#64748b; font-weight:600;">Rows:</label>
                <select onchange="window.location.href=this.value" style="height:30px; padding:0 8px; border-radius:6px; border:1px solid #cbd5e1; background:#fff; font-size:12px; font-weight:600; color:#0f172a; cursor:pointer;">
                    <?php foreach ([8, 15, 25, 50] as $sizeOpt): ?>
                        <option value="<?= e(buildReportUrl(1, $sizeOpt)) ?>" <?= $perPage === $sizeOpt ? 'selected' : '' ?>><?= $sizeOpt ?> / page</option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="pagination-controls">
            <a href="<?= e(buildReportUrl(max(1, $page - 1))) ?>" class="page-btn <?= $page <= 1 ? 'disabled' : '' ?>">
                &laquo; Prev
            </a>
            <?php
              $startPage = max(1, $page - 2);
              $endPage = min($totalPages, $page + 2);
              if ($startPage > 1) {
                  echo '<a href="' . e(buildReportUrl(1)) . '" class="page-btn">1</a>';
                  if ($startPage > 2) {
                      echo '<span style="color:#94a3b8; padding:0 4px;">&hellip;</span>';
                  }
              }
              for ($pNum = $startPage; $pNum <= $endPage; $pNum++):
            ?>
                <a href="<?= e(buildReportUrl($pNum)) ?>" class="page-btn <?= $pNum === $page ? 'active' : '' ?>">
                    <?= $pNum ?>
                </a>
            <?php endfor;
              if ($endPage < $totalPages) {
                  if ($endPage < $totalPages - 1) {
                      echo '<span style="color:#94a3b8; padding:0 4px;">&hellip;</span>';
                  }
                  echo '<a href="' . e(buildReportUrl($totalPages)) . '" class="page-btn">' . $totalPages . '</a>';
              }
            ?>
            <a href="<?= e(buildReportUrl(min($totalPages, $page + 1))) ?>" class="page-btn <?= $page >= $totalPages ? 'disabled' : '' ?>">
                Next &raquo;
            </a>
        </div>
    </div>
  <?php endif; ?>

  <!-- Signatures Section -->
  <div class="print-signature">
      <div style="width: 42%;">
          <div style="color:#64748b; font-size:12px; margin-bottom:40px;">Prepared by:</div>
          <div style="font-weight:700; font-size:14px; color:#122746; border-bottom:1px solid #334155; display:inline-block; padding-bottom:2px; min-width:220px;"><?= e($custodianName) ?></div>
          <div style="font-size:12px; color:#475569; margin-top:4px;">Property &amp; Supply Custodian</div>
          <div style="font-size:11px; color:#64748b;">USTP Jasaan Campus</div>
      </div>
      <div style="width: 42%; text-align:right;">
          <div style="color:#64748b; font-size:12px; margin-bottom:40px;">Attested by:</div>
          <div style="font-weight:700; font-size:14px; color:#122746; border-bottom:1px solid #334155; display:inline-block; padding-bottom:2px; min-width:220px;"><?= e($adminName) ?></div>
          <div style="font-size:12px; color:#475569; margin-top:4px;">Campus Administrator / Head of Office</div>
          <div style="font-size:11px; color:#64748b;">USTP Jasaan Campus</div>
      </div>
  </div>

  <!-- Official Letterhead Footer with Address and SOCOTEC ISO 9001 -->
  <div class="print-footer">
      <div style="display:flex; justify-content:space-between; align-items:flex-end; border-top:1px solid #cbd5e1; padding-top:10px; margin-top:35px; font-size:11px; color:#475569;">
          <div>
              <div style="font-weight:500;">C.M. Recto Avenue, Lapasan, Cagayan de Oro City 9000 Philippines</div>
              <div style="margin-top:2px;">Tel Nos. +63 (88) 856 1738; Telefax +63 (88) 856 4696 | <span style="color:#122746;">http://www.ustp.edu.ph</span></div>
          </div>
          <div style="display:flex; align-items:center; gap:8px;">
              <img src="<?= BASE_URL ?>assets/img/socotec_logo.jpg" alt="SOCOTEC ISO 9001" style="height:44px; object-fit:contain; border:1px solid #94a3b8; padding:2px; background:#fff;">
          </div>
      </div>
  </div>

</div>
<script src="<?= BASE_URL ?>assets/js/pages/reports.js?v=<?= filemtime(__DIR__ . '/../assets/js/pages/reports.js') ?>"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
