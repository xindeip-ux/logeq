<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
$user = requireRole(['student', 'faculty']);

$activeTab = 'equipment';
require_once __DIR__ . '/../includes/header.php';

$id = (int)(isset($_GET['id']) ? $_GET['id'] : 0);
$pdo = getDBConnection();
$item = null;

if ($pdo) {
    $stmt = $pdo->prepare("SELECT * FROM equipment WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        $item = [
            'id' => $row['id'],
            'code' => $row['code'],
            'serial_number' => $row['code'] ?? '',
            'name' => $row['name'],
            'category' => $row['category'],
            'image' => $row['image_path'] ?? '',
            'total' => $row['total_quantity'],
            'available' => $row['available_quantity'],
            'condition' => $row['condition_status'],
            'status' => $row['status'],
            'restriction' => $row['restriction'],
            'location' => $row['location'],
            'is_active' => (int)($row['is_active'] ?? 1),
            'description' => $row['description']
        ];
    }
}

if (!$item || (int)$item['is_active'] === 0) {
    echo '<div class="alert alert-danger" style="margin:20px;">Equipment not found or has been deactivated. <a href="equipment.php">Back to catalog</a></div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

$submitted = false;
$txCode = '';
$formError = '';
$sysCfg = getSystemSettings($pdo);
$enforceFaculty = (($sysCfg['enforce_faculty_approval'] ?? '1') === '1');
$needsFaculty = $enforceFaculty && (stripos($item['restriction'], 'Faculty') !== false);
$facultyList = [];
if ($pdo && $needsFaculty) {
    try {
        $facultyList = $pdo->query("SELECT id, full_name, department FROM users WHERE role = 'faculty' AND status = 'active' ORDER BY full_name ASC")->fetchAll();
    } catch (Exception $e) {}
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
    $termsAccepted = isset($_POST['terms_accepted']) && $_POST['terms_accepted'] === '1';
    if (!$termsAccepted) {
        $formError = 'You must read and agree to the Accountability Guidelines before submitting.';
    }
    
    $purpose = trim($_POST['purpose'] ?? '');
    if ($purpose === 'Other') {
        $purpose = trim($_POST['other_purpose'] ?? '');
    }
    $room_destination = trim($_POST['room_destination'] ?? '');
    $qty = (int)($_POST['qty'] ?? 1);
    
    $date_needed = trim($_POST['date_needed'] ?? date('Y-m-d'));
    $return_date = trim($_POST['return_date'] ?? date('Y-m-d'));
    $return_time = trim($_POST['return_time'] ?? '17:00');
    
    $borrow_datetime = $date_needed . ' ' . date('H:i:s'); 
    $expected_return_datetime = $return_date . ' ' . $return_time . ':00';
    $faculty_id = !empty($_POST['faculty_id']) ? (int)$_POST['faculty_id'] : null;
    
    if (!$formError && $purpose === '') {
        $formError = 'Please provide a valid purpose for borrowing.';
    }
    if (!$formError && $room_destination === '') {
        $formError = 'Please specify the Room or Location where the equipment will be used.';
    }
    
    if (!$formError) {
        $returnTimestamp = strtotime($expected_return_datetime);
        if ($returnTimestamp === false || $returnTimestamp <= time()) {
            $formError = 'Expected return date and time must be in the future.';
        }
    }
    
    if (!$formError) {
        if ((int)$item['is_active'] === 0) {
            $formError = 'Selected equipment has been retired and is no longer available for borrowing.';
        } elseif ($item['status'] !== 'Available') {
            $formError = 'Selected equipment is currently not available for borrowing.';
        } elseif ($qty < 1) {
            $formError = 'Requested quantity must be at least 1.';
        } elseif ($qty > (int)$item['available']) {
            $formError = 'Requested quantity (' . $qty . ') exceeds available stock (' . (int)$item['available'] . ').';
        }
    }
    
    if (!$formError && $pdo) {
        $formError = validateBorrowPolicyRules(
            $pdo,
            (int)$user['id'],
            (int)strtotime($borrow_datetime),
            (int)strtotime($expected_return_datetime),
            false
        );
    }

    if (!$formError && $needsFaculty && $user['role'] === 'student') {
        if (!$faculty_id) {
            $formError = 'Faculty endorsement is required for this equipment. Please select an active instructor.';
        } else {
            $fchk = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'faculty' AND status = 'active'");
            $fchk->execute([$faculty_id]);
            if (!$fchk->fetch()) {
                $formError = 'Selected endorsing faculty member is invalid or inactive.';
            }
        }
    }
    
    if (!$formError && $pdo) {
        try {
            $txCode = generateTransactionCode($pdo);
            $faculty_status = $needsFaculty && $user['role'] === 'student' ? 'Pending' : 'N/A';
            $request_status = $faculty_status === 'Pending' ? 'Faculty Approval' : 'Pending'; 
            $assigned_faculty_id = ($needsFaculty && $user['role'] === 'student') ? $faculty_id : null;
            
            $insert = $pdo->prepare("
                INSERT INTO borrowing_requests 
                (request_code, user_id, equipment_id, quantity, purpose, room_destination, borrow_date, expected_return_date, status, faculty_id, faculty_approval_status, custodian_approval_status, terms_accepted) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', 1)
            ");
            
            if ($insert->execute([$txCode, $user['id'], $item['id'], $qty, $purpose, $room_destination, $borrow_datetime, $expected_return_datetime, $request_status, $assigned_faculty_id, $faculty_status])) {
                $submitted = true;
                $newReqId = (int)$pdo->lastInsertId();

                if ($assigned_faculty_id && $faculty_status === 'Pending') {
                    createNotification(
                        $pdo,
                        $assigned_faculty_id,
                        "New Endorsement Request: " . $txCode,
                        $user['name'] . " requested " . $qty . "x " . $item['name'] . " for " . $purpose . ". Requires your review.",
                        'faculty_pending',
                        $newReqId
                    );
                } else {
                    notifyCustodians(
                        $pdo,
                        "New Borrow Request: " . $txCode,
                        $user['name'] . " requested " . $qty . "x " . $item['name'] . ". Ready for custodian review.",
                        'custodian_pending',
                        $newReqId
                    );
                }

                $statusDesc = ($faculty_status === 'Pending') ? 'Awaiting Faculty Approval' : 'Pending';
                createNotification(
                    $pdo,
                    $user['id'],
                    "Request Submitted: " . $txCode,
                    "Your request for " . $qty . "x " . $item['name'] . " has been submitted. Status: " . $statusDesc . ".",
                    'request_submitted',
                    $newReqId
                );

                // Dispatch PHPMailer notification
                notifyBorrowRequestSubmitted($pdo, $newReqId);
            } else {
                $formError = 'Failed to submit borrowing request due to a database error.';
            }
        } catch (Exception $e) {
            $formError = formatSafeError($e, 'Failed to submit borrowing request. Please try again.');
        }
    }
}
?>
<style>
.stepper { display:flex; align-items:center; justify-content:space-between; margin-bottom:28px; position:relative; }
.stepper::before { content:''; position:absolute; top:20px; left:40px; right:40px; height:2px; background:#e2e8f0; z-index:1; }
.step { position:relative; z-index:2; display:flex; flex-direction:column; align-items:center; gap:8px; width:80px; }
.step-circle { width:40px; height:40px; border-radius:50%; background:#fff; border:2px solid #cbd5e1; display:flex; align-items:center; justify-content:center; font-weight:700; color:#94a3b8; transition:all 0.3s; }
.step-label { font-size:13px; color:#64748b; font-weight:600; text-align:center; }
.step.active .step-circle { border-color:var(--blue); background:var(--blue); color:#fff; box-shadow:0 0 0 4px rgba(23,105,210,0.14); }
.step.active .step-label { color:var(--blue); }
.step.completed .step-circle { border-color:#059669; background:#059669; color:#fff; }
.step.completed .step-label { color:#059669; }
.step-pane { display:none; animation:fadeIn 0.3s ease; }
.step-pane.active { display:block; }
@keyframes fadeIn { from { opacity:0; transform:translateY(10px); } to { opacity:1; transform:translateY(0); } }
.summary-card { background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:16px; margin-bottom:14px; }
.route-box { background:#f0fdf4; border:1px dashed #22c55e; border-radius:10px; padding:14px; display:flex; align-items:center; gap:14px; color:#166534; font-weight:600; }
</style>

<div class="page-head">
  <div>
    <h1>Borrowing Request Form</h1>
    <p>Complete the steps below to officially request <strong><?= e($item['name']) ?></strong>.</p>
  </div>
  <a href="equipment.php" class="btn btn-secondary btn-sm">&larr; Back to Catalog</a>
</div>

<?php if ($submitted): ?>
  <div class="card" style="max-width:560px;margin:0 auto;">
    <div class="card-body" style="text-align:center;padding:40px 32px;">
      <div style="width:64px;height:64px;margin:0 auto 16px;background:var(--success-bg);border-radius:50%;display:flex;align-items:center;justify-content:center;color:var(--success);">
        <?= icon('check', 28) ?>
      </div>
      <h2 style="font-size:22px;font-weight:800;color:var(--navy);margin-bottom:6px;">Request Submitted</h2>
      <p class="text-muted text-sm mb-4">Your application for <?= e($item['name']) ?> has been officially registered.</p>
      
      <div style="background:var(--slate-50);border:1px dashed var(--border);border-radius:12px;padding:20px;margin-bottom:20px;">
        <div class="text-xs text-muted" style="text-transform:uppercase;letter-spacing:0.06em;font-weight:700;">Transaction Code</div>
        <div class="font-mono font-extrabold text-navy" style="font-size:28px;margin-top:4px;"><?= e($txCode) ?></div>
      </div>
      
      <?php if ($needsFaculty && $user['role'] === 'student'): ?>
        <div class="alert alert-warning" style="text-align:left; margin-bottom: 20px;">
          <strong>Next Step:</strong> Faculty endorsement is required. Please notify your instructor to approve this transaction code.
        </div>
      <?php else: ?>
         <div class="alert badge-available" style="background:#ecfdf5; color:#065f46; border:1px solid #a7f3d0; text-align:left; margin-bottom:20px; padding:15px; border-radius:8px;">
          <strong>Next Step:</strong> Please proceed to the Equipment Custodian and present your Transaction Code for release.
        </div>
      <?php endif; ?>

      <div class="flex gap-2" style="justify-content:center;">
        <a href="requests.php" class="btn btn-primary">View My Requests</a>
        <a href="equipment.php" class="btn btn-secondary">Browse More Items</a>
      </div>
    </div>
  </div>
<?php else: ?>
  
  <?php if (!empty($formError)): ?>
    <div class="alert alert-danger" style="max-width:740px; margin:0 auto 20px;"><?= e($formError) ?></div>
  <?php endif; ?>
  
  <div class="card" style="max-width:740px; margin:0 auto; overflow:hidden;">
    <div style="background:linear-gradient(135deg, #080C16 0%, #0F1E36 55%, #152B52 100%); padding:20px 28px; color:#fff; border-bottom:3px solid #F5B82E; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
      <div>
        <div style="font-size:18px; font-weight:800;"><?= e($item['name']) ?></div>
        <div style="font-size:12.5px; color:#cbd5e1; margin-top:2px;">Code: <strong class="font-mono" style="color:#F5B82E;"><?= e($item['code']) ?></strong> &bull; Available: <strong style="color:#F5B82E;"><?= (int)$item['available'] ?> of <?= (int)$item['total'] ?></strong></div>
      </div>
      <span class="badge" style="background:rgba(245,184,46,0.16); color:#F5B82E; border:1px solid rgba(245,184,46,0.45);"><?= e($item['category']) ?></span>
    </div>

    <div class="card-body" style="padding:28px;">
      <!-- Stepper -->
      <div class="stepper" id="stepper">
        <div class="step active" id="step1-ind"><div class="step-circle">1</div><div class="step-label">Guidelines</div></div>
        <div class="step" id="step2-ind"><div class="step-circle">2</div><div class="step-label">Details</div></div>
        <div class="step" id="step3-ind"><div class="step-circle">3</div><div class="step-label">Review</div></div>
        <div class="step" id="step4-ind"><div class="step-circle">4</div><div class="step-label">Submit</div></div>
      </div>

      <!-- Inline Validation Error Banner -->
      <div id="wizErrorBanner" style="display:none;background:#fef2f2;border:1px solid #fecaca;border-left:4px solid #dc2626;color:#991b1b;padding:11px 14px;border-radius:8px;margin-bottom:16px;font-size:13px;font-weight:600;align-items:center;justify-content:space-between;gap:10px;">
        <div style="display:flex;align-items:center;gap:8px;">
          <span style="color:#dc2626;display:flex;align-items:center;"><?= icon('alert-triangle', 16) ?></span>
          <span id="wizErrorText">Please complete all required fields.</span>
        </div>
        <button type="button" onclick="hideWizError()" style="background:none;border:none;color:#991b1b;cursor:pointer;padding:2px;"><?= icon('x', 14) ?></button>
      </div>

      <form method="post" id="borrowForm">
        <?= csrfField() ?>
        <!-- STEP 1: Guidelines -->
        <div class="step-pane active" id="step1">
            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:18px;margin-bottom:16px;">
                <div style="font-size:15px;font-weight:800;color:#122746;margin-bottom:12px;">USTP Jasaan Campus Equipment Accountability Guidelines</div>
                <div style="display:grid;gap:8px;font-size:13px;color:#334155;">
                    <div style="background:#fff;padding:10px 12px;border-radius:8px;border:1px solid #f1f5f9;"><strong>1. Full Accountability:</strong> The borrower is solely responsible for the equipment while in their custody.</div>
                    <div style="background:#fff;padding:10px 12px;border-radius:8px;border:1px solid #f1f5f9;"><strong>2. Punctual Return:</strong> Equipment must be returned on or before the agreed date and time.</div>
                    <div style="background:#fff;padding:10px 12px;border-radius:8px;border:1px solid #f1f5f9;"><strong>3. Damage Reporting:</strong> Any damage, malfunction, or loss must be reported immediately to the Equipment Custodian.</div>
                    <div style="background:#fff;padding:10px 12px;border-radius:8px;border:1px solid #f1f5f9;"><strong>4. Non-Transferable:</strong> Equipment must <strong>NOT</strong> be transferred or lent to another person.</div>
                </div>
                <div style="margin-top:10px;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:10px 12px;font-size:12px;color:#92400e;">
                    <strong>Penalty Policy:</strong> <?= e($sysCfg['penalty_policy_notice']) ?>
                </div>
            </div>

            <label id="termsLabelBox" for="termsCheck" style="display:flex; align-items:center; gap:12px; cursor:pointer; font-size:14px; color:#122746; font-weight:700; padding:14px 16px; border:2px solid #cbd5e1; border-radius:10px; background:#fff; transition:all 0.2s;" onclick="updateTermsCardStyle()">
              <input type="checkbox" id="termsCheck" name="terms_accepted" value="1" style="width:18px; height:18px; accent-color:var(--blue);" onchange="updateTermsCardStyle()">
              <span>I have read, understood, and agree to the Accountability Guidelines.</span>
            </label>

            <div style="display:flex; justify-content:flex-end; margin-top:24px;">
                <button type="button" class="btn btn-primary" onclick="nextStep(2)">Continue to Details &rarr;</button>
            </div>
        </div>

        <!-- STEP 2: Form -->
        <div class="step-pane" id="step2">
            <?php if ($needsFaculty && $user['role'] === 'student'): ?>
              <div class="form-group" style="background:#fffbeb; border:1px solid #fde68a; padding:15px; border-radius:10px; margin-bottom:16px;">
                  <label class="form-label" style="color:#92400e; font-weight:700; margin-bottom:4px;">
                      <?= icon('shield', 15) ?> Select Endorsing Instructor / Faculty *
                  </label>
                  <p style="font-size:12px; color:#b45309; margin-top:0; margin-bottom:8px;">
                      This equipment requires faculty endorsement. Please choose the supervising instructor who will approve your request.
                  </p>
                  <select name="faculty_id" id="facultySelect" class="form-control" style="background:#fff;" required onchange="hideWizError()">
                      <option value="">-- Select Instructor --</option>
                      <?php foreach ($facultyList as $fac): ?>
                          <option value="<?= $fac['id'] ?>"><?= e($fac['full_name']) ?> (<?= e($fac['department'] ?: 'Faculty') ?>)</option>
                      <?php endforeach; ?>
                  </select>
              </div>
            <?php endif; ?>
            
            <div class="grid-2">
                <div class="form-group">
                    <label class="form-label">Purpose of Borrowing *</label>
                    <select name="purpose" id="purposeSelect" class="form-control" required style="background:#fff;" onchange="toggleOtherPurpose();hideWizError();">
                        <option value="">-- Select Purpose --</option>
                        <option value="Academic / Class Project">Academic / Class Project</option>
                        <option value="Laboratory Activity">Laboratory Activity</option>
                        <option value="Capstone Defense / Presentation">Capstone Defense / Presentation</option>
                        <option value="Official Campus Event">Official Campus Event</option>
                        <option value="Other">Other (Please specify)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Quantity to Borrow * <span style="font-size:11px;color:#059669;font-weight:700;">(Max: <?= (int)$item['available'] ?>)</span></label>
                    <input type="number" name="qty" id="qty" class="form-control" min="1" max="<?= (int)$item['available'] ?>" value="1" required oninput="hideWizError()">
                </div>
            </div>
            
            <div class="form-group" id="otherPurposeDiv" style="display:none;">
                <label class="form-label">Specific Purpose *</label>
                <input type="text" name="other_purpose" id="otherPurposeInput" class="form-control" placeholder="Type your purpose here..." oninput="hideWizError()">
            </div>

            <div class="form-group">
                <label class="form-label"><?= icon('map-pin', 14) ?> Room / Location Where Equipment Will Be Used *</label>
                <input type="text" name="room_destination" id="roomDestinationInput" class="form-control" placeholder="e.g. ICT Lab 1, AVR, Engineering Bldg Rm 203..." required oninput="hideWizError()">
                <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:7px;align-items:center;">
                    <span style="font-size:11px;color:#64748b;font-weight:600;">Quick pick:</span>
                    <?php foreach (['ICT Lab 1', 'ICT Lab 2', 'Audio-Visual Room (AVR)', 'Engineering Lab', 'Science Lab', 'Student Center'] as $quickRoom): ?>
                        <button type="button" onclick="document.getElementById('roomDestinationInput').value='<?= e($quickRoom) ?>';hideWizError();" style="background:#f1f5f9;border:1px solid #cbd5e1;color:#334155;border-radius:999px;padding:3px 9px;font-size:11px;font-weight:600;cursor:pointer;"><?= e($quickRoom) ?></button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div style="display:grid; grid-template-columns: 1fr 1fr 1fr; gap:12px;">
                <div class="form-group">
                  <label class="form-label">Date Needed *</label>
                  <input type="date" name="date_needed" id="date_needed" class="form-control" required value="<?= date('Y-m-d') ?>" onchange="hideWizError()">
                </div>
                <div class="form-group">
                  <label class="form-label">Expected Return Date *</label>
                  <input type="date" name="return_date" id="return_date" class="form-control" required value="<?= date('Y-m-d', strtotime('+1 day')) ?>" onchange="hideWizError()">
                </div>
                <div class="form-group">
                  <label class="form-label">Expected Return Time *</label>
                  <input type="time" name="return_time" id="return_time" class="form-control" required value="17:00" onchange="hideWizError()">
                </div>
            </div>

            <div style="display:flex; justify-content:space-between; margin-top:24px;">
                <button type="button" class="btn btn-secondary" onclick="nextStep(1)">&larr; Back</button>
                <button type="button" class="btn btn-primary" onclick="nextStep(3)">Review Details &rarr;</button>
            </div>
        </div>

        <!-- STEP 3: Review -->
        <div class="step-pane" id="step3">
            <div class="summary-card">
                <div style="font-size:11px; color:#64748b; text-transform:uppercase; font-weight:800; margin-bottom:8px;">Borrower Details</div>
                <div style="font-weight:800; color:#122746; font-size:15.5px;"><?= e($user['name']) ?></div>
                <div style="color:#475569; font-size:13px;"><?= e($user['school_id']) ?> &bull; <span style="text-transform:capitalize;"><?= e($user['role']) ?></span></div>
            </div>

            <div class="summary-card">
                <div style="font-size:11px; color:#64748b; text-transform:uppercase; font-weight:800; margin-bottom:10px;">Request &amp; Destination Summary</div>
                <div class="grid-2" style="font-size:13.5px; gap:10px;">
                    <div><span style="color:#64748b;">Quantity:</span> <strong id="revQty">1</strong></div>
                    <div><span style="color:#64748b;">Purpose:</span> <strong id="revPurpose">-</strong></div>
                    <div style="grid-column:span 2;"><span style="color:#64748b;">Room / Location:</span> <strong id="revRoom" style="color:#1769D2;">-</strong></div>
                    <div><span style="color:#64748b;">Date Needed:</span> <strong id="revDate">-</strong></div>
                    <div><span style="color:#64748b;">Return By:</span> <strong id="revReturn">-</strong></div>
                </div>
            </div>

            <div class="route-box">
                <div><?= icon('git-merge', 22) ?></div>
                <div style="flex:1;">
                    <div style="font-size:11px; text-transform:uppercase; opacity:0.8; letter-spacing:0.5px;">Approval Route</div>
                    <div style="font-size:14px;">
                        <?php if ($needsFaculty && $user['role'] === 'student'): ?>
                            Student Submission &rarr; <strong>Faculty Endorsement</strong> &rarr; Custodian Release
                        <?php else: ?>
                            Direct Submission &rarr; <strong>Custodian Verification &amp; Release</strong>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div style="display:flex; justify-content:space-between; margin-top:24px;">
                <button type="button" class="btn btn-secondary" onclick="nextStep(2)">&larr; Edit Details</button>
                <button type="button" class="btn btn-primary" onclick="nextStep(4)">Confirm &amp; Proceed &rarr;</button>
            </div>
        </div>

        <!-- STEP 4: Submit -->
        <div class="step-pane" id="step4">
            <div style="text-align:center; padding:24px 16px;">
                <div style="width:64px; height:64px; border-radius:50%; background:#eff6ff; color:var(--blue); display:flex; align-items:center; justify-content:center; margin:0 auto 16px;">
                    <?= icon('send', 28) ?>
                </div>
                <h3 style="font-size:20px; color:var(--navy); font-weight:800; margin-bottom:10px;">Confirm Request Submission</h3>
                <p style="font-size:14px; color:#475569; line-height:1.6; max-width:500px; margin:0 auto 24px;">
                    By clicking submit, your application for <strong><?= e($item['name']) ?></strong> will be officially registered under <?= e($sysCfg['campus_name']) ?>.
                </p>
                <div style="display:flex; justify-content:center; gap:12px;">
                    <button type="button" class="btn btn-secondary" onclick="nextStep(3)">&larr; Back to Review</button>
                    <button type="submit" class="btn btn-primary" style="padding:10px 28px;">Submit Official Request</button>
                </div>
            </div>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<script>
function showWizError(msg) {
    const b = document.getElementById('wizErrorBanner');
    const t = document.getElementById('wizErrorText');
    if (b && t) {
        t.innerText = msg;
        b.style.display = 'flex';
    }
}
function hideWizError() {
    const b = document.getElementById('wizErrorBanner');
    if (b) b.style.display = 'none';
}
function updateTermsCardStyle() {
    const chk = document.getElementById('termsCheck');
    const box = document.getElementById('termsLabelBox');
    if (!chk || !box) return;
    if (chk.checked) {
        box.style.borderColor = '#059669';
        box.style.background = '#ecfdf5';
        box.style.color = '#065f46';
        hideWizError();
    } else {
        box.style.borderColor = '#cbd5e1';
        box.style.background = '#fff';
        box.style.color = '#122746';
    }
}
function toggleOtherPurpose() {
    const sel = document.getElementById('purposeSelect').value;
    const div = document.getElementById('otherPurposeDiv');
    const inp = document.getElementById('otherPurposeInput');
    if (sel === 'Other') {
        div.style.display = 'block';
        inp.required = true;
    } else {
        div.style.display = 'none';
        inp.required = false;
        inp.value = '';
    }
}

function nextStep(step) {
    hideWizError();
    if (step === 2) {
        if (!document.getElementById('termsCheck').checked) {
            const box = document.getElementById('termsLabelBox');
            if (box) {
                box.style.borderColor = '#dc2626';
                box.style.background = '#fef2f2';
            }
            showWizError('Please read and agree to the Accountability Guidelines before proceeding.');
            return;
        }
    }
    
    if (step === 3) {
        const facSelect = document.getElementById('facultySelect');
        if (facSelect && facSelect.required && !facSelect.value) {
            showWizError('Please select an endorsing faculty instructor.');
            return;
        }
        const p = document.getElementById('purposeSelect').value;
        const op = document.getElementById('otherPurposeInput').value.trim();
        const rm = document.getElementById('roomDestinationInput').value.trim();
        const q = parseInt(document.getElementById('qty').value, 10);
        const maxQ = parseInt(document.getElementById('qty').max, 10) || 1;
        const dn = document.getElementById('date_needed').value;
        const rd = document.getElementById('return_date').value;
        const rt = document.getElementById('return_time').value;
        
        if (!p || (p === 'Other' && !op)) {
            showWizError('Please select or specify your purpose for borrowing.');
            return;
        }
        if (!rm) {
            showWizError('Please enter or select the Room / Location where the equipment will be used.');
            return;
        }
        if (!q || q < 1 || q > maxQ) {
            showWizError('Please enter a valid quantity between 1 and ' + maxQ + '.');
            return;
        }
        if (!dn || !rd || !rt) {
            showWizError('Please complete the Date Needed, Expected Return Date, and Return Time.');
            return;
        }
        
        document.getElementById('revPurpose').innerText = p === 'Other' ? op : p;
        document.getElementById('revRoom').innerText = rm;
        document.getElementById('revQty').innerText = q + (q === 1 ? ' unit' : ' units');
        document.getElementById('revDate').innerText = dn;
        document.getElementById('revReturn').innerText = rd + ' ' + rt;
    }

    document.querySelectorAll('.step-pane').forEach(el => el.classList.remove('active'));
    document.getElementById('step' + step).classList.add('active');

    for (let i = 1; i <= 4; i++) {
        const ind = document.getElementById('step' + i + '-ind');
        if (i < step) {
            ind.className = 'step completed';
            ind.querySelector('.step-circle').innerHTML = '<?= icon('check', 18) ?>';
        } else if (i === step) {
            ind.className = 'step active';
            ind.querySelector('.step-circle').innerHTML = i;
        } else {
            ind.className = 'step';
            ind.querySelector('.step-circle').innerHTML = i;
        }
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
