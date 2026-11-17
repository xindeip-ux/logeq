<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
$user = requireRole(['faculty']);

$activeTab = 'equipment';
$useEditorialShell = true;
$editorialTopbarTitle = 'New Borrow Request';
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
$needsFaculty = stripos($item['restriction'], 'Faculty') !== false;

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
    $qty = (int)($_POST['qty'] ?? 1);
    
    $date_needed = trim($_POST['date_needed'] ?? date('Y-m-d'));
    $return_date = trim($_POST['return_date'] ?? date('Y-m-d'));
    $return_time = trim($_POST['return_time'] ?? '17:00');
    
    $borrow_datetime = $date_needed . ' 08:00:00'; 
    $expected_return_datetime = $return_date . ' ' . $return_time . ':00';
    
    if (!$formError && $purpose === '') {
        $formError = 'Please provide a valid purpose for borrowing.';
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

    if (!$formError && $pdo) {
        try {
            $txCode = generateTransactionCode($pdo);
            $faculty_status = 'N/A';
            $request_status = 'Pending';
            
            $insert = $pdo->prepare("
                INSERT INTO borrowing_requests 
                (request_code, user_id, equipment_id, quantity, purpose, borrow_date, expected_return_date, status, faculty_approval_status, custodian_approval_status, terms_accepted) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'N/A', 'Pending', 1)
            ");
            
            if ($insert->execute([$txCode, $user['id'], $item['id'], $qty, $purpose, $borrow_datetime, $expected_return_datetime, $request_status])) {
                $submitted = true;
                $newReqId = (int)$pdo->lastInsertId();

                // Trigger Notifications
                notifyCustodians(
                    $pdo,
                    "New Borrow Request: " . $txCode,
                    $user['name'] . " requested " . $qty . "x " . $item['name'] . ". Ready for custodian review.",
                    'custodian_pending',
                    $newReqId
                );

                createNotification(
                    $pdo,
                    $user['id'],
                    "Request Submitted: " . $txCode,
                    "Your request for " . $qty . "x " . $item['name'] . " has been submitted. Status: Pending.",
                    'request_submitted',
                    $newReqId
                );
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
/* Stepper Styles */
.stepper { display:flex; align-items:center; justify-content:space-between; margin-bottom:40px; position:relative; }
.stepper::before { content:''; position:absolute; top:20px; left:40px; right:40px; height:2px; background:#e2e8f0; z-index:1; }
.step { position:relative; z-index:2; display:flex; flex-direction:column; align-items:center; gap:8px; width:80px; }
.step-circle { width:40px; height:40px; border-radius:50%; background:#fff; border:2px solid #cbd5e1; display:flex; align-items:center; justify-content:center; font-weight:700; color:#94a3b8; transition:all 0.3s; }
.step-label { font-size:13px; color:#64748b; font-weight:600; text-align:center; }

.step.active .step-circle { border-color:var(--navy); background:var(--navy); color:#fff; box-shadow:0 0 0 4px rgba(0,46,109,0.1); }
.step.active .step-label { color:var(--navy); }
.step.completed .step-circle { border-color:#059669; background:#059669; color:#fff; }
.step.completed .step-label { color:#059669; }

.step-pane { display:none; animation:fadeIn 0.3s ease; }
.step-pane.active { display:block; }

@keyframes fadeIn { from { opacity:0; transform:translateY(10px); } to { opacity:1; transform:translateY(0); } }

.guidelines-box { background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:20px; margin-bottom:20px; }
.guidelines-box ul { margin:0; padding-left:20px; color:#334155; line-height:1.6; }
.guidelines-box li { margin-bottom:10px; }

.summary-card { background:#fff; border:1px solid #e2e8f0; border-radius:8px; padding:20px; margin-bottom:15px; }
.route-box { background:#f0fdf4; border:1px dashed #22c55e; border-radius:8px; padding:15px; display:flex; align-items:center; gap:15px; color:#166534; font-weight:600; }
</style>

<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
  <div>
    <div style="font-size:15px;font-weight:800;color:#0F172A;">Borrowing Request Form</div>
    <div style="font-size:12.5px;color:#64748B;">Complete the steps below to officially request <strong><?= e($item['name']) ?></strong>.</div>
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
      
      <div class="alert badge-available" style="background:#ecfdf5; color:#065f46; border:1px solid #a7f3d0; text-align:left; margin-bottom:20px; padding:15px; border-radius:8px;">
        <strong>Next Step:</strong> Please proceed to the Equipment Custodian and present your Transaction Code for release.
      </div>

      <div class="flex gap-2" style="justify-content:center;">
        <button type="button" class="btn btn-primary" onclick="window.print()">Print Slip</button>
        <a href="equipment.php" class="btn btn-secondary">Browse More Items</a>
      </div>
    </div>
  </div>
<?php else: ?>
  
  <?php if (!empty($formError)): ?>
    <div class="alert alert-danger" style="max-width:800px; margin:0 auto 20px;"><?= e($formError) ?></div>
  <?php endif; ?>
  
  <div class="card" style="max-width:800px; margin:0 auto;">
    <div class="card-body" style="padding:40px;">
      
      <!-- Stepper -->
      <div class="stepper" id="stepper">
        <div class="step active" id="step1-ind">
          <div class="step-circle">1</div>
          <div class="step-label">Terms</div>
        </div>
        <div class="step" id="step2-ind">
          <div class="step-circle">2</div>
          <div class="step-label">Form</div>
        </div>
        <div class="step" id="step3-ind">
          <div class="step-circle">3</div>
          <div class="step-label">Review</div>
        </div>
        <div class="step" id="step4-ind">
          <div class="step-circle">4</div>
          <div class="step-label">Submit</div>
        </div>
      </div>

      <form method="post" id="borrowForm">
        <?= csrfField() ?>
        
        <!-- STEP 1: Terms -->
        <div class="step-pane active" id="step1">
            <h3 style="font-size:18px; color:var(--navy); margin-bottom:15px;">USTP Jasaan Campus Equipment Accountability Guidelines</h3>
            <div class="guidelines-box">
                <ul>
                    <li>The borrower is solely responsible for the equipment while it is in their custody and must exercise due diligence.</li>
                    <li>The equipment must be returned on or before the agreed date and time specified in this approved transaction.</li>
                    <li>Any damage, malfunction, or loss must be reported immediately to the Equipment Custodian.</li>
                    <li>Applicable penalties and accountability actions follow official USTP Jasaan Campus Property and Supply policies.</li>
                    <li>Equipment must only be used for the declared and approved academic or official purpose.</li>
                    <li>Equipment must <strong>NOT</strong> be transferred, lent, or handed over to another person without prior written authorization.</li>
                </ul>
            </div>
            <label style="display:flex; align-items:flex-start; gap:10px; cursor:pointer; font-size:15px; color:#0f172a; font-weight:600; padding:15px; border:1px solid #e2e8f0; border-radius:8px; background:#fff;">
              <input type="checkbox" id="termsCheck" name="terms_accepted" value="1" style="margin-top:2px; width:18px; height:18px; accent-color:var(--navy);">
              <span>I have read and agree to the Accountability Guidelines.</span>
            </label>
            <div style="display:flex; justify-content:flex-end; margin-top:30px;">
                <button type="button" class="btn btn-primary" onclick="nextStep(2)">Continue to Form &rarr;</button>
            </div>
        </div>

        <!-- STEP 2: Form -->
        <div class="step-pane" id="step2">
            <h3 style="font-size:18px; color:var(--navy); margin-bottom:20px;">Borrowing Details</h3>
            
            <div class="form-group">
                <label class="form-label">Purpose of Borrowing *</label>
                <select name="purpose" id="purposeSelect" class="form-control" required style="background:#fff;" onchange="toggleOtherPurpose()">
                    <option value="">-- Select a common purpose --</option>
                    <option value="Academic / Class Project">Academic / Class Project</option>
                    <option value="Capstone Defense / Presentation">Capstone Defense / Presentation</option>
                    <option value="Official Campus Event">Official Campus Event</option>
                    <option value="Extracurricular Activity">Extracurricular Activity</option>
                    <option value="Other">Other (Please specify)</option>
                </select>
            </div>
            
            <div class="form-group" id="otherPurposeDiv" style="display:none;">
                <label class="form-label">Specific Purpose *</label>
                <input type="text" name="other_purpose" id="otherPurposeInput" class="form-control" placeholder="Type your purpose here...">
            </div>

            <div class="grid-2">
                <div class="form-group">
                  <label class="form-label">Date Needed *</label>
                  <input type="date" name="date_needed" id="date_needed" class="form-control" required value="<?= date('Y-m-d') ?>">
                </div>
                <div class="form-group">
                  <label class="form-label">Quantity to Borrow *</label>
                  <input type="number" name="qty" id="qty" class="form-control" min="1" max="<?= (int)$item['available'] ?>" value="1" required>
                  <div style="font-size:12px; color:#64748b; margin-top:4px;">Max available: <?= (int)$item['available'] ?></div>
                </div>
            </div>

            <div class="grid-2">
                <div class="form-group">
                  <label class="form-label">Expected Return Date *</label>
                  <input type="date" name="return_date" id="return_date" class="form-control" required value="<?= date('Y-m-d', strtotime('+1 day')) ?>">
                </div>
                <div class="form-group">
                  <label class="form-label">Expected Return Time *</label>
                  <input type="time" name="return_time" id="return_time" class="form-control" required value="17:00">
                </div>
            </div>

            <div style="display:flex; justify-content:space-between; margin-top:30px;">
                <button type="button" class="btn btn-secondary" onclick="nextStep(1)">&larr; Back</button>
                <button type="button" class="btn btn-primary" onclick="nextStep(3)">Review Details &rarr;</button>
            </div>
        </div>

        <!-- STEP 3: Review -->
        <div class="step-pane" id="step3">
            <h3 style="font-size:18px; color:var(--navy); margin-bottom:20px;">Review Summary</h3>
            
            <div class="summary-card">
                <div style="font-size:12px; color:#94a3b8; text-transform:uppercase; font-weight:700; margin-bottom:10px;">Borrower Details</div>
                <div style="font-weight:700; color:#0f172a; font-size:16px;"><?= e($user['name']) ?></div>
                <div style="color:#475569; font-size:14px;"><?= e($user['school_id']) ?> &bull; <span style="text-transform:capitalize;"><?= e($user['role']) ?></span></div>
            </div>

            <div class="summary-card">
                <div style="font-size:12px; color:#94a3b8; text-transform:uppercase; font-weight:700; margin-bottom:10px;">Equipment Details</div>
                <div style="display:flex; align-items:center; gap:15px;">
                    <?php if (!empty($item['image'])): ?>
                        <img src="<?= BASE_URL . e($item['image']) ?>" style="width:60px; height:60px; object-fit:contain; background:#f8fafc; border:1px solid #e2e8f0; border-radius:6px;">
                    <?php else: ?>
                        <div style="width:60px; height:60px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:6px; display:flex; align-items:center; justify-content:center; color:#cbd5e1;"><?= icon('image', 24) ?></div>
                    <?php endif; ?>
                    <div>
                        <div style="font-weight:700; color:#0f172a; font-size:16px;"><?= e($item['name']) ?></div>
                        <div style="color:#475569; font-size:13px; font-mono;"><?= e($item['code']) ?></div>
                    </div>
                </div>
                
                <hr style="border:none; border-top:1px solid #e2e8f0; margin:15px 0;">
                
                <div class="grid-2" style="font-size:14px;">
                    <div><span style="color:#64748b;">Quantity:</span> <strong id="revQty">1</strong></div>
                    <div><span style="color:#64748b;">Purpose:</span> <strong id="revPurpose">-</strong></div>
                    <div><span style="color:#64748b;">Date Needed:</span> <strong id="revDate">-</strong></div>
                    <div><span style="color:#64748b;">Return By:</span> <strong id="revReturn">-</strong></div>
                </div>
            </div>

            <div class="route-box">
                <div><?= icon('git-merge', 24) ?></div>
                <div style="flex:1;">
                    <div style="font-size:12px; text-transform:uppercase; opacity:0.8; letter-spacing:0.5px; margin-bottom:2px;">Equipment Route (Next Step)</div>
                    <div style="font-size:15px;">
                        Submission &rarr; <strong>Custodian Release</strong>
                    </div>
                </div>
            </div>

            <div style="display:flex; justify-content:space-between; margin-top:30px;">
                <button type="button" class="btn btn-secondary" onclick="nextStep(2)">&larr; Edit Details</button>
                <button type="button" class="btn btn-primary" onclick="nextStep(4)">Confirm &amp; Proceed &rarr;</button>
            </div>
        </div>

        <!-- STEP 4: Submit -->
        <div class="step-pane" id="step4">
            <div style="text-align:center; padding:30px 20px;">
                <div style="width:70px; height:70px; border-radius:50%; background:#e0e7ff; color:var(--navy); display:flex; align-items:center; justify-content:center; margin:0 auto 20px;">
                    <?= icon('send', 32) ?>
                </div>
                <h3 style="font-size:22px; color:var(--navy); margin-bottom:15px;">Confirm Request Submission</h3>
                <p style="font-size:16px; color:#475569; line-height:1.6; max-width:500px; margin:0 auto 30px;">
                    By clicking submit, your application for <strong><?= e($item['name']) ?></strong> will be officially registered. You will be held accountable according to USTP campus guidelines.
                </p>
                
                <div style="display:flex; justify-content:center; gap:15px;">
                    <button type="button" class="btn btn-secondary btn-lg" onclick="nextStep(3)">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-lg" style="padding:0 40px;">Submit Request</button>
                </div>
            </div>
        </div>

      </form>
    </div>
  </div>
<?php endif; ?>

<script>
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
    // Validation before moving forward
    if (step === 2) {
        if (!document.getElementById('termsCheck').checked) {
            alert('Please read and agree to the Accountability Guidelines to proceed.');
            return;
        }
    }
    
    if (step === 3) {
        // Validate Form Step
        const p = document.getElementById('purposeSelect').value;
        const op = document.getElementById('otherPurposeInput').value;
        const q = document.getElementById('qty').value;
        const dn = document.getElementById('date_needed').value;
        const rd = document.getElementById('return_date').value;
        const rt = document.getElementById('return_time').value;
        
        if (!p || (p==='Other' && !op) || !q || !dn || !rd || !rt) {
            alert('Please fill out all required fields.');
            return;
        }
        
        // Populate Review Step
        document.getElementById('revPurpose').innerText = p === 'Other' ? op : p;
        document.getElementById('revQty').innerText = q;
        document.getElementById('revDate').innerText = dn;
        document.getElementById('revReturn').innerText = rd + ' ' + rt;
    }

    // Update UI
    document.querySelectorAll('.step-pane').forEach(el => el.classList.remove('active'));
    document.getElementById('step' + step).classList.add('active');

    // Update Indicators
    for (let i = 1; i <= 4; i++) {
        const ind = document.getElementById('step' + i + '-ind');
        if (i < step) {
            ind.className = 'step completed';
            ind.querySelector('.step-circle').innerHTML = '<?= icon('check', 20) ?>';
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