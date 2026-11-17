<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
$adminActor = requireRole(['admin']);

$activeTab = 'users';
$useEditorialShell = true;
$editorialTopbarTitle = 'User Management';

$pdo = getDBConnection();
$error = '';
$success = '';

// Handle Add User Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    requireCsrfToken();
    $action = $_POST['action'];
    $school_id = trim($_POST['school_id'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $rawPhone = preg_replace('/\D+/', '', trim($_POST['phone'] ?? ''));
    if (strpos($rawPhone, '639') === 0 && strlen($rawPhone) >= 12) {
        $rawPhone = substr($rawPhone, 2);
    } elseif (strpos($rawPhone, '09') === 0 && strlen($rawPhone) >= 11) {
        $rawPhone = substr($rawPhone, 1);
    }
    $phone = ($rawPhone !== '') ? ('+63' . substr($rawPhone, 0, 10)) : '';
    $password = trim($_POST['password'] ?? '');
    $role = trim($_POST['role'] ?? 'student');
    $validRoles = ['student', 'faculty', 'custodian', 'admin'];
    $department = trim($_POST['department'] ?? '');
    $year_level = trim($_POST['year_level'] ?? '');
    $section = trim($_POST['section'] ?? '');
    $fallback_section = trim($year_level . ' - ' . $section, ' -');
    if ($fallback_section === '-') $fallback_section = '';

    // Year and Section only apply to students
    if ($role !== 'student') {
        $year_level = null;
        $section = null;
    } else {
        if (!empty($section) && strpos($section, ' - ') !== false) {
            $parts = explode(' - ', $section);
            if (empty($year_level)) $year_level = trim($parts[0]);
            $section = trim($parts[1]);
        }
    }

    if ($action === 'add_user') {
        if (empty($school_id) || empty($name) || empty($email) || empty($password)) {
            $error = 'Please fill in all required fields.';
        } elseif (!in_array($role, $validRoles, true)) {
            $error = 'Invalid user role selected.';
        } elseif ($pdo) {
            try {
                $stmt = $pdo->prepare("SELECT * FROM users WHERE school_id = ? OR email = ?");
                $stmt->execute([$school_id, $email]);
                if ($stmt->fetch()) {
                    $error = 'School ID or Email is already registered.';
                } else {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $insert = $pdo->prepare("INSERT INTO users (school_id, full_name, email, phone, password, role, department, year_level, section, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");
                    $insert->execute([$school_id, $name, $email, $phone, $hashed_password, $role, $department, $year_level, $section]);
                    $newUid = (int)$pdo->lastInsertId();
                    recordAuditLog(
                        $pdo,
                        $adminActor,
                        'user',
                        'USER_CREATE',
                        'user',
                        $newUid,
                        $school_id . ' — ' . $name,
                        'Created ' . $role . ' account (' . $email . ')'
                    );
                    $success = 'User account created successfully.';
                }
            } catch (PDOException $e) {
                $error = formatSafeError($e, 'Failed to create user account. Please try again.');
            }
        }
    } elseif ($action === 'edit_user') {
        $user_id = (int)($_POST['user_id'] ?? 0);
        if (!in_array($role, $validRoles, true)) {
            $error = 'Invalid user role selected.';
        } elseif ($user_id > 0 && $pdo) {
            try {
                $prevStmt = $pdo->prepare("SELECT school_id, full_name, role FROM users WHERE id = ?");
                $prevStmt->execute([$user_id]);
                $prevUser = $prevStmt->fetch();

                $update = $pdo->prepare("UPDATE users SET full_name=?, email=?, phone=?, role=?, department=?, year_level=?, section=? WHERE id=?");
                $update->execute([$name, $email, $phone, $role, $department, $year_level, $section, $user_id]);
                if (!empty($password)) {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $pdo->prepare("UPDATE users SET password=? WHERE id=?")->execute([$hashed_password, $user_id]);
                }
                if ($user_id === (int)($_SESSION['user']['id'] ?? 0)) {
                    $_SESSION['user']['name']       = $name;
                    $_SESSION['user']['full_name']  = $name;
                    $_SESSION['user']['email']      = $email;
                    $_SESSION['user']['phone']      = $phone;
                    $_SESSION['user']['role']       = $role;
                    $_SESSION['user']['department'] = $department;
                    $_SESSION['user']['year_level'] = $year_level;
                    $_SESSION['user']['section']    = $section;
                }
                $uLabel = ($prevUser['school_id'] ?? ('ID #' . $user_id)) . ' — ' . $name;
                $roleNote = ($prevUser && ($prevUser['role'] ?? '') !== $role) ? ('Role changed: ' . $prevUser['role'] . ' -> ' . $role) : ('Updated profile/details (' . $role . ')');
                if (!empty($password)) {
                    $roleNote .= '; password reset';
                }
                recordAuditLog($pdo, $adminActor, 'user', 'USER_UPDATE', 'user', $user_id, $uLabel, $roleNote);
                $success = 'User updated successfully.';
            } catch (PDOException $e) {
                $error = formatSafeError($e, 'Failed to update user account. Please try again.');
            }
        }
    } elseif ($action === 'toggle_status') {
        $user_id = (int)($_POST['user_id'] ?? 0);
        $new_status = ($_POST['new_status'] ?? '') === 'deactivated' ? 'deactivated' : 'active';
        $cur = currentUser();
        if ($user_id === (int)$cur['id'] && $new_status === 'deactivated') {
            $error = 'You cannot deactivate your own administrator account.';
        } elseif ($user_id > 0 && $pdo) {
            try {
                $tStmt = $pdo->prepare("SELECT school_id, full_name, role FROM users WHERE id = ?");
                $tStmt->execute([$user_id]);
                $tUser = $tStmt->fetch();

                $stmt = $pdo->prepare("UPDATE users SET status = ? WHERE id = ?");
                $stmt->execute([$new_status, $user_id]);
                $uLabel = $tUser ? ($tUser['school_id'] . ' — ' . $tUser['full_name']) : ('User #' . $user_id);
                recordAuditLog($pdo, $adminActor, 'user', 'USER_STATUS_CHANGE', 'user', $user_id, $uLabel, 'Account status set to ' . $new_status);
                $success = 'User account has been ' . ($new_status === 'deactivated' ? 'deactivated' : 'reactivated') . ' successfully.';
            } catch (PDOException $e) {
                $error = formatSafeError($e, 'Failed to update user status. Please try again.');
            }
        }
    } elseif ($action === 'delete_user') {
        $user_id = (int)($_POST['user_id'] ?? 0);
        $cur = currentUser();
        if ($user_id === (int)$cur['id']) {
            $error = 'You cannot delete your own administrator account.';
        } elseif ($user_id > 0 && $pdo) {
            try {
                $dStmt = $pdo->prepare("SELECT school_id, full_name, role FROM users WHERE id = ?");
                $dStmt->execute([$user_id]);
                $dUser = $dStmt->fetch();

                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $uLabel = $dUser ? ($dUser['school_id'] . ' — ' . $dUser['full_name']) : ('User #' . $user_id);
                recordAuditLog($pdo, $adminActor, 'user', 'USER_DELETE', 'user', $user_id, $uLabel, 'Deleted ' . ($dUser['role'] ?? 'user') . ' account');
                $success = 'User account deleted successfully.';
            } catch (PDOException $e) {
                $safeMsg = formatSafeError($e, 'Failed to delete user. Please try again.');
                $error = ((string)$e->getCode() === '23000')
                    ? 'Cannot delete this record because it has related borrowing transactions. Consider deactivating it instead.'
                    : $safeMsg;
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';

// Fetch Users (loaded for instant real-time client-side search)
$users = [];

if ($pdo) {
    try {
        $sql = "SELECT * FROM users ORDER BY id DESC";
        $stmt = $pdo->query($sql);
        while ($row = $stmt->fetch()) {
            $y = $row['year_level'] ?? '';
            $s = $row['section'] ?? '';
            if (!empty($s) && strpos($s, ' - ') !== false) {
                $p = explode(' - ', $s);
                if (empty($y)) $y = trim($p[0]);
                $s = trim($p[1]);
            }
            $users[] = [
                'id' => $row['id'],
                'school_id' => $row['school_id'],
                'name' => $row['full_name'],
                'email' => $row['email'],
                'role' => $row['role'],
                'department' => $row['department'],
                'year_level' => $y,
                'section' => $s,
                'status' => $row['status'],
                'phone' => $row['phone'] ?? 'N/A',
                'profile_photo' => $row['profile_photo'] ?? ''
            ];
        }
    } catch (PDOException $e) {
        $users = [];
    }
} else {
    $users = [];
}

$countTotal    = count($users);
$countActive   = 0;
$countStudents = 0;
$countStaff    = 0;
foreach ($users as $usrRow) {
    if (($usrRow['status'] ?? '') === 'active') $countActive++;
    if (($usrRow['role'] ?? '') === 'student') {
        $countStudents++;
    } else {
        $countStaff++;
    }
}
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pages/users.css?v=<?= filemtime(__DIR__ . '/../assets/css/pages/users.css') ?>">

<div class="um-shell">
  <?php if ($error): ?>
    <div class="alert alert-danger" style="margin:0; padding:10px 14px; border-radius:9px; font-size:12.5px;"><?= e($error) ?></div>
  <?php endif; ?>
  <?php if ($success): ?>
    <div class="alert badge-available" style="margin:0; padding:10px 14px; border-radius:9px; font-size:12.5px; color:var(--success); background:#f0fdf4; border:1px solid #bbf7d0;"><?= e($success) ?></div>
  <?php endif; ?>

  <!-- Search + Role Filter Pills + Add User -->
  <div class="um-toolbar">
    <div class="um-toolbar-left">
      <div class="um-search-box">
        <span style="color:#64748B;display:inline-flex;"><?= icon('search', 14) ?></span>
        <input type="text" id="userSearchInput" placeholder="Search name, ID, email, department..." oninput="filterUsersList()" onkeydown="if(event.key==='Enter') event.preventDefault();" autocomplete="off">
        <span class="um-kbd">Ctrl K</span>
      </div>

      <select id="userRoleSelect" class="um-role-select" onchange="filterUsersList()" aria-label="Filter by role">
        <option value="">All Roles</option>
        <option value="student">Student</option>
        <option value="faculty">Faculty</option>
        <option value="custodian">Custodian</option>
        <option value="admin">Admin</option>
      </select>
    </div>

    <button type="button" class="um-add-btn" onclick="openAddUserModal()">
      <?= icon('plus', 14) ?>
      <span>Add User</span>
    </button>
  </div>

  <!-- Compact 4-Metric Strip -->
  <div class="um-kpi-strip">
    <div class="um-kpi-mini">
      <span class="lbl">Total Accounts</span>
      <span class="val"><?= number_format($countTotal) ?></span>
    </div>
    <div class="um-kpi-mini">
      <span class="lbl">Active Status</span>
      <span class="val" style="color:#15803D;"><?= number_format($countActive) ?></span>
    </div>
    <div class="um-kpi-mini">
      <span class="lbl">Students</span>
      <span class="val"><?= number_format($countStudents) ?></span>
    </div>
    <div class="um-kpi-mini">
      <span class="lbl">Faculty &amp; Staff</span>
      <span class="val"><?= number_format($countStaff) ?></span>
    </div>
  </div>

  <!-- Consolidated 7-Column Table Card (Fits Desktop Cleanly Without Horizontal Scroll) -->
  <div class="um-table-card">
    <div class="um-table-scroll no-visible-scrollbar">
      <table class="um-table">
        <thead>
          <tr>
            <th>User</th>
            <th>School ID</th>
            <th>Role</th>
            <th>Academic / Dept</th>
            <th>Phone</th>
            <th>Status</th>
            <th style="text-align:right;">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($users) > 0): ?>
            <?php foreach ($users as $u):
              $roleKey = strtolower($u['role']);
              $roleBadgeCls = 'um-role-' . (in_array($roleKey, ['admin','custodian','faculty','student'], true) ? $roleKey : 'student');
              $deptText = trim((string)($u['department'] ?? ''));
              $yLvl = trim((string)($u['year_level'] ?? ''));
              $secVal = trim((string)($u['section'] ?? ''));
              $yrSecItems = [];
              if ($yLvl !== '') $yrSecItems[] = $yLvl . ' Year';
              if ($secVal !== '') $yrSecItems[] = 'Sec ' . $secVal;
              $yrSecText = ($roleKey === 'student' && !empty($yrSecItems)) ? implode(' · ', $yrSecItems) : '';
              $userSearchText = strtolower(trim(($u['school_id'] ?? '') . ' ' . ($u['name'] ?? '') . ' ' . ($u['email'] ?? '') . ' ' . $deptText . ' ' . $roleKey . ' ' . ($u['phone'] ?? '') . ' ' . ($u['status'] ?? '')));
            ?>
              <tr class="user-row" data-role="<?= e($roleKey) ?>" data-search="<?= htmlspecialchars($userSearchText, ENT_QUOTES, 'UTF-8') ?>" onclick='openEditUserModal(<?= htmlspecialchars(json_encode($u), ENT_QUOTES, 'UTF-8') ?>)'>
                <td>
                  <div class="um-user-cell">
                    <?php
                      $uPhotoRel = trim((string)($u['profile_photo'] ?? ''));
                      $uHasPhoto = ($uPhotoRel !== '' && is_file(__DIR__ . '/../' . $uPhotoRel));
                      $uPhotoUrl = $uHasPhoto ? (BASE_URL . $uPhotoRel . '?v=' . @filemtime(__DIR__ . '/../' . $uPhotoRel)) : '';
                    ?>
                    <?php if ($uHasPhoto): ?>
                      <span class="um-avatar" style="overflow:hidden;padding:0;"><img src="<?= e($uPhotoUrl) ?>" alt="<?= e($u['name']) ?>" style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:block;"></span>
                    <?php else: ?>
                      <span class="um-avatar"><?= strtoupper(substr($u['name'], 0, 1)) ?></span>
                    <?php endif; ?>
                    <div class="um-user-meta">
                      <div class="um-user-name" title="<?= e($u['name']) ?>"><?= e($u['name']) ?></div>
                      <div class="um-user-email" title="<?= e($u['email']) ?>"><?= e($u['email']) ?></div>
                    </div>
                  </div>
                </td>
                <td><span class="um-id-pill"><?= e($u['school_id']) ?></span></td>
                <td><span class="um-role-badge <?= $roleBadgeCls ?>"><?= e($u['role']) ?></span></td>
                <td>
                  <div class="um-acad-main"><?= e($deptText !== '' ? $deptText : '—') ?></div>
                  <?php if ($yrSecText !== ''): ?>
                    <div class="um-acad-sub"><?= e($yrSecText) ?></div>
                  <?php endif; ?>
                </td>
                <td><span class="um-phone"><?= e(!empty($u['phone']) && $u['phone'] !== 'N/A' ? $u['phone'] : '—') ?></span></td>
                <?php $isAct = ($u['status'] === 'active'); $isSelf = ((int)$user['id'] === (int)$u['id']); ?>
                <td onclick="event.stopPropagation();">
                  <form method="post" action="users.php" class="um-status-wrap" style="margin:0;">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="toggle_status">
                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                    <input type="hidden" name="new_status" value="<?= $isAct ? 'deactivated' : 'active' ?>">
                    <span class="um-status-lbl <?= $isAct ? '' : 'is-off' ?>"><?= $isAct ? 'Active' : 'Inactive' ?></span>
                    <button type="submit"
                            class="um-switch <?= $isAct ? 'is-on' : '' ?>"
                            role="switch"
                            aria-checked="<?= $isAct ? 'true' : 'false' ?>"
                            title="<?= $isSelf ? 'Current account cannot be deactivated' : ($isAct ? 'Click to deactivate account' : 'Click to reactivate account') ?>"
                            <?= $isSelf ? 'disabled' : '' ?>></button>
                  </form>
                </td>
                <td style="text-align:right;" onclick="event.stopPropagation();">
                  <div class="um-actions">
                    <button type="button" class="um-btn-xs" title="Edit user" onclick='openEditUserModal(<?= htmlspecialchars(json_encode($u), ENT_QUOTES, 'UTF-8') ?>)'>
                      <?= icon('edit', 12) ?>
                      <span>Edit</span>
                    </button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="7" style="text-align: center; padding: 28px; color: #64748b;">No users registered yet.</td>
            </tr>
          <?php endif; ?>
          <tr id="userNoMatches" style="display:none;">
            <td colspan="7" style="text-align: center; padding: 28px; color: #64748b;">No users found matching your search.</td>
          </tr>
        </tbody>
      </table>
    </div>
    <div id="userPagination" class="um-pag-bar" style="display:none;">
      <div id="userPaginationInfo">Page 1 of 1</div>
      <div class="um-pag-chevrons" id="userPaginationButtons"></div>
    </div>
  </div>
</div>

<!-- Edit User Modal -->
<div id="editUserModal" class="modal-overlay" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:999; align-items:center; justify-content:center;">
    <div class="modal-content no-visible-scrollbar" style="background:#fff; width:100%; max-width:500px; border-radius:12px; padding:20px; box-shadow:0 16px 40px rgba(8,12,22,0.24); max-height:90vh; overflow-y:auto;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px;">
            <h2 style="margin:0; font-size:18px; color:var(--navy);">Edit User</h2>
            <button type="button" onclick="closeEditUserModal()" style="background:none; border:none; cursor:pointer; color:#64748b;"><?= icon('x', 20) ?></button>
        </div>
        
        <form method="post" action="users.php">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="edit_user">
          <input type="hidden" id="edit_user_id" name="user_id" value="">
          
          <div class="form-group">
            <label class="form-label" for="edit_school_id">School ID (Read Only)</label>
            <input type="text" id="edit_school_id" name="school_id" class="form-control" readonly style="background:#f1f5f9;">
          </div>
          
          <div class="form-group">
            <label class="form-label" for="edit_name">Full Name</label>
            <input type="text" id="edit_name" name="name" class="form-control" required>
          </div>
          
          <div class="form-group">
            <label class="form-label" for="edit_email">Email Address</label>
            <input type="email" id="edit_email" name="email" class="form-control" required>
          </div>

          <div class="form-group">
            <label class="form-label" for="edit_phone">Phone Number</label>
            <div style="display:flex; align-items:stretch;">
              <span style="display:inline-flex; align-items:center; padding:0 12px; background:#f1f5f9; border:1px solid #cbd5e1; border-right:none; border-radius:8px 0 0 8px; font-weight:800; color:#152B52; font-family:'JetBrains Mono', monospace; font-size:13.5px; user-select:none;">+63</span>
              <input type="text" id="edit_phone" name="phone" class="form-control" placeholder="9123456789" maxlength="10" inputmode="numeric" pattern="9[0-9]{9}" title="Enter the 10-digit mobile number starting with 9 (e.g. 9388875484)" oninput="sanitizeLocalPhoneInput(this)" style="border-radius:0 8px 8px 0; font-family:'JetBrains Mono', monospace;">
            </div>
          </div>

          <div class="form-group">
            <label class="form-label" for="edit_password">New Password (leave blank to keep current)</label>
            <input type="password" id="edit_password" name="password" class="form-control">
          </div>

          <div class="form-group">
            <label class="form-label" for="edit_role">User Role</label>
            <select id="edit_role" name="role" class="form-control" style="background:#fff;" onchange="toggleEditModalFields(this.value)">
                <option value="student">Student</option>
                <option value="faculty">Faculty</option>
                <option value="custodian">Custodian</option>
                <option value="admin">Administrator</option>
            </select>
          </div>

          <div id="edit-modal-academic-fields">
            <div class="form-group">
                <label class="form-label" for="edit_department">Department / Program</label>
                <input type="text" id="edit_department" name="department" class="form-control">
            </div>
            
            <div id="edit-modal-year-section-wrap" style="display:flex; gap:15px;">
                <div class="form-group" style="flex:1;">
                    <label class="form-label" for="edit_year_level">Year Level</label>
                    <select id="edit_year_level" name="year_level" class="form-control" style="background:#fff;">
                        <option value="">-- Select Year --</option>
                        <option value="1st">1st Year</option>
                        <option value="2nd">2nd Year</option>
                        <option value="3rd">3rd Year</option>
                        <option value="4th">4th Year</option>
                    </select>
                </div>
                
                <div class="form-group" style="flex:1;">
                    <label class="form-label" for="edit_section">Section</label>
                    <select id="edit_section" name="section" class="form-control" style="background:#fff;">
                        <option value="">-- Select Section --</option>
                        <option value="A">Section A</option>
                        <option value="B">Section B</option>
                        <option value="C">Section C</option>
                        <option value="D">Section D</option>
                    </select>
                </div>
            </div>
          </div>

          <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:20px;">
            <button type="button" class="btn btn-ghost" onclick="closeEditUserModal()">Cancel</button>
            <button type="submit" class="btn btn-primary">Save Changes</button>
          </div>
        </form>
    </div>
</div>
<!-- Add User Modal overlay and content -->
<div id="addUserModal" class="modal-overlay" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:999; align-items:center; justify-content:center;">
    <div class="modal-content no-visible-scrollbar" style="background:#fff; width:100%; max-width:500px; border-radius:12px; padding:20px; box-shadow:0 16px 40px rgba(8,12,22,0.24); max-height:90vh; overflow-y:auto;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px;">
            <h2 style="margin:0; font-size:18px; color:var(--navy);">Add New User</h2>
            <button type="button" onclick="closeAddUserModal()" style="background:none; border:none; cursor:pointer; color:#64748b;"><?= icon('x', 20) ?></button>
        </div>
        
        <form method="post" action="users.php">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="add_user">
          <div class="form-group">
            <label class="form-label" for="school_id">School ID</label>
            <input type="text" id="school_id" name="school_id" class="form-control" placeholder="e.g., 2023-30192" required>
          </div>
          
          <div class="form-group">
            <label class="form-label" for="name">Full Name</label>
            <input type="text" id="name" name="name" class="form-control" required>
          </div>
          
          <div class="form-group">
            <label class="form-label" for="email">Email Address</label>
            <input type="email" id="email" name="email" class="form-control" required>
          </div>

          <div class="form-group">
            <label class="form-label" for="phone">Phone Number</label>
            <div style="display:flex; align-items:stretch;">
              <span style="display:inline-flex; align-items:center; padding:0 12px; background:#f1f5f9; border:1px solid #cbd5e1; border-right:none; border-radius:8px 0 0 8px; font-weight:800; color:#152B52; font-family:'JetBrains Mono', monospace; font-size:13.5px; user-select:none;">+63</span>
              <input type="text" id="phone" name="phone" class="form-control" placeholder="9123456789" maxlength="10" inputmode="numeric" pattern="9[0-9]{9}" title="Enter the 10-digit mobile number starting with 9 (e.g. 9388875484)" oninput="sanitizeLocalPhoneInput(this)" style="border-radius:0 8px 8px 0; font-family:'JetBrains Mono', monospace;">
            </div>
          </div>

          <div class="form-group">
            <label class="form-label" for="password">Temporary Password</label>
            <input type="password" id="password" name="password" class="form-control" value="password" required>
          </div>

          <div class="form-group">
            <label class="form-label" for="role">User Role</label>
            <select id="role" name="role" class="form-control" style="background:#fff;" onchange="toggleModalFields(this.value)">
                <option value="student">Student</option>
                <option value="faculty">Faculty</option>
                <option value="custodian">Custodian</option>
                <option value="admin">Administrator</option>
            </select>
          </div>

          <!-- Department, Year, Section -->
          <div id="modal-academic-fields">
            <div class="form-group">
                <label class="form-label" for="department">Department / Program</label>
                <select id="department" name="department" class="form-control" style="background:#fff;">
                    <option value="">-- Select Department --</option>
                    <option value="BS IT">BS Information Technology (BS IT)</option>
                    <option value="BS NAME">BS Naval Architecture and Marine Engineering (BS NAME)</option>
                    <option value="BS MET">BS Marine Engineering Technology (BS MET)</option>
                    <option value="BS TCM">BS Technology Communication Management (BS TCM)</option>
                    <option value="BS ESM">BS Energy Systems Management (BS ESM)</option>
                </select>
            </div>
            
            <div id="modal-year-section-wrap" style="display:flex; gap:15px;">
                <div class="form-group" style="flex:1;">
                    <label class="form-label" for="year_level">Year Level</label>
                    <select id="year_level" name="year_level" class="form-control" style="background:#fff;">
                        <option value="">-- Select Year --</option>
                        <option value="1st">1st Year</option>
                        <option value="2nd">2nd Year</option>
                        <option value="3rd">3rd Year</option>
                        <option value="4th">4th Year</option>
                    </select>
                </div>
                
                <div class="form-group" style="flex:1;">
                    <label class="form-label" for="section">Section</label>
                    <select id="section" name="section" class="form-control" style="background:#fff;">
                        <option value="">-- Select Section --</option>
                        <option value="A">Section A</option>
                        <option value="B">Section B</option>
                        <option value="C">Section C</option>
                        <option value="D">Section D</option>
                    </select>
                </div>
            </div>
          </div>

          <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:20px;">
            <button type="button" class="btn btn-ghost" onclick="closeAddUserModal()">Cancel</button>
            <button type="submit" class="btn btn-primary">Create Account</button>
          </div>
        </form>
    </div>
</div>

<script src="<?= BASE_URL ?>assets/js/pages/users.js?v=<?= filemtime(__DIR__ . '/../assets/js/pages/users.js') ?>"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>







