<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);

$activeTab = 'settings';
$useEditorialShell = true;
$editorialTopbarTitle = 'System Settings';

$pdo = getDBConnection();
$currentUser = currentUser();

$message = $_GET['msg'] ?? '';
$error = '';

// Default settings map
$defaultSettings = [
    'campus_name'              => 'USTP Jasaan Campus',
    'office_unit'              => 'Property & Supply Management Unit',
    'academic_year'            => '2025–2026',
    'semester'                 => '1st Semester',
    'designated_custodian'     => 'Roberto Tan',
    'custodian_contact'        => '0917-555-0192 | property.jasaan@ustp.edu.ph',
    'office_hours'             => 'Mon–Fri 8:00 AM – 5:00 PM',
    'max_borrow_hours'         => '8',
    'walkin_max_hours'         => '4',
    'max_active_requests'      => '3',
    'overdue_grace_minutes'    => '15',
    'enforce_faculty_approval' => '1',
    'allow_walkin_borrowing'   => '1',
    'block_unsettled_penalty'  => '1',
    'default_overdue_sanction' => 'Warning / First Offense Notice',
    'penalty_policy_notice'    => 'Borrowers are accountable for late returns, equipment damage, or loss. Violations are recorded by the Property Custodian and must be settled or cleared at the Property Office prior to clearance signing.'
];

$settings = $defaultSettings;
$lastUpdatedBy = 'System Default';
$lastUpdatedAt = null;
$dbStats = [
    'users'        => 0,
    'equipment'    => 0,
    'transactions' => 0,
    'penalties'    => 0,
];

if ($pdo) {
    // Ensure system_settings table exists
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS system_settings (
                setting_key VARCHAR(100) PRIMARY KEY,
                setting_value TEXT NOT NULL,
                updated_by VARCHAR(150) DEFAULT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // Seed defaults if empty
        $stmtCheck = $pdo->query("SELECT COUNT(*) FROM system_settings");
        if ((int)$stmtCheck->fetchColumn() === 0) {
            $ins = $pdo->prepare("INSERT IGNORE INTO system_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)");
            foreach ($defaultSettings as $k => $v) {
                $ins->execute([$k, $v, 'System Default']);
            }
        }
    } catch (Exception $e) {
        // Keep resilient
    }

    // Handle POST submission (supports AJAX JSON + classic fallback)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        requireCsrfToken();
        $action = $_POST['action'] ?? 'save_settings';
        $isAjax = !empty($_POST['ajax']);
        $adminName = $currentUser['full_name'] ?? $currentUser['name'] ?? 'Administrator';

        if ($action === 'reset_defaults') {
            try {
                $pdo->beginTransaction();
                $up = $pdo->prepare("
                    INSERT INTO system_settings (setting_key, setting_value, updated_by)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)
                ");
                foreach ($defaultSettings as $k => $v) {
                    $up->execute([$k, $v, $adminName]);
                }
                $pdo->commit();

                $okMsg = "System settings restored to USTP Jasaan Campus defaults.";
                if ($isAjax) {
                    header('Content-Type: application/json');
                    echo json_encode([
                        'success'        => true,
                        'message'        => $okMsg,
                        'updated_at_fmt' => date('M j, Y • h:i A'),
                        'updated_by'     => $adminName,
                        'settings'       => $defaultSettings
                    ]);
                    exit;
                }
                header("Location: settings.php?msg=" . urlencode($okMsg));
                exit;
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errMsg = formatSafeError($e, 'Failed to reset settings. Please try again.');
                if ($isAjax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => $errMsg]);
                    exit;
                }
                $error = $errMsg;
            }
        } elseif ($action === 'save_settings') {
            try {
                $pdo->beginTransaction();
                $newValues = [
                    'campus_name'              => trim($_POST['campus_name'] ?? $defaultSettings['campus_name']),
                    'office_unit'              => trim($_POST['office_unit'] ?? $defaultSettings['office_unit']),
                    'academic_year'            => trim($_POST['academic_year'] ?? $defaultSettings['academic_year']),
                    'semester'                 => trim($_POST['semester'] ?? $defaultSettings['semester']),
                    'designated_custodian'     => trim($_POST['designated_custodian'] ?? $defaultSettings['designated_custodian']),
                    'custodian_contact'        => trim($_POST['custodian_contact'] ?? $defaultSettings['custodian_contact']),
                    'office_hours'             => trim($_POST['office_hours'] ?? $defaultSettings['office_hours']),
                    'max_borrow_hours'         => (string)max(1, min(168, (int)($_POST['max_borrow_hours'] ?? 8))),
                    'walkin_max_hours'         => (string)max(1, min(24, (int)($_POST['walkin_max_hours'] ?? 4))),
                    'max_active_requests'      => (string)max(1, min(20, (int)($_POST['max_active_requests'] ?? 3))),
                    'overdue_grace_minutes'    => (string)max(0, min(120, (int)($_POST['overdue_grace_minutes'] ?? 15))),
                    'enforce_faculty_approval' => isset($_POST['enforce_faculty_approval']) ? '1' : '0',
                    'allow_walkin_borrowing'   => isset($_POST['allow_walkin_borrowing']) ? '1' : '0',
                    'block_unsettled_penalty'  => isset($_POST['block_unsettled_penalty']) ? '1' : '0',
                    'default_overdue_sanction' => trim($_POST['default_overdue_sanction'] ?? $defaultSettings['default_overdue_sanction']),
                    'penalty_policy_notice'    => trim($_POST['penalty_policy_notice'] ?? $defaultSettings['penalty_policy_notice']),
                ];

                $up = $pdo->prepare("
                    INSERT INTO system_settings (setting_key, setting_value, updated_by)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)
                ");
                foreach ($newValues as $k => $v) {
                    $up->execute([$k, $v, $adminName]);
                }

                $pdo->commit();
                $okMsg = "System configuration saved successfully.";
                if ($isAjax) {
                    header('Content-Type: application/json');
                    echo json_encode([
                        'success'        => true,
                        'message'        => $okMsg,
                        'updated_at_fmt' => date('M j, Y • h:i A'),
                        'updated_by'     => $adminName,
                        'settings'       => $newValues
                    ]);
                    exit;
                }
                header("Location: settings.php?msg=" . urlencode($okMsg));
                exit;
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errMsg = formatSafeError($e, 'Failed to save settings. Please try again.');
                if ($isAjax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => $errMsg]);
                    exit;
                }
                $error = $errMsg;
            }
        }
    }

    // Load current settings from DB
    try {
        $rows = $pdo->query("SELECT setting_key, setting_value, updated_by, updated_at FROM system_settings")->fetchAll();
        foreach ($rows as $r) {
            $settings[$r['setting_key']] = $r['setting_value'];
            if (!empty($r['updated_at']) && ($lastUpdatedAt === null || strtotime($r['updated_at']) > strtotime($lastUpdatedAt))) {
                $lastUpdatedAt = $r['updated_at'];
                $lastUpdatedBy = $r['updated_by'] ?: 'Administrator';
            }
        }
    } catch (Exception $e) {
        // Keep defaults
    }

    // Live database counters for KPI strip
    try {
        $dbStats = [
            'users'        => (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
            'equipment'    => (int)$pdo->query("SELECT COUNT(*) FROM equipment WHERE is_active = 1")->fetchColumn(),
            'transactions' => (int)$pdo->query("SELECT COUNT(*) FROM borrowing_requests")->fetchColumn(),
            'penalties'    => (int)$pdo->query("SELECT COUNT(*) FROM damage_loss_records")->fetchColumn(),
        ];
    } catch (Exception $e) {
        // Keep resilient
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pages/settings.css?v=<?= filemtime(__DIR__ . '/../assets/css/pages/settings.css') ?>">

<form id="systemSettingsForm" method="post" action="settings.php" onsubmit="return submitSettingsAjax(event);">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="save_settings">

  <!-- Top Utility & Save Bar -->
  <div class="set-ed-action-bar">
    <div class="set-ed-meta-pill">
      <span class="set-ed-dot" aria-hidden="true"></span>
      <span>
        Last updated:
        <strong id="setUpdatedAtText"><?= !empty($lastUpdatedAt) ? date('M j, Y • h:i A', strtotime($lastUpdatedAt)) : 'Default Policy' ?></strong>
        by <span id="setUpdatedByText"><?= e($lastUpdatedBy) ?></span>
      </span>
    </div>

    <div class="set-ed-actions">
      <button type="button" class="set-ed-btn-ghost" onclick="openResetDefaultsModal()">
        <?= icon('history', 14) ?> Restore Defaults
      </button>
      <button type="submit" id="saveSettingsBtn" class="set-ed-btn-primary">
        <?= icon('check', 14) ?> Save Configuration
      </button>
    </div>
  </div>

  <!-- System Database KPI Strip -->
  <div class="set-ed-kpi-strip">
    <div class="set-ed-kpi-card">
      <span class="lbl">Registered Users</span>
      <span class="val" style="color:#080C16;"><?= number_format($dbStats['users']) ?></span>
    </div>
    <div class="set-ed-kpi-card">
      <span class="lbl">Active Equipment</span>
      <span class="val" style="color:#059669;"><?= number_format($dbStats['equipment']) ?></span>
    </div>
    <div class="set-ed-kpi-card">
      <span class="lbl">Total Transactions</span>
      <span class="val" style="color:#152B52;"><?= number_format($dbStats['transactions']) ?></span>
    </div>
    <div class="set-ed-kpi-card">
      <span class="lbl">Penalty Records</span>
      <span class="val" style="color:#D97706;"><?= number_format($dbStats['penalties']) ?></span>
    </div>
  </div>

  <div class="set-ed-grid">
    <!-- Left Column: Institutional Identity + Penalty Policy -->
    <div class="set-ed-col">
      <!-- Card 1: Campus & Property Office Identity -->
      <div class="set-ed-card">
        <div class="set-ed-card-head">
          <div>
            <h3 class="set-ed-card-title">
              <span style="color:#152B52; display:inline-flex;"><?= icon('shield', 16) ?></span>
              Campus &amp; Property Office Identity
            </h3>
            <div class="set-ed-card-sub">Institutional details printed on borrow slips and official audit reports.</div>
          </div>
          <span class="set-ed-status-badge">Active Policy</span>
        </div>
        <div class="set-ed-card-body">
          <div class="set-ed-field-grid-2">
            <div>
              <label class="set-ed-label" for="set_campus_name">Campus Name</label>
              <input type="text" id="set_campus_name" name="campus_name" class="set-ed-input" value="<?= e($settings['campus_name']) ?>" required>
            </div>
            <div>
              <label class="set-ed-label" for="set_office_unit">Managing Office / Unit</label>
              <input type="text" id="set_office_unit" name="office_unit" class="set-ed-input" value="<?= e($settings['office_unit']) ?>" required>
            </div>
          </div>

          <div class="set-ed-field-grid-2">
            <div>
              <label class="set-ed-label" for="set_academic_year">Academic Year</label>
              <input type="text" id="set_academic_year" name="academic_year" class="set-ed-input" value="<?= e($settings['academic_year']) ?>" required>
            </div>
            <div>
              <label class="set-ed-label" for="set_semester">Active Semester</label>
              <select id="set_semester" name="semester" class="set-ed-select">
                <?php foreach (['1st Semester', '2nd Semester', 'Midyear / Summer'] as $sem): ?>
                  <option value="<?= e($sem) ?>" <?= $settings['semester'] === $sem ? 'selected' : '' ?>><?= e($sem) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="set-ed-field-grid-2">
            <div>
              <label class="set-ed-label" for="set_designated_custodian">Designated Property Custodian</label>
              <input type="text" id="set_designated_custodian" name="designated_custodian" class="set-ed-input" value="<?= e($settings['designated_custodian']) ?>" required>
            </div>
            <div>
              <label class="set-ed-label" for="set_office_hours">Office Operating Hours</label>
              <input type="text" id="set_office_hours" name="office_hours" class="set-ed-input" value="<?= e($settings['office_hours']) ?>" required>
            </div>
          </div>

          <div>
            <label class="set-ed-label" for="set_custodian_contact">Custodian Desk Contact Info</label>
            <input type="text" id="set_custodian_contact" name="custodian_contact" class="set-ed-input" value="<?= e($settings['custodian_contact']) ?>">
            <div class="set-ed-helper">Displayed on borrow slips and overdue notifications.</div>
          </div>
        </div>
      </div>

      <!-- Card 2: Penalty & Accountability Configuration -->
      <div class="set-ed-card">
        <div class="set-ed-card-head">
          <div>
            <h3 class="set-ed-card-title">
              <span style="color:#D97706; display:inline-flex;"><?= icon('alert', 16) ?></span>
              Penalty &amp; Accountability Policy
            </h3>
            <div class="set-ed-card-sub">Default overdue grace windows and official accountability terms.</div>
          </div>
        </div>
        <div class="set-ed-card-body">
          <div class="set-ed-field-grid-2">
            <div>
              <label class="set-ed-label" for="set_overdue_grace_minutes">Overdue Grace Period (Minutes)</label>
              <input type="number" id="set_overdue_grace_minutes" name="overdue_grace_minutes" min="0" max="120" class="set-ed-input" value="<?= (int)$settings['overdue_grace_minutes'] ?>">
            </div>
            <div>
              <label class="set-ed-label" for="set_default_overdue_sanction">Default Overdue Sanction</label>
              <select id="set_default_overdue_sanction" name="default_overdue_sanction" class="set-ed-select">
                <?php foreach ([
                    'Warning / First Offense Notice',
                    'Temporary Borrowing Suspension',
                    'Repair / Replacement Required',
                    'Property Office Assessment / Fee'
                ] as $sanc): ?>
                  <option value="<?= e($sanc) ?>" <?= $settings['default_overdue_sanction'] === $sanc ? 'selected' : '' ?>><?= e($sanc) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div>
            <label class="set-ed-label" for="set_penalty_policy_notice">Official Penalty &amp; Accountability Notice</label>
            <textarea id="set_penalty_policy_notice" name="penalty_policy_notice" class="set-ed-textarea" rows="4" required><?= e($settings['penalty_policy_notice']) ?></textarea>
            <div class="set-ed-helper">Displayed on borrowing terms and printed campus compliance reports.</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Right Column: Borrowing Limits & Workflow Switches -->
    <div class="set-ed-col">
      <div class="set-ed-card">
        <div class="set-ed-card-head">
          <div>
            <h3 class="set-ed-card-title">
              <span style="color:#152B52; display:inline-flex;"><?= icon('clock', 16) ?></span>
              Borrowing &amp; Walk-in Rules
            </h3>
            <div class="set-ed-card-sub">Duration caps, item quotas, and approval workflow controls.</div>
          </div>
        </div>
        <div class="set-ed-card-body">
          <div class="set-ed-field-grid-3">
            <div>
              <label class="set-ed-label" for="set_max_borrow_hours">Standard Max (Hrs)</label>
              <input type="number" id="set_max_borrow_hours" name="max_borrow_hours" min="1" max="168" class="set-ed-input" value="<?= (int)$settings['max_borrow_hours'] ?>" required>
            </div>
            <div>
              <label class="set-ed-label" for="set_walkin_max_hours">Walk-in Max (Hrs)</label>
              <input type="number" id="set_walkin_max_hours" name="walkin_max_hours" min="1" max="24" class="set-ed-input" value="<?= (int)$settings['walkin_max_hours'] ?>" required>
            </div>
            <div>
              <label class="set-ed-label" for="set_max_active_requests">Max Active / User</label>
              <input type="number" id="set_max_active_requests" name="max_active_requests" min="1" max="20" class="set-ed-input" value="<?= (int)$settings['max_active_requests'] ?>" required>
            </div>
          </div>

          <div class="set-ed-toggle-list">
            <label class="set-ed-toggle-row" for="set_enforce_faculty_approval">
              <div>
                <div class="set-ed-toggle-title">Enforce Faculty Endorsement</div>
                <div class="set-ed-toggle-desc">Requires faculty review on student requests for restricted lab/AV items prior to custodian release.</div>
              </div>
              <span class="set-ed-switch">
                <input type="checkbox" id="set_enforce_faculty_approval" name="enforce_faculty_approval" value="1" <?= $settings['enforce_faculty_approval'] === '1' ? 'checked' : '' ?>>
                <span class="set-ed-switch-track"></span>
              </span>
            </label>

            <label class="set-ed-toggle-row" for="set_allow_walkin_borrowing">
              <div>
                <div class="set-ed-toggle-title">Enable Quick Walk-in / Temporary Borrowing</div>
                <div class="set-ed-toggle-desc">Allows the Property Custodian to log counter checkouts and 1-click returns for keys, remotes, and cables.</div>
              </div>
              <span class="set-ed-switch">
                <input type="checkbox" id="set_allow_walkin_borrowing" name="allow_walkin_borrowing" value="1" <?= $settings['allow_walkin_borrowing'] === '1' ? 'checked' : '' ?>>
                <span class="set-ed-switch-track"></span>
              </span>
            </label>

            <label class="set-ed-toggle-row" for="set_block_unsettled_penalty">
              <div>
                <div class="set-ed-toggle-title">Flag Borrowers with Unsettled Penalties</div>
                <div class="set-ed-toggle-desc">Surfaces a warning to the custodian when a borrower holds an active Pending Assessment or Assessed violation.</div>
              </div>
              <span class="set-ed-switch">
                <input type="checkbox" id="set_block_unsettled_penalty" name="block_unsettled_penalty" value="1" <?= $settings['block_unsettled_penalty'] === '1' ? 'checked' : '' ?>>
                <span class="set-ed-switch-track"></span>
              </span>
            </label>
          </div>
        </div>
      </div>
    </div>
  </div>
</form>

<!-- Restore Defaults Confirmation Modal -->
<div id="resetDefaultsModal" class="modal-backdrop" style="display:none; position:fixed; inset:0; background:rgba(8,12,22,0.55); z-index:1000; align-items:center; justify-content:center; padding:16px;" onclick="if(event.target===this) closeResetDefaultsModal()">
  <div class="modal no-visible-scrollbar" style="background:#FFFFFF; border-radius:14px; max-width:440px; width:100%; overflow:hidden; box-shadow:0 24px 50px rgba(8,12,22,0.28); border:1px solid #E2E8F0;" onclick="event.stopPropagation()">
    <div style="background:linear-gradient(135deg, #080C16 0%, #152B52 100%); padding:16px 20px; border-bottom:2.5px solid #F5B82E; display:flex; align-items:center; justify-content:space-between;">
      <div style="display:flex; align-items:center; gap:9px; color:#FFFFFF; font-weight:700; font-size:14.5px;">
        <span style="color:#F5B82E; display:inline-flex;"><?= icon('history', 16) ?></span>
        Restore Default Settings
      </div>
      <button type="button" onclick="closeResetDefaultsModal()" style="background:rgba(255,255,255,0.12); border:none; color:#FFFFFF; width:28px; height:28px; border-radius:7px; cursor:pointer; display:inline-flex; align-items:center; justify-content:center;" aria-label="Close">
        <?= icon('x', 15) ?>
      </button>
    </div>
    <div style="padding:18px 20px;">
      <p style="margin:0; font-size:13px; color:#334155; line-height:1.55;">
        This will restore all campus identity fields, borrowing limits, workflow switches, and penalty notices back to the default <strong>USTP Jasaan Campus</strong> configuration.
      </p>
      <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:18px; padding-top:14px; border-top:1px solid #F1F5F9;">
        <button type="button" class="set-ed-btn-ghost" onclick="closeResetDefaultsModal()">Cancel</button>
        <button type="button" id="confirmResetBtn" class="set-ed-btn-primary" onclick="confirmResetDefaultsAjax()">
          Restore Defaults
        </button>
      </div>
    </div>
  </div>
</div>

<script>
function applySettingsToForm(data) {
  if (!data) return;
  var textKeys = [
    'campus_name', 'office_unit', 'academic_year', 'semester',
    'designated_custodian', 'office_hours', 'custodian_contact',
    'max_borrow_hours', 'walkin_max_hours', 'max_active_requests',
    'overdue_grace_minutes', 'default_overdue_sanction', 'penalty_policy_notice'
  ];
  textKeys.forEach(function(key) {
    var el = document.getElementById('set_' + key);
    if (el && typeof data[key] !== 'undefined') {
      el.value = data[key];
    }
  });
  var toggleKeys = ['enforce_faculty_approval', 'allow_walkin_borrowing', 'block_unsettled_penalty'];
  toggleKeys.forEach(function(key) {
    var el = document.getElementById('set_' + key);
    if (el && typeof data[key] !== 'undefined') {
      el.checked = (String(data[key]) === '1');
    }
  });
}

function updateMetaDisplay(updatedAtFmt, updatedBy) {
  var atEl = document.getElementById('setUpdatedAtText');
  var byEl = document.getElementById('setUpdatedByText');
  if (atEl && updatedAtFmt) atEl.textContent = updatedAtFmt;
  if (byEl && updatedBy) byEl.textContent = updatedBy;
}

function submitSettingsAjax(e) {
  if (e) e.preventDefault();
  var form = document.getElementById('systemSettingsForm');
  var btn = document.getElementById('saveSettingsBtn');
  if (!form || !btn) return true;

  if (window.CEMS && typeof CEMS.setBtnLoading === 'function') {
    CEMS.setBtnLoading(btn, true, 'Saving...');
  } else {
    btn.disabled = true;
  }

  var fd = new FormData(form);
  fd.set('action', 'save_settings');
  fd.set('ajax', '1');

  fetch('settings.php', {
    method: 'POST',
    body: fd,
    headers: { 'X-Requested-With': 'XMLHttpRequest' }
  })
  .then(function(res) { return res.json(); })
  .then(function(json) {
    if (json && json.success) {
      updateMetaDisplay(json.updated_at_fmt, json.updated_by);
      if (json.settings) applySettingsToForm(json.settings);
      if (window.CEMS && typeof CEMS.toast === 'function') {
        CEMS.toast(json.message || 'System configuration saved successfully.', 'success');
      }
    } else {
      if (window.CEMS && typeof CEMS.toast === 'function') {
        CEMS.toast((json && json.message) || 'Failed to save system settings.', 'error');
      }
    }
  })
  .catch(function() {
    if (window.CEMS && typeof CEMS.toast === 'function') {
      CEMS.toast('Network error while saving settings.', 'error');
    }
  })
  .finally(function() {
    if (window.CEMS && typeof CEMS.setBtnLoading === 'function') {
      CEMS.setBtnLoading(btn, false);
    } else {
      btn.disabled = false;
    }
  });

  return false;
}

function openResetDefaultsModal() {
  var m = document.getElementById('resetDefaultsModal');
  if (m) m.style.display = 'flex';
}

function closeResetDefaultsModal() {
  var m = document.getElementById('resetDefaultsModal');
  if (m) m.style.display = 'none';
}

function confirmResetDefaultsAjax() {
  var btn = document.getElementById('confirmResetBtn');
  if (!btn) return;

  if (window.CEMS && typeof CEMS.setBtnLoading === 'function') {
    CEMS.setBtnLoading(btn, true, 'Restoring...');
  } else {
    btn.disabled = true;
  }

  var fd = new FormData();
  fd.set('action', 'reset_defaults');
  fd.set('ajax', '1');

  fetch('settings.php', {
    method: 'POST',
    body: fd,
    headers: { 'X-Requested-With': 'XMLHttpRequest' }
  })
  .then(function(res) { return res.json(); })
  .then(function(json) {
    closeResetDefaultsModal();
    if (json && json.success) {
      updateMetaDisplay(json.updated_at_fmt, json.updated_by);
      if (json.settings) applySettingsToForm(json.settings);
      if (window.CEMS && typeof CEMS.toast === 'function') {
        CEMS.toast(json.message || 'Default settings restored.', 'success');
      }
    } else {
      if (window.CEMS && typeof CEMS.toast === 'function') {
        CEMS.toast((json && json.message) || 'Failed to restore defaults.', 'error');
      }
    }
  })
  .catch(function() {
    closeResetDefaultsModal();
    if (window.CEMS && typeof CEMS.toast === 'function') {
      CEMS.toast('Network error while restoring defaults.', 'error');
    }
  })
  .finally(function() {
    if (window.CEMS && typeof CEMS.setBtnLoading === 'function') {
      CEMS.setBtnLoading(btn, false);
    } else {
      btn.disabled = false;
    }
  });
}

document.addEventListener('DOMContentLoaded', function() {
  var phpMsg = <?= json_encode($message) ?>;
  var phpErr = <?= json_encode($error) ?>;
  if (phpMsg && window.CEMS && typeof CEMS.toast === 'function') {
    CEMS.toast(phpMsg, 'success');
  }
  if (phpErr && window.CEMS && typeof CEMS.toast === 'function') {
    CEMS.toast(phpErr, 'error');
  }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
