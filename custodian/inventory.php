<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['custodian', 'admin']);

$activeTab = 'inventory';
$useEditorialShell = true;
$editorialTopbarTitle = 'Inventory Management';
require_once __DIR__ . '/../includes/header.php';

$pdo = getDBConnection();
$user = currentUser();
$error = '';
$success = '';

// Handle Custodian Inventory Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    requireCsrfToken();
    $action = $_POST['action'];

    // 1. Stock Adjustment (Stock In / Stock Out)
    if ($action === 'stock_adjustment') {
        $eqId = (int)($_POST['equipment_id'] ?? 0);
        $type = trim($_POST['adjustment_type'] ?? 'stock_in');
        $qty = (int)($_POST['quantity'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');

        if ($eqId <= 0 || $qty <= 0) {
            $error = 'Please enter a valid quantity greater than zero.';
        } elseif ($pdo) {
            try {
                $stmt = $pdo->prepare("SELECT * FROM equipment WHERE id = ?");
                $stmt->execute([$eqId]);
                $item = $stmt->fetch();

                if (!$item) {
                    $error = 'Equipment not found.';
                } else {
                    $prevTotal = (int)$item['total_quantity'];
                    $prevAvail = (int)$item['available_quantity'];

                    if ($type === 'stock_in') {
                        $newTotal = $prevTotal + $qty;
                        $newAvail = $prevAvail + $qty;
                        $actionLabel = 'Stock In';

                        $update = $pdo->prepare("UPDATE equipment SET total_quantity = ?, available_quantity = ? WHERE id = ?");
                        $update->execute([$newTotal, $newAvail, $eqId]);
                    } else {
                        if ($qty > $prevAvail) {
                            $error = "Cannot remove $qty units. Only $prevAvail units are currently available (not checked out).";
                        } else {
                            $newTotal = max(0, $prevTotal - $qty);
                            $newAvail = max(0, $prevAvail - $qty);
                            $actionLabel = 'Stock Out';

                            $update = $pdo->prepare("UPDATE equipment SET total_quantity = ?, available_quantity = ? WHERE id = ?");
                            $update->execute([$newTotal, $newAvail, $eqId]);
                        }
                    }

                    if (empty($error)) {
                        $logStmt = $pdo->prepare("INSERT INTO inventory_logs (equipment_id, action_type, quantity_changed, previous_quantity, new_quantity, notes, performed_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
                        $logStmt->execute([$eqId, $actionLabel, $qty, $prevTotal, $newTotal, $notes, $user['id'] ?? 1]);

                        $sign = ($type === 'stock_in') ? '+' : '-';
                        $success = "Recorded $actionLabel for " . $item['name'] . " ({$sign}{$qty} units).";
                    }
                }
            } catch (PDOException $e) {
                $error = formatSafeError($e, 'Failed to adjust inventory stock. Please try again.');
            }
        }
    }

    // 2. Condition & Maintenance Update
    if ($action === 'update_condition') {
        $eqId = (int)($_POST['equipment_id'] ?? 0);
        $condition = trim($_POST['condition_status'] ?? 'Good');
        $status = trim($_POST['status'] ?? 'Available');
        $location = trim($_POST['location'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        if ($eqId <= 0) {
            $error = 'Invalid item selected.';
        } elseif ($pdo) {
            try {
                $stmt = $pdo->prepare("SELECT * FROM equipment WHERE id = ?");
                $stmt->execute([$eqId]);
                $item = $stmt->fetch();

                if ($item) {
                    $update = $pdo->prepare("UPDATE equipment SET condition_status = ?, status = ?, location = ? WHERE id = ?");
                    $update->execute([$condition, $status, $location, $eqId]);

                    $logStmt = $pdo->prepare("INSERT INTO inventory_logs (equipment_id, action_type, quantity_changed, previous_quantity, new_quantity, notes, performed_by) VALUES (?, 'Maintenance', 0, ?, ?, ?, ?)");
                    $logNotes = "Status: $status | Condition: $condition" . ($notes ? " | Note: $notes" : "");
                    $logStmt->execute([$eqId, $item['total_quantity'], $item['total_quantity'], $logNotes, $user['id'] ?? 1]);

                    $success = "Updated condition and status for " . $item['name'] . ".";
                }
            } catch (PDOException $e) {
                $error = formatSafeError($e, 'Failed to update equipment condition and status. Please try again.');
            }
        }
    }
}

// KPI Stats
$totalSkus = 0;
$totalUnits = 0;
$availableUnits = 0;
$borrowedUnits = 0;
$maintenanceCount = 0;
$lowStockCount = 0;

if ($pdo) {
    try {
        $stats = $pdo->query("SELECT 
            COUNT(*) as total_skus,
            COALESCE(SUM(total_quantity), 0) as total_units,
            COALESCE(SUM(CASE WHEN is_active = 1 THEN available_quantity ELSE 0 END), 0) as total_available,
            COALESCE(SUM(CASE WHEN status = 'Under Maintenance' OR condition_status = 'Damaged' THEN 1 ELSE 0 END), 0) as total_maintenance,
            COALESCE(SUM(CASE WHEN is_active = 1 AND available_quantity <= 1 AND status = 'Available' THEN 1 ELSE 0 END), 0) as total_low_stock
        FROM equipment")->fetch();

        $totalSkus = (int)$stats['total_skus'];
        $totalUnits = (int)$stats['total_units'];
        $availableUnits = (int)$stats['total_available'];
        $borrowedUnits = max(0, $totalUnits - $availableUnits);
        $maintenanceCount = (int)$stats['total_maintenance'];
        $lowStockCount = (int)$stats['total_low_stock'];
    } catch (PDOException $e) {}
}

$equipmentList = [];
$categories = ['Audio/Visual', 'Computer Peripherals', 'Laboratory & Instrument', 'Facility and Keys', 'Cables and Power'];
$initialSearch = trim($_GET['search'] ?? '');

if ($pdo) {
    try {
        $stmt = $pdo->query("SELECT * FROM equipment ORDER BY id DESC");
        $equipmentList = $stmt->fetchAll();
    } catch (PDOException $e) {}
}

$recentLogs = [];
if ($pdo) {
    try {
        $logStmt = $pdo->query("SELECT il.*, e.name as equipment_name, e.code as equipment_code, u.full_name as user_name 
            FROM inventory_logs il 
            JOIN equipment e ON il.equipment_id = e.id 
            JOIN users u ON il.performed_by = u.id 
            ORDER BY il.id DESC LIMIT 25");
        $recentLogs = $logStmt->fetchAll();
    } catch (PDOException $e) {}
}
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pages/inventory.css?v=<?= filemtime(__DIR__ . '/../assets/css/pages/inventory.css') ?>">

<div class="em-shell">
  <?php if ($error): ?>
    <div class="em-alert em-alert-err"><?= e($error) ?></div>
  <?php endif; ?>
  <?php if ($success): ?>
    <div class="em-alert em-alert-ok"><?= e($success) ?></div>
  <?php endif; ?>

  <!-- Toolbar -->
  <div class="em-toolbar">
    <div class="em-toolbar-left">
      <div class="em-search-box">
        <span style="color:#64748B; display:inline-flex;"><?= icon('search', 14) ?></span>
        <input type="text" id="invSearchInput" value="<?= e($initialSearch) ?>" placeholder="Search item, code, restriction..." oninput="filterInventoryList()" onkeydown="if(event.key==='Enter') event.preventDefault();" autocomplete="off">
        <span class="em-kbd">Ctrl K</span>
      </div>
      <select id="invCatSelect" class="em-cat-select" onchange="filterInventoryList()">
        <option value="">All Categories</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= e($c) ?>"><?= e($c) ?></option>
        <?php endforeach; ?>
      </select>
      <select id="invStockSelect" class="em-cat-select" onchange="filterInventoryList()">
        <option value="">All Stock Levels</option>
        <option value="in_stock">In Stock (&gt; 1)</option>
        <option value="low_stock">Low Stock (1 left)</option>
        <option value="out_of_stock">Not Available (0)</option>
        <option value="maintenance">Under Maintenance</option>
      </select>
      <button type="button" class="em-btn-reset" onclick="resetInvFilters()">Reset</button>
    </div>

    <button type="button" class="em-add-btn" onclick="openLogsModal()">
      <?= icon('history', 14) ?>
      <span>Stock Audit Logs</span>
    </button>
  </div>

  <!-- 4 Mini KPI Cards -->
  <div class="em-kpi-strip">
    <div class="em-kpi-mini">
      <div>
        <div class="lbl">Total SKUs</div>
        <div class="sub"><?= $totalUnits ?> total units</div>
      </div>
      <div class="val"><?= $totalSkus ?></div>
    </div>
    <div class="em-kpi-mini">
      <div>
        <div class="lbl">Available Stock</div>
        <div class="sub">Ready for checkout</div>
      </div>
      <div class="val" style="color:#15803D;"><?= $availableUnits ?></div>
    </div>
    <div class="em-kpi-mini">
      <div>
        <div class="lbl">Currently Borrowed</div>
        <div class="sub">In active custody</div>
      </div>
      <div class="val" style="color:#B45309;"><?= $borrowedUnits ?></div>
    </div>
    <div class="em-kpi-mini">
      <div>
        <div class="lbl">Alerts &amp; Maint.</div>
        <div class="sub"><?= $lowStockCount ?> low &middot; <?= $maintenanceCount ?> maint.</div>
      </div>
      <div class="val" style="color:<?= ($maintenanceCount + $lowStockCount) > 0 ? '#DC2626' : '#64748B' ?>;"><?= $maintenanceCount + $lowStockCount ?></div>
    </div>
  </div>

  <!-- Inventory Table -->
  <div class="em-table-card">
    <div class="em-table-wrap">
      <table class="em-table">
        <thead>
          <tr>
            <th style="width:30%;">Equipment Item</th>
            <th style="width:20%;">Borrowing Restriction</th>
            <th style="width:20%;">Stock Level</th>
            <th style="width:16%;">Condition &amp; Status</th>
            <th style="width:14%; text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($equipmentList) > 0): ?>
            <?php foreach ($equipmentList as $eq): 
              $avail = (int)$eq['available_quantity'];
              $total = (int)$eq['total_quantity'];
              $borrowed = max(0, $total - $avail);
              $restrictionVal = trim($eq['restriction'] ?? 'None');
              $restrictionLabel = ($restrictionVal === '' || $restrictionVal === 'None') ? 'Open to All' : $restrictionVal;
              $searchData = strtolower(trim(($eq['name'] ?? '') . ' ' . ($eq['code'] ?? '') . ' ' . $restrictionLabel . ' ' . ($eq['category'] ?? '') . ' ' . ($eq['condition_status'] ?? '') . ' ' . ($eq['status'] ?? '')));

              $stockType = 'in_stock';
              if ($avail === 0) {
                  $stockType = 'out_of_stock';
              } elseif ($avail === 1) {
                  $stockType = 'low_stock';
              }
              $isMaint = ($eq['status'] === 'Under Maintenance' || $eq['condition_status'] === 'Damaged');
              $stockPercent = $total > 0 ? min(100, max(0, round(($avail / $total) * 100))) : 0;
              $barColor = '#10b981';
              if ($stockPercent === 0) {
                  $barColor = '#ef4444';
              } elseif ($stockPercent <= 30) {
                  $barColor = '#f59e0b';
              }
            ?>
              <tr class="inv-row" data-cat="<?= htmlspecialchars(strtolower($eq['category'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-stock="<?= $stockType ?>" data-maint="<?= $isMaint ? '1' : '0' ?>" data-search="<?= htmlspecialchars($searchData, ENT_QUOTES, 'UTF-8') ?>">
                <td>
                  <div style="display:flex; align-items:center; gap:10px;">
                    <div style="width:40px; height:40px; border-radius:8px; background:#F8FAFC; overflow:hidden; display:flex; align-items:center; justify-content:center; flex-shrink:0; border:1px solid #E2E8F0;">
                      <?php if (!empty($eq['image_path'])): ?>
                        <img src="<?= BASE_URL . e($eq['image_path']) ?>" alt="item" style="width:100%; height:100%; object-fit:cover;">
                      <?php else: ?>
                        <span style="color:#94A3B8;"><?= icon('package', 18) ?></span>
                      <?php endif; ?>
                    </div>
                    <div>
                      <div style="font-weight:700; font-size:13px; color:#080C16; margin-bottom:2px;"><?= e($eq['name']) ?></div>
                      <div style="display:flex; align-items:center; gap:5px; flex-wrap:wrap;">
                        <span style="font-family:'JetBrains Mono', monospace; font-size:10.5px; font-weight:600; color:#475569; background:#F1F5F9; padding:1px 6px; border-radius:4px; border:1px solid #E2E8F0;"><?= e($eq['code']) ?></span>
                        <span style="font-size:10.5px; color:#152B52; background:#EFF6FF; padding:1px 6px; border-radius:4px; font-weight:600;"><?= e($eq['category']) ?></span>
                      </div>
                    </div>
                  </div>
                </td>
                <td>
                  <?php if ($restrictionVal === 'Faculty Only'): ?>
                    <span class="badge" style="display:inline-flex; align-items:center; gap:5px; font-size:11px; font-weight:600; color:#B91C1C; background:#FEE2E2; border:1px solid #FECACA; padding:3px 9px; border-radius:6px;">
                      <?= icon('shield', 12) ?> Faculty Only
                    </span>
                  <?php elseif ($restrictionVal === 'Faculty Approval Required for Students'): ?>
                    <span class="badge" style="display:inline-flex; align-items:center; gap:5px; font-size:11px; font-weight:600; color:#B45309; background:#FEF3C7; border:1px solid #FDE68A; padding:3px 9px; border-radius:6px;">
                      <?= icon('alert', 12) ?> Faculty Approval Required
                    </span>
                  <?php else: ?>
                    <span class="badge" style="display:inline-flex; align-items:center; gap:5px; font-size:11px; font-weight:600; color:#15803D; background:#DCFCE7; border:1px solid #BBF7D0; padding:3px 9px; border-radius:6px;">
                      <?= icon('check', 12) ?> Open to All
                    </span>
                  <?php endif; ?>
                </td>
                <td>
                  <div style="display:flex; align-items:center; gap:7px;">
                    <span style="font-weight:700; font-family:'JetBrains Mono', monospace; font-size:12.5px; color:#080C16;"><?= $avail ?> / <?= $total ?></span>
                    <?php if ($avail === 0): ?>
                      <span class="badge" style="background:#FEE2E2; color:#B91C1C; font-size:10.5px; font-weight:600; padding:1px 6px;">Out</span>
                    <?php elseif ($avail === 1): ?>
                      <span class="badge" style="background:#FEF3C7; color:#B45309; font-size:10.5px; font-weight:600; padding:1px 6px;">Low</span>
                    <?php else: ?>
                      <span class="badge" style="background:#DCFCE7; color:#15803D; font-size:10.5px; font-weight:600; padding:1px 6px;">In Stock</span>
                    <?php endif; ?>
                  </div>
                  <div style="width:100%; max-width:110px; height:4px; background:#E2E8F0; border-radius:999px; margin-top:5px; overflow:hidden;">
                    <div style="width:<?= $stockPercent ?>%; height:100%; background:<?= $barColor ?>; border-radius:999px;"></div>
                  </div>
                  <div style="font-size:10.5px; color:#64748B; margin-top:2px;">
                    <?= $borrowed ?> borrowed
                  </div>
                </td>
                <td>
                  <div style="display:flex; flex-direction:column; gap:4px; align-items:flex-start;">
                    <div style="display:inline-flex; align-items:center; gap:4px; flex-wrap:wrap;">
                      <?php if ($eq['status'] === 'Available'): ?>
                        <span class="badge" style="background:#ECFDF5; color:#059669; font-size:10.5px; font-weight:600;">Operational</span>
                      <?php elseif ($eq['status'] === 'Under Maintenance'): ?>
                        <span class="badge" style="background:#FEE2E2; color:#DC2626; font-size:10.5px; font-weight:600;">Maintenance</span>
                      <?php else: ?>
                        <span class="badge" style="background:#F1F5F9; color:#475569; font-size:10.5px; font-weight:600;"><?= e($eq['status']) ?></span>
                      <?php endif; ?>
                      <span class="badge" style="background:#F8FAFC; color:#334155; border:1px solid #CBD5E1; font-size:10.5px; font-weight:500;"><?= e($eq['condition_status']) ?></span>
                    </div>
                    <?php if (!(int)($eq['is_active'] ?? 1)): ?>
                      <span class="badge badge-deactivated" style="font-size:10px; padding:1px 6px;">Deactivated</span>
                    <?php endif; ?>
                  </div>
                </td>
                <td style="text-align:right;">
                  <div style="display:inline-flex; align-items:center; gap:5px;">
                    <button type="button" class="btn btn-secondary btn-sm" onclick='openStockModal(<?= json_encode($eq) ?>)' style="height:28px; padding:0 10px; font-size:11.5px; font-weight:600; border-radius:7px; display:inline-flex; align-items:center; gap:4px;">
                      <?= icon('plus-circle', 12) ?> Adjust
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm" onclick='openConditionModal(<?= json_encode($eq) ?>)' style="height:28px; width:28px; padding:0; border-radius:7px; border:1px solid #E2E8F0; color:#475569; background:#fff; display:inline-flex; align-items:center; justify-content:center;" title="Condition, Status & Storage Location">
                      <?= icon('settings', 13) ?>
                    </button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="5" style="text-align:center; padding:32px; color:#64748B;">No inventory items registered yet.</td>
            </tr>
          <?php endif; ?>
          <tr id="invNoMatches" style="display:none;">
            <td colspan="5" style="text-align:center; padding:32px; color:#64748B;">No inventory items found matching your search.</td>
          </tr>
        </tbody>
      </table>
    </div>
    <div id="invPagination" class="cems-pagination" style="display:none; padding:10px 14px; border-top:1px solid #F1F5F9;">
      <div class="cems-pagination-info" id="invPaginationInfo">Showing 1 to 10 of 10 items</div>
      <div class="cems-pagination-buttons" id="invPaginationButtons"></div>
    </div>
  </div>
</div>

<!-- Modal 1: Quick Stock Adjustment -->
<div id="stockModal" class="logeq-modal-backdrop" onclick="if(event.target===this) closeStockModal();">
  <div class="logeq-modal logeq-modal-md" style="max-width:480px;">
    <div class="logeq-modal-head">
      <div>
        <h2 class="logeq-modal-title">Stock Adjustment</h2>
        <div class="logeq-modal-sub">Record new supply delivery or decommission units</div>
      </div>
      <button type="button" class="logeq-modal-close" onclick="closeStockModal()" aria-label="Close"><?= icon('x', 16) ?></button>
    </div>
    <div class="logeq-modal-body">

    <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:10px 12px; margin-bottom:14px;">
      <div id="stockItemName" style="font-weight:700; color:#080C16; font-size:13.5px;"></div>
      <div id="stockCurrentInfo" style="font-size:11.5px; color:#64748B; margin-top:2px;"></div>
    </div>

    <form method="POST" action="inventory.php">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="stock_adjustment">
      <input type="hidden" id="stockEqId" name="equipment_id" value="">

      <div class="form-group" style="margin-bottom:14px;">
        <label class="form-label" style="font-size:11.5px; font-weight:700; color:#334155; margin-bottom:6px; display:block;">Adjustment Type</label>
        <div style="display:flex; gap:10px;">
          <label id="stockInCard" style="flex:1; display:flex; align-items:center; gap:9px; border:2px solid #16a34a; padding:10px 12px; border-radius:8px; cursor:pointer; background:#f0fdf4;">
            <input type="radio" name="adjustment_type" value="stock_in" checked onclick="toggleStockNotice('in')" style="accent-color:#16a34a;">
            <div>
              <div style="font-weight:700; font-size:12.5px; color:#15803d;">&plus; Stock In</div>
              <div style="font-size:11px; color:#16a34a;">Add new units</div>
            </div>
          </label>
          <label id="stockOutCard" style="flex:1; display:flex; align-items:center; gap:9px; border:1px solid #cbd5e1; padding:10px 12px; border-radius:8px; cursor:pointer; background:#f8fafc;">
            <input type="radio" name="adjustment_type" value="stock_out" onclick="toggleStockNotice('out')" style="accent-color:#dc2626;">
            <div>
              <div style="font-weight:700; font-size:12.5px; color:#b91c1c;">&minus; Stock Out</div>
              <div style="font-size:11px; color:#64748b;">Dispose / broken</div>
            </div>
          </label>
        </div>
      </div>

      <div class="form-group" style="margin-bottom:14px;">
        <label class="form-label" for="adjustQty" style="font-size:11.5px; font-weight:700; color:#334155; margin-bottom:5px; display:block;">Quantity to Adjust</label>
        <input type="number" id="adjustQty" name="quantity" class="form-control" min="1" value="1" required style="border-radius:8px; border:1px solid #cbd5e1; height:38px; font-size:13.5px; font-weight:600;">
      </div>

      <div class="form-group" style="margin-bottom:16px;">
        <label class="form-label" for="stockNotes" style="font-size:11.5px; font-weight:700; color:#334155; margin-bottom:5px; display:block;">Reason / Notes *</label>
        <textarea id="stockNotes" name="notes" class="form-control" rows="2" placeholder="e.g. Received new delivery, or damaged unit decommissioned..." required style="border-radius:8px; border:1px solid #cbd5e1; font-size:12.5px;"></textarea>
      </div>

      <div style="display:flex; justify-content:flex-end; gap:8px; border-top:1px solid #F1F5F9; padding-top:14px;">
        <button type="button" class="logeq-mbtn" onclick="closeStockModal()">Cancel</button>
        <button type="submit" class="logeq-mbtn logeq-mbtn-primary">Confirm Adjustment</button>
      </div>
    </form>
    </div>
  </div>
</div>

<!-- Modal 2: Condition & Maintenance Status -->
<div id="conditionModal" class="logeq-modal-backdrop" onclick="if(event.target===this) closeConditionModal();">
  <div class="logeq-modal logeq-modal-md" style="max-width:480px;">
    <div class="logeq-modal-head">
      <div>
        <h2 class="logeq-modal-title">Condition &amp; Status</h2>
        <div class="logeq-modal-sub">Manage physical condition, availability and room location</div>
      </div>
      <button type="button" class="logeq-modal-close" onclick="closeConditionModal()" aria-label="Close"><?= icon('x', 16) ?></button>
    </div>
    <div class="logeq-modal-body">

    <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; padding:10px 12px; margin-bottom:14px;">
      <div id="conditionItemName" style="font-weight:700; color:#080C16; font-size:13.5px;"></div>
    </div>

    <form method="POST" action="inventory.php">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="update_condition">
      <input type="hidden" id="condEqId" name="equipment_id" value="">

      <div class="form-group" style="margin-bottom:12px;">
        <label class="form-label" for="condStatus" style="font-size:11.5px; font-weight:700; color:#334155; margin-bottom:5px; display:block;">Physical Condition</label>
        <select id="condStatus" name="condition_status" class="form-control" style="background:#fff; border-radius:8px; border:1px solid #cbd5e1; height:38px; font-size:12.5px;">
          <option value="Good">Good (Fully functional, ready to borrow)</option>
          <option value="Fair">Fair (Minor cosmetic wear)</option>
          <option value="Poor">Poor (Needs inspection soon)</option>
          <option value="Damaged">Damaged (Faulty or broken parts)</option>
        </select>
      </div>

      <div class="form-group" style="margin-bottom:12px;">
        <label class="form-label" for="opStatus" style="font-size:11.5px; font-weight:700; color:#334155; margin-bottom:5px; display:block;">Operational Status</label>
        <select id="opStatus" name="status" class="form-control" style="background:#fff; border-radius:8px; border:1px solid #cbd5e1; height:38px; font-size:12.5px;">
          <option value="Available">Available for Checkout</option>
          <option value="Under Maintenance">Under Maintenance (Temporarily Disabled)</option>
          <option value="Unavailable">Unavailable / Locked</option>
        </select>
      </div>

      <div class="form-group" style="margin-bottom:12px;">
        <label class="form-label" for="condLocation" style="font-size:11.5px; font-weight:700; color:#334155; margin-bottom:5px; display:block;">Storage Location</label>
        <input type="text" id="condLocation" name="location" class="form-control" placeholder="e.g. Cabinet A-1, Lab Room 204" style="border-radius:8px; border:1px solid #cbd5e1; height:38px; font-size:12.5px;">
      </div>

      <div class="form-group" style="margin-bottom:16px;">
        <label class="form-label" for="condNotes" style="font-size:11.5px; font-weight:700; color:#334155; margin-bottom:5px; display:block;">Maintenance Notes</label>
        <textarea id="condNotes" name="notes" class="form-control" rows="2" placeholder="Describe inspection findings or scheduled repairs..." style="border-radius:8px; border:1px solid #cbd5e1; font-size:12.5px;"></textarea>
      </div>

      <div style="display:flex; justify-content:flex-end; gap:8px; border-top:1px solid #F1F5F9; padding-top:14px;">
        <button type="button" class="logeq-mbtn" onclick="closeConditionModal()">Cancel</button>
        <button type="submit" class="logeq-mbtn logeq-mbtn-primary">Save Changes</button>
      </div>
    </form>
    </div>
  </div>
</div>

<!-- Modal 3: Audit Logs -->
<div id="logsModal" class="logeq-modal-backdrop" onclick="if(event.target===this) closeLogsModal();">
  <div class="logeq-modal logeq-modal-lg" style="max-width:760px; max-height:85vh;">
    <div class="logeq-modal-head">
      <div>
        <h2 class="logeq-modal-title">Inventory Stock Audit Logs</h2>
        <div class="logeq-modal-sub">Historical record of manual stock adjustments and maintenance events</div>
      </div>
      <button type="button" class="logeq-modal-close" onclick="closeLogsModal()" aria-label="Close"><?= icon('x', 16) ?></button>
    </div>
    <div class="logeq-modal-body" style="padding:16px 22px;">
      <div class="no-visible-scrollbar" style="overflow-y:auto; max-height:62vh; border-radius:9px; border:1px solid #E2E8F0;">
      <table class="em-table" style="font-size:12px;">
        <thead>
          <tr style="position:sticky; top:0; z-index:1;">
            <th>Timestamp</th>
            <th>Item</th>
            <th>Action</th>
            <th>Qty</th>
            <th>Balance</th>
            <th>Performed By</th>
            <th>Notes</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($recentLogs) > 0): ?>
            <?php foreach ($recentLogs as $log): ?>
              <tr>
                <td style="font-family:'JetBrains Mono',monospace; font-size:11px; color:#64748B; white-space:nowrap;"><?= date('M d, Y h:i A', strtotime($log['created_at'])) ?></td>
                <td style="font-weight:700; color:#152B52;"><?= e($log['equipment_name']) ?></td>
                <td>
                  <?php if ($log['action_type'] === 'Stock In'): ?>
                    <span class="badge" style="background:#DCFCE7; color:#15803D; font-weight:600; font-size:10.5px;">+ Stock In</span>
                  <?php elseif ($log['action_type'] === 'Stock Out'): ?>
                    <span class="badge" style="background:#FEE2E2; color:#B91C1C; font-weight:600; font-size:10.5px;">- Stock Out</span>
                  <?php else: ?>
                    <span class="badge" style="background:#F1F5F9; color:#475569; font-weight:500; font-size:10.5px;"><?= e($log['action_type']) ?></span>
                  <?php endif; ?>
                </td>
                <td style="font-family:'JetBrains Mono',monospace; font-weight:700;"><?= $log['quantity_changed'] > 0 ? (int)$log['quantity_changed'] : '-' ?></td>
                <td style="font-family:'JetBrains Mono',monospace; color:#64748B; white-space:nowrap;"><?= (int)$log['previous_quantity'] ?> &rarr; <?= (int)$log['new_quantity'] ?></td>
                <td style="white-space:nowrap;"><?= e($log['user_name']) ?></td>
                <td style="color:#64748B;"><?= e($log['notes'] ?: '-') ?></td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr><td colspan="7" style="text-align:center; padding:24px; color:#64748B;">No stock adjustment records yet.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    </div>

    <div class="logeq-modal-foot">
      <button type="button" class="logeq-mbtn" onclick="closeLogsModal()">Close</button>
    </div>
  </div>
</div>

<script src="<?= BASE_URL ?>assets/js/pages/inventory.js?v=<?= filemtime(__DIR__ . '/../assets/js/pages/inventory.js') ?>"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
