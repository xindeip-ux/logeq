<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/services/profile_service.php';
requireLogin();

$activeTab = 'profile';
$pdo = getDBConnection();
$sessionUser = currentUser();
$uid = (int)($sessionUser['id'] ?? 0);
$isAdminEditorial = in_array(($sessionUser['role'] ?? ''), ['admin', 'custodian', 'faculty', 'student'], true);
if ($isAdminEditorial) {
    $useEditorialShell = true;
    $editorialTopbarTitle = 'My Profile';
}

$message = $_GET['msg'] ?? '';
$error = handleProfilePost($pdo, $uid, $sessionUser);

require_once __DIR__ . '/../includes/header.php';
extract(loadAndHandleUserProfile($pdo, $uid, $sessionUser));
?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pages/profile.css?v=<?= filemtime(__DIR__ . '/../assets/css/pages/profile.css') ?>">
  <div class="prof-ed-stack">
    <!-- Card 1: Profile Summary & Avatar Photo -->
    <div class="prof-ed-card">
      <div class="prof-ed-summary-row">
        <div class="prof-ed-summary-left">
          <button type="button" id="profEdAvatarDisplay" class="prof-ed-avatar-btn" onclick="togglePhotoEdit(true)" title="Click to change profile photo" aria-label="Change profile photo">
            <?php if ($hasCustomPhoto): ?>
              <img id="profEdAvatarImg" src="<?= e($customPhotoUrl) ?>" alt="<?= e($userRow['name']) ?>">
            <?php else: ?>
              <span id="profEdAvatarInitial"><?= e($userInitial) ?></span>
            <?php endif; ?>
          </button>
          <div style="min-width:0;">
            <h2 id="profEdSumName" class="prof-ed-sum-name"><?= e($userRow['name']) ?></h2>
            <div class="prof-ed-sum-role"><?= e($roleLabel) ?> &bull; <span class="prof-ed-mono"><?= e($userRow['school_id']) ?></span></div>
            <div id="profEdSumLoc" class="prof-ed-sum-loc"><?= e($deptDisplay) ?> &bull; <?= e($campusName) ?></div>
          </div>
        </div>
        <button type="button" id="togglePhotoEditBtn" class="prof-ed-edit-pill" onclick="togglePhotoEdit(true)">
          <span>Edit</span>
          <?= icon('edit', 13) ?>
        </button>
      </div>
    </div>

    <!-- Profile Photo Upload Modal (Minimal Editorial) -->
    <div id="photoUploadModal" class="logeq-modal-backdrop" onclick="if(event.target===this) cancelPhotoEdit();">
      <div class="logeq-modal logeq-modal-sm">
        <div class="logeq-modal-head">
          <div>
            <h3 class="logeq-modal-title">Update Profile Photo</h3>
            <div class="logeq-modal-sub">JPG, PNG, WEBP, or GIF &bull; Max 3 MB</div>
          </div>
          <button type="button" class="logeq-modal-close" onclick="cancelPhotoEdit()" aria-label="Close"><?= icon('x', 16) ?></button>
        </div>
        <form id="profilePhotoForm" method="post" action="profile.php" enctype="multipart/form-data" onsubmit="return submitPhotoAjax(event);"><?= csrfField() ?>
          <input type="hidden" name="action" value="upload_photo">
          <div class="logeq-modal-body" style="display:flex; flex-direction:column; align-items:center; gap:14px;">
            <div id="photoModalPreview" style="width:88px; height:88px; border-radius:50%; border:2px solid #E2E8F0; background:#0F1E36; color:#F5B82E; display:flex; align-items:center; justify-content:center; font-size:28px; font-weight:800; overflow:hidden;">
              <?php if ($hasCustomPhoto): ?>
                <img src="<?= e($customPhotoUrl) ?>" alt="<?= e($userRow['name']) ?>" style="width:100%; height:100%; object-fit:cover; display:block;">
              <?php else: ?>
                <span><?= e($userInitial) ?></span>
              <?php endif; ?>
            </div>
            <div style="width:100%;">
              <label class="prof-ed-label" for="prof_photo_file" style="margin-bottom:6px; display:block;">Choose Image File</label>
              <input type="file" id="prof_photo_file" name="profile_photo" class="prof-ed-file-input" accept="image/jpeg,image/png,image/webp,image/gif" onchange="previewSelectedPhoto(this)" style="width:100%;">
            </div>
          </div>
          <div class="logeq-modal-foot" style="justify-content:space-between;">
            <button type="button" id="removePhotoBtn" class="prof-ed-btn-danger-ghost" onclick="removePhotoAjax()" style="display:<?= $hasCustomPhoto ? 'inline-flex' : 'none' ?>; align-items:center;">Remove Photo</button>
            <div style="display:flex; align-items:center; gap:8px; margin-left:auto;">
              <button type="button" class="logeq-mbtn" onclick="cancelPhotoEdit()">Cancel</button>
              <button type="submit" id="savePhotoBtn" class="logeq-mbtn logeq-mbtn-primary">Save Photo</button>
            </div>
          </div>
        </form>
      </div>
    </div>

    <!-- Card 2: Personal Information -->
    <div class="prof-ed-card">
      <div class="prof-ed-card-head">
        <h3 class="prof-ed-card-title">Personal information</h3>
        <button type="button" id="togglePersonalEditBtn" class="prof-ed-edit-pill" onclick="togglePersonalEdit()">
          <span>Edit</span>
          <?= icon('edit', 13) ?>
        </button>
      </div>

      <div id="personalViewGrid" class="prof-ed-info-grid">
        <div>
          <div class="prof-ed-field-lbl">Full Name</div>
          <div id="view_full_name" class="prof-ed-field-val"><?= e($userRow['name']) ?></div>
        </div>
        <div>
          <div class="prof-ed-field-lbl">Employee ID</div>
          <div class="prof-ed-field-val prof-ed-mono"><?= e($userRow['school_id']) ?></div>
        </div>
        <div>
          <div class="prof-ed-field-lbl">Email address</div>
          <div id="view_email" class="prof-ed-field-val"><?= e(!empty($userRow['email']) ? $userRow['email'] : '—') ?></div>
        </div>
        <div>
          <div class="prof-ed-field-lbl">Phone</div>
          <div id="view_phone" class="prof-ed-field-val prof-ed-mono"><?= e($profDisplayPhone) ?></div>
        </div>
        <div>
          <div class="prof-ed-field-lbl">Office / Department</div>
          <div id="view_department" class="prof-ed-field-val"><?= e(!empty($userRow['department']) ? $userRow['department'] : '—') ?></div>
        </div>
        <div>
          <div class="prof-ed-field-lbl">Account Status</div>
          <div class="prof-ed-field-val" style="color:<?= strtolower($userRow['status'] ?? 'active') === 'active' ? '#059669' : '#DC2626' ?>;"><?= ucfirst(e($userRow['status'] ?? 'active')) ?></div>
        </div>
      </div>

      <form id="profileContactForm" method="post" action="profile.php" onsubmit="return submitProfileAjax(event);" style="display:none;"><?= csrfField() ?>
        <input type="hidden" name="action" value="update_profile">
        <div class="prof-ed-form-grid">
          <div>
            <label class="prof-ed-label" for="prof_full_name">Full Name <span style="color:#DC2626;">*</span></label>
            <input type="text" id="prof_full_name" name="full_name" class="prof-ed-input" value="<?= e($userRow['name']) ?>" required>
          </div>
          <div>
            <label class="prof-ed-label" for="prof_school_id">Employee ID</label>
            <input type="text" id="prof_school_id" class="prof-ed-input prof-ed-mono" value="<?= e($userRow['school_id']) ?>" readonly>
          </div>
          <div>
            <label class="prof-ed-label" for="prof_email">Email address <span style="color:#DC2626;">*</span></label>
            <input type="email" id="prof_email" name="email" class="prof-ed-input" value="<?= e($userRow['email'] ?? '') ?>" required>
          </div>
          <div>
            <label class="prof-ed-label" for="prof_phone">Phone <span style="color:#DC2626;">*</span></label>
            <div class="prof-ed-phone-wrap">
              <span class="prof-ed-phone-prefix">+63</span>
              <input type="text" id="prof_phone" name="phone" class="prof-ed-input" value="<?= e($profLocalPhone) ?>" placeholder="9123456789" maxlength="10" inputmode="numeric" pattern="9[0-9]{9}" title="Enter the 10-digit mobile number starting with 9 (e.g. 9388875484)" oninput="let d=this.value.replace(/\D+/g,''); if(d.startsWith('639')&&d.length>=12)d=d.substring(2); else if(d.startsWith('09')&&d.length>=11)d=d.substring(1); else if(d.startsWith('0'))d=d.replace(/^0+/,''); this.value=d.substring(0,10);" required>
            </div>
          </div>
          <div style="grid-column: 1 / -1;">
            <label class="prof-ed-label" for="prof_department">Office / Department</label>
            <input type="text" id="prof_department" name="department" class="prof-ed-input" value="<?= e($userRow['department'] ?? '') ?>" placeholder="e.g. Management Information Systems (MIS)">
          </div>
        </div>
        <div class="prof-ed-form-actions">
          <button type="button" class="prof-ed-btn-ghost" onclick="togglePersonalEdit(false)">Cancel</button>
          <button type="submit" id="saveProfileBtn" class="prof-ed-btn-primary">
            <?= icon('check', 14) ?> Save Changes
          </button>
        </div>
      </form>
    </div>

    <!-- Card 3: Campus & Account Security -->
    <div class="prof-ed-card">
      <div class="prof-ed-card-head">
        <h3 class="prof-ed-card-title">Campus &amp; Account Security</h3>
        <button type="button" id="toggleSecurityEditBtn" class="prof-ed-edit-pill" onclick="toggleSecurityEdit()">
          <span>Edit</span>
          <?= icon('edit', 13) ?>
        </button>
      </div>

      <div id="securityViewGrid" class="prof-ed-info-grid">
        <div>
          <div class="prof-ed-field-lbl">Campus</div>
          <div class="prof-ed-field-val"><?= e($campusName) ?></div>
        </div>
        <div>
          <div class="prof-ed-field-lbl">Managing Office</div>
          <div class="prof-ed-field-val"><?= e($officeUnit) ?></div>
        </div>
        <div>
          <div class="prof-ed-field-lbl">Academic Term</div>
          <div class="prof-ed-field-val"><?= e($academicTerm) ?></div>
        </div>
        <div>
          <div class="prof-ed-field-lbl">Password &bull; Joined <?= e($joinedLabel) ?></div>
          <div class="prof-ed-field-val prof-ed-mono">&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;</div>
        </div>
      </div>

      <form id="profilePasswordForm" method="post" action="profile.php" onsubmit="return submitPasswordAjax(event);" style="display:none;"><?= csrfField() ?>
        <input type="hidden" name="action" value="change_password">
        <div class="prof-ed-form-grid-3">
          <div>
            <label class="prof-ed-label" for="pw_current">Current Password <span style="color:#DC2626;">*</span></label>
            <div class="prof-ed-pw-wrap">
              <input type="password" id="pw_current" name="current_password" class="prof-ed-input" placeholder="Enter current password" required>
              <button type="button" class="prof-ed-pw-toggle" onclick="toggleProfPw('pw_current', this)" aria-label="Toggle current password visibility" title="Show / Hide Password">
                <span class="pw-eye-open"><?= icon('eye', 14) ?></span>
                <span class="pw-eye-closed" style="display:none;"><?= icon('eye-off', 14) ?></span>
              </button>
            </div>
          </div>
          <div>
            <label class="prof-ed-label" for="pw_new">New Password <span style="color:#DC2626;">*</span></label>
            <div class="prof-ed-pw-wrap">
              <input type="password" id="pw_new" name="new_password" class="prof-ed-input" placeholder="Min. 6 characters" minlength="6" required>
              <button type="button" class="prof-ed-pw-toggle" onclick="toggleProfPw('pw_new', this)" aria-label="Toggle new password visibility" title="Show / Hide Password">
                <span class="pw-eye-open"><?= icon('eye', 14) ?></span>
                <span class="pw-eye-closed" style="display:none;"><?= icon('eye-off', 14) ?></span>
              </button>
            </div>
          </div>
          <div>
            <label class="prof-ed-label" for="pw_confirm">Confirm Password <span style="color:#DC2626;">*</span></label>
            <div class="prof-ed-pw-wrap">
              <input type="password" id="pw_confirm" name="confirm_password" class="prof-ed-input" placeholder="Re-enter password" minlength="6" required>
              <button type="button" class="prof-ed-pw-toggle" onclick="toggleProfPw('pw_confirm', this)" aria-label="Toggle confirm password visibility" title="Show / Hide Password">
                <span class="pw-eye-open"><?= icon('eye', 14) ?></span>
                <span class="pw-eye-closed" style="display:none;"><?= icon('eye-off', 14) ?></span>
              </button>
            </div>
          </div>
        </div>
        <div class="prof-ed-form-actions">
          <button type="button" class="prof-ed-btn-ghost" onclick="toggleSecurityEdit(false)">Cancel</button>
          <button type="submit" id="savePasswordBtn" class="prof-ed-btn-primary">
            <?= icon('key', 14) ?> Update Password
          </button>
        </div>
      </form>
    </div>
  </div>
<script>
var initialPhotoUrl = <?= json_encode($customPhotoUrl) ?>;
var initialUserName = <?= json_encode($userRow['name'] ?? 'User') ?>;
var initialUserInitial = <?= json_encode($userInitial) ?>;
var campusDisplayName = <?= json_encode($campusName) ?>;
var fallbackOfficeUnit = <?= json_encode($officeUnit) ?>;
</script>
<script src="<?= BASE_URL ?>assets/js/pages/profile.js?v=<?= filemtime(__DIR__ . '/../assets/js/pages/profile.js') ?>"></script>
<script>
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
