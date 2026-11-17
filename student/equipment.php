<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
$user = requireRole(['student', 'faculty']);

$activeTab = 'equipment';
$useEditorialShell = true;
$editorialTopbarTitle = 'Equipment Catalog';
require_once __DIR__ . '/../includes/header.php';

$pdo = getDBConnection();

// Force refresh user data from DB to ensure department/contact is available
if ($pdo && !empty($user['school_id'])) {
    $ustmt = $pdo->prepare("SELECT * FROM users WHERE school_id = ?");
    $ustmt->execute([$user['school_id']]);
    $dbUser = $ustmt->fetch();
    if ($dbUser) {
        $user['id'] = $dbUser['id']; // Fix for null session id
        $user['department'] = $dbUser['department'];
        $user['year_level'] = $dbUser['year_level'];
        $user['section'] = $dbUser['section'];
        $user['phone'] = $dbUser['phone'];
    }
}

$submitted = false;
$txCode = '';
$submitItemName = '';
$needsFacultyGlobal = false;
$formError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_borrow_request') {
    requireCsrfToken();
    // 3a. Terms accepted validation
    $termsAccepted = isset($_POST['terms_accepted']) && $_POST['terms_accepted'] === '1';
    if (!$termsAccepted) {
        $formError = 'You must read and agree to the USTP Accountability Guidelines before submitting.';
    }
    
    $eq_id = (int)($_POST['equipment_id'] ?? 0);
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
    
    // 3d. Purpose non-empty
    if (!$formError && $purpose === '') {
        $formError = 'Please provide a valid purpose for borrowing.';
    }
    if (!$formError && $room_destination === '') {
        $formError = 'Please specify the Room or Location where the equipment will be used.';
    }
    
    // 3c. Return date / time in the future
    if (!$formError) {
        $returnTimestamp = strtotime($expected_return_datetime);
        if ($returnTimestamp === false || $returnTimestamp <= time()) {
            $formError = 'Expected return date and time must be in the future.';
        }
    }
    
    // Fetch and validate equipment
    $itm = null;
    if (!$formError && $pdo) {
        $chk = $pdo->prepare("SELECT * FROM equipment WHERE id = ?");
        $chk->execute([$eq_id]);
        $itm = $chk->fetch();
        
        // 3b. Equipment existence, active flag, status === 'Available', requested qty
        if (!$itm) {
            $formError = 'Selected equipment does not exist.';
        } elseif ((int)$itm['is_active'] === 0) {
            $formError = 'Selected equipment has been retired and is no longer available for borrowing.';
        } elseif ($itm['status'] !== 'Available') {
            $formError = 'Selected equipment is currently not available for borrowing.';
        } elseif ($qty < 1) {
            $formError = 'Requested quantity must be at least 1.';
        } elseif ($qty > (int)$itm['available_quantity']) {
            $formError = 'Requested quantity (' . $qty . ') exceeds available stock (' . (int)$itm['available_quantity'] . ').';
        }
    }
    
    // 3e. Enforce System Settings policies & faculty endorsement
    if (!$formError && $itm && $pdo) {
        $formError = validateBorrowPolicyRules(
            $pdo,
            (int)$user['id'],
            (int)strtotime($borrow_datetime),
            (int)strtotime($expected_return_datetime),
            false
        );
    }

    if (!$formError && $itm) {
        $sysCfgEq = getSystemSettings($pdo);
        $enforceFaculty = (($sysCfgEq['enforce_faculty_approval'] ?? '1') === '1');
        $needsFacultyGlobal = $enforceFaculty && (stripos($itm['restriction'], 'Faculty') !== false);
        if ($needsFacultyGlobal && $user['role'] === 'student') {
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
    }
    
    if (!$formError && $itm && $pdo) {
        try {
            $txCode = generateTransactionCode($pdo);
            $submitItemName = $itm['name'];
            $faculty_status = ($needsFacultyGlobal && $user['role'] === 'student') ? 'Pending' : 'N/A';
            $request_status = ($faculty_status === 'Pending') ? 'Faculty Approval' : 'Pending';
            $assigned_faculty_id = ($needsFacultyGlobal && $user['role'] === 'student') ? $faculty_id : null;
            
            $insert = $pdo->prepare("
                INSERT INTO borrowing_requests 
                (request_code, user_id, equipment_id, quantity, purpose, room_destination, borrow_date, expected_return_date, status, faculty_id, faculty_approval_status, custodian_approval_status, terms_accepted) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', 1)
            ");
            if ($insert->execute([$txCode, $user['id'], $itm['id'], $qty, $purpose, $room_destination, $borrow_datetime, $expected_return_datetime, $request_status, $assigned_faculty_id, $faculty_status])) {
                $submitted = true;
                $newReqId = (int)$pdo->lastInsertId();

                // Trigger Notifications
                if ($assigned_faculty_id && $faculty_status === 'Pending') {
                    createNotification(
                        $pdo,
                        $assigned_faculty_id,
                        "New Endorsement Request: " . $txCode,
                        $user['name'] . " requested " . $qty . "x " . $itm['name'] . " for " . $purpose . ". Requires your review.",
                        'faculty_pending',
                        $newReqId
                    );
                } else {
                    notifyCustodians(
                        $pdo,
                        "New Borrow Request: " . $txCode,
                        $user['name'] . " requested " . $qty . "x " . $itm['name'] . ". Ready for custodian review.",
                        'custodian_pending',
                        $newReqId
                    );
                }

                $statusDesc = ($faculty_status === 'Pending') ? 'Awaiting Faculty Approval' : 'Pending';
                createNotification(
                    $pdo,
                    $user['id'],
                    "Request Submitted: " . $txCode,
                    "Your request for " . $qty . "x " . $itm['name'] . " has been submitted. Status: " . $statusDesc . ".",
                    'request_submitted',
                    $newReqId
                );

                // Dispatch PHPMailer notification to Faculty/Borrower
                notifyBorrowRequestSubmitted($pdo, $newReqId);
            } else {
                $formError = 'Failed to submit borrowing request due to a database error.';
            }
        } catch (Exception $e) {
            $formError = formatSafeError($e, 'Failed to submit borrowing request. Please try again.');
        }
    }
}

// Fetch active faculty for endorsement dropdown
$activeFacultyList = [];
if ($pdo) {
    try {
        $activeFacultyList = $pdo->query("SELECT id, school_id, full_name, department FROM users WHERE role = 'faculty' AND status = 'active' ORDER BY full_name ASC")->fetchAll();
    } catch (Exception $e) {}
}

$equipment = [];
if ($pdo) {
    try {
        $stmt = $pdo->query("SELECT * FROM equipment WHERE is_active = 1 ORDER BY id DESC");
        while ($row = $stmt->fetch()) {
            $equipment[] = ['id'=>$row['id'],'code'=>$row['code'],'name'=>$row['name'],'category'=>$row['category'],'image'=>$row['image_path']??'','total'=>$row['total_quantity'],'available'=>$row['available_quantity'],'condition'=>$row['condition_status'],'status'=>$row['status'],'restriction'=>$row['restriction'],'location'=>$row['location'],'description'=>$row['description']];
        }
    } catch (PDOException $e) {}
}

$category = isset($_GET['cat']) ? $_GET['cat'] : 'all';
$q = trim(isset($_GET['q']) ? $_GET['q'] : '');
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;

$categories = ['all'=>'All','Audio/Visual'=>'Audio/Visual','Computer Peripherals'=>'Computer Peripherals','Laboratory & Instrument'=>'Laboratory & Instrument','Facility and Keys'=>'Facility and Keys','Cables and Power'=>'Cables and Power'];

$filtered = array_filter($equipment, function ($eq) use ($category, $q) {
    if ($category !== 'all' && $eq['category'] !== $category) return false;
    if ($q !== '') {
        if (strpos(strtolower($eq['name'] . ' ' . $eq['code'] . ' ' . $eq['description']), strtolower($q)) === false) return false;
    }
    return true;
});

$itemsPerPage = 9;
$totalItems = count($filtered);
$totalPages = ceil($totalItems / $itemsPerPage);
if ($page > $totalPages && $totalPages > 0) $page = $totalPages;
$offset = ($page - 1) * $itemsPerPage;
$pagedData = array_slice($filtered, $offset, $itemsPerPage);
?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pages/student_equipment.css?v=<?= filemtime(__DIR__ . '/../assets/css/pages/student_equipment.css') ?>">
<?php if (!empty($formError)): ?>
    <div class="alert alert-danger" style="margin-bottom:16px;"><?= e($formError) ?></div>
<?php endif; ?>
<div class="ec-toolbar">
  <div class="ec-search-wrap">
    <span class="ec-search-icon"><?= icon('search',15) ?></span>
    <input type="search" id="catalogSearchInput" class="ec-search-input" placeholder="Search equipment by name, code, or description..." value="<?= e($q) ?>" oninput="filterCatalog()" onkeydown="if(event.key==='Enter') event.preventDefault();">
    <span class="ec-kbd">Ctrl K</span>
  </div>
  <select id="catalogCategorySelect" class="ec-select" onchange="filterCatalog()">
    <?php foreach ($categories as $key => $label): ?><option value="<?= e($key) ?>" <?= $category === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
  </select>
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:30px;margin-top:20px;" id="catalogGrid">
  <?php foreach ($equipment as $eq): 
    $avail = (int)$eq['available'];
    $total = (int)$eq['total'];
    $isAvail = $avail > 0;
    $searchBlob = strtolower($eq['name'] . ' ' . $eq['code'] . ' ' . $eq['category'] . ' ' . $eq['description'] . ' ' . $eq['location']);
  ?>
    <div class="catalog-card eq-item-card" data-cat="<?= e($eq['category']) ?>" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>" onclick='openEqDetailModal(<?= htmlspecialchars(json_encode($eq),ENT_QUOTES,'UTF-8') ?>)'>
      <!-- Stock pill badge on top-left of image preview -->
      <div class="stock-badge-pill" style="border: 1px solid <?= $isAvail ? '#a7f3d0' : '#fecaca' ?>; color: <?= $isAvail ? '#059669' : '#dc2626' ?>;">
        <span class="stock-dot" style="background: <?= $isAvail ? '#10b981' : '#ef4444' ?>;"></span>
        <?= $isAvail ? ($avail . ' available') : 'Not Available' ?>
      </div>
      <?php $isStrictCard = stripos((string)($eq['restriction'] ?? ''), 'Faculty') !== false; ?>
      <?php if ($isStrictCard): ?>
      <div style="position:absolute;top:14px;right:14px;z-index:2;background:#fffbeb;color:#b45309;border:1px solid #fde68a;font-size:10.5px;font-weight:700;padding:3px 9px;border-radius:999px;">
        Faculty Approval Required
      </div>
      <?php endif; ?>

      <div style="width:100%;height:260px;padding:40px;display:flex;align-items:center;justify-content:center;position:relative;">
        <?php if (!empty($eq['image'])): ?><img src="<?= BASE_URL . e($eq['image']) ?>" style="max-width:100%;max-height:100%;object-fit:contain;"><?php else: ?><div style="color:#cbd5e1;"><?= icon('image',64) ?></div><?php endif; ?>
      </div>
      
      <div style="padding:20px;border-top:1px solid #f4f4f5;background:#fff;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
          <div class="font-bold text-navy" style="font-size:17px;font-weight:600;color:#111827;"><?= e($eq['name']) ?></div>
          <div style="color:#d1d5db;"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="7" y1="17" x2="17" y2="7"></line><polyline points="7 7 17 7 17 17"></polyline></svg></div>
        </div>
        <div style="color:#6b7280;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:12px;"><?= e($eq['description']) ?: e($eq['category']) ?></div>
        
        <div style="display:flex;justify-content:space-between;align-items:center;padding-top:10px;border-top:1px dashed #e2e8f0;">
          <div style="font-size:12px;color:#64748b;display:flex;align-items:center;gap:5px;">
            <span>Available:</span>
            <strong style="color:<?= $isAvail ? '#059669' : '#dc2626' ?>;font-size:13px;">
              <?= $avail ?> <?= $avail === 1 ? 'unit' : 'units' ?>
            </strong>
          </div>
          <div style="font-size:11px;color:#94a3b8;font-family:monospace;">
            <?= $avail ?> / <?= $total ?> in stock
          </div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<!-- Catalog Pagination (3 x 3 Grid = 9 items per page) -->
<div id="catalogPagination" class="cems-pagination" style="display:none; margin-top: 25px; border: 1px solid var(--border); border-radius: 10px;">
  <div class="cems-pagination-info" id="catalogPaginationInfo">Showing 1 to 9 of 9 equipment items</div>
  <div class="cems-pagination-buttons" id="catalogPaginationButtons"></div>
</div>

<div id="catalogNoMatches" class="empty-state" style="display:none; margin-top:30px;">
  <div class="icon"><?= icon('package',48) ?></div>
  <h3>No Matches Found</h3>
  <p>No equipment matches your search keywords or selected category.</p>
</div>
<!-- 1. Detail Modal (Minimal Editorial) -->
<div id="eqDetailModal" class="logeq-modal-backdrop" onclick="if(event.target===this) closeEqDetailModal();">
    <div class="logeq-modal logeq-modal-lg" style="flex-direction:row;min-height:340px;">
        <button type="button" onclick="closeEqDetailModal()" class="logeq-modal-close" style="position:absolute;top:14px;right:14px;z-index:10;" aria-label="Close"><?= icon('x',16) ?></button>
        <div id="modalImageContainer" style="width:42%;background:#F8FAFC;display:flex;align-items:center;justify-content:center;padding:28px;border-right:1px solid #F1F5F9;">
            <img id="modalImg" src="" style="max-width:100%;max-height:220px;object-fit:contain;display:none;">
            <div id="modalImgIcon" style="color:#CBD5E1;display:none;"><?= icon('image',64) ?></div>
        </div>
        <div style="width:58%;padding:24px;display:flex;flex-direction:column;">
            <div style="margin-bottom:10px;padding-right:28px;">
                <div id="modalCode" class="font-mono" style="font-size:11px;font-weight:600;color:#64748B;margin-bottom:2px;"></div>
                <h2 id="modalName" style="margin:0 0 8px 0;font-size:18px;color:#0F172A;font-weight:700;"></h2>
                <div id="modalStatusBadge" style="display:flex;gap:6px;flex-wrap:wrap;"></div>
            </div>
            <p id="modalDesc" style="font-size:13px;color:#475569;margin-bottom:16px;line-height:1.5;"></p>
            <div class="logeq-modal-kv" style="margin-bottom:16px;">
                <div><span class="logeq-kv-label">Category</span><span id="modalCat" class="logeq-kv-val"></span></div>
                <div><span class="logeq-kv-label">Location</span><span id="modalLoc" class="logeq-kv-val"></span></div>
            </div>
            <div style="flex-grow:1;"></div>
            <div style="margin-bottom:16px;">
                <div style="display:flex;justify-content:space-between;font-size:12px;font-weight:600;color:#334155;margin-bottom:6px;"><span>Availability</span><span id="modalAvailText" class="font-mono" style="color:#0F172A;"></span></div>
                <div class="progress-bar" style="height:6px;background:#E2E8F0;border-radius:999px;overflow:hidden;"><div id="modalAvailBar" style="height:100%;background:#0F1E36;border-radius:999px;transition:width 0.4s;"></div></div>
            </div>
            <button type="button" id="modalBorrowBtn" class="logeq-mbtn logeq-mbtn-primary" style="width:100%;height:40px;font-size:13.5px;" onclick="openWizardModal()">Request to Borrow</button>
        </div>
    </div>
</div>
<!-- 2. Wizard Modal (Minimal Editorial) -->
<?php
$sysSettings = function_exists('getSystemSettings') ? getSystemSettings($pdo) : [];
$penaltyNoticeText = $sysSettings['penalty_policy_notice'] ?? 'Late returns and unreturned items are flagged as Overdue and may result in borrowing suspension or replacement liability.';
?>
<div id="wizardModal" class="logeq-modal-backdrop" onclick="if(event.target===this) closeWizardModal();">
    <div class="logeq-modal logeq-modal-lg" style="max-width:620px;max-height:92vh;">
        <div class="logeq-modal-head">
            <div>
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                    <h2 class="logeq-modal-title">Borrowing Request</h2>
                    <span id="wizardEqCode" class="font-mono" style="font-size:11px;font-weight:600;background:#F1F5F9;color:#0F1E36;padding:2px 8px;border-radius:6px;"></span>
                </div>
                <div class="logeq-modal-sub" style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                    <span id="wizardEqName"></span>
                    <span>&bull;</span>
                    <span id="wizardEqAvail" style="color:#B45309;font-weight:600;"></span>
                </div>
            </div>
            <button type="button" class="logeq-modal-close" onclick="closeWizardModal()" aria-label="Close">
                <?= icon('x', 16) ?>
            </button>
        </div>

        <!-- Stepper Bar -->
        <div style="background:#F8FAFC;padding:14px 24px 12px;border-bottom:1px solid #F1F5F9;">
            <div class="stepper" id="stepper" style="margin-bottom:0;">
                <div class="step active" id="step1-ind"><div class="step-circle">1</div><div class="step-label">Guidelines</div></div>
                <div class="step" id="step2-ind"><div class="step-circle">2</div><div class="step-label">Details</div></div>
                <div class="step" id="step3-ind"><div class="step-circle">3</div><div class="step-label">Review</div></div>
                <div class="step" id="step4-ind"><div class="step-circle">4</div><div class="step-label">Submit</div></div>
            </div>
        </div>

        <!-- Scrollable Modal Body -->
        <div class="logeq-modal-body" style="padding:20px 24px;">
            <!-- Inline Validation Error Banner (replaces browser alert()) -->
            <div id="wizErrorBanner" style="display:none;background:#fef2f2;border:1px solid #fecaca;border-left:4px solid #dc2626;color:#991b1b;padding:11px 14px;border-radius:8px;margin-bottom:16px;font-size:13px;font-weight:600;align-items:center;justify-content:space-between;gap:10px;">
                <div style="display:flex;align-items:center;gap:8px;">
                    <span style="color:#dc2626;display:flex;align-items:center;"><?= icon('alert-triangle', 16) ?></span>
                    <span id="wizErrorText">Please complete all required fields.</span>
                </div>
                <button type="button" onclick="hideWizError()" style="background:none;border:none;color:#991b1b;cursor:pointer;padding:2px;"><?= icon('x', 14) ?></button>
            </div>

            <form method="post" id="borrowForm" action="equipment.php">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="submit_borrow_request">
                <input type="hidden" name="equipment_id" id="wizEqId" value="">

                <!-- STEP 1: USTP Accountability Guidelines -->
                <div class="step-pane active" id="step1">
                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:18px;margin-bottom:16px;">
                        <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;padding-bottom:10px;border-bottom:1px solid #e2e8f0;">
                            <div style="width:32px;height:32px;border-radius:8px;background:#e0e7ff;color:#122746;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                <?= icon('shield', 16) ?>
                            </div>
                            <div>
                                <div style="font-size:14px;font-weight:800;color:#0f172a;">USTP Borrower Accountability Guidelines</div>
                                <div style="font-size:11.5px;color:#64748b;">Please review the mandatory campus equipment borrowing policies below</div>
                            </div>
                        </div>

                        <div style="display:grid;gap:8px;">
                            <div style="display:flex;align-items:flex-start;gap:10px;background:#fff;padding:9px 12px;border-radius:8px;border:1px solid #f1f5f9;">
                                <span style="width:20px;height:20px;border-radius:50%;background:#eff6ff;color:#1d4ed8;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;">1</span>
                                <div style="font-size:12.5px;color:#334155;line-height:1.45;"><strong>Full Accountability:</strong> The borrower is solely responsible for the safekeeping and condition of the equipment while checked out.</div>
                            </div>
                            <div style="display:flex;align-items:flex-start;gap:10px;background:#fff;padding:9px 12px;border-radius:8px;border:1px solid #f1f5f9;">
                                <span style="width:20px;height:20px;border-radius:50%;background:#eff6ff;color:#1d4ed8;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;">2</span>
                                <div style="font-size:12.5px;color:#334155;line-height:1.45;"><strong>Punctual Return:</strong> Equipment must be returned to the Custodian on or before the agreed return date and time.</div>
                            </div>
                            <div style="display:flex;align-items:flex-start;gap:10px;background:#fff;padding:9px 12px;border-radius:8px;border:1px solid #f1f5f9;">
                                <span style="width:20px;height:20px;border-radius:50%;background:#eff6ff;color:#1d4ed8;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;">3</span>
                                <div style="font-size:12.5px;color:#334155;line-height:1.45;"><strong>Damage Reporting:</strong> Any malfunction, defect, or accidental damage must be reported immediately to the Property Custodian.</div>
                            </div>
                            <div style="display:flex;align-items:flex-start;gap:10px;background:#fff;padding:9px 12px;border-radius:8px;border:1px solid #f1f5f9;">
                                <span style="width:20px;height:20px;border-radius:50%;background:#eff6ff;color:#1d4ed8;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;">4</span>
                                <div style="font-size:12.5px;color:#334155;line-height:1.45;"><strong>Non-Transferable &amp; Official Use:</strong> Borrowed items are strictly for official academic/campus use and <strong>MUST NOT</strong> be transferred to another person.</div>
                            </div>
                        </div>

                        <div style="margin-top:10px;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:9px 12px;font-size:12px;color:#92400e;display:flex;align-items:flex-start;gap:8px;">
                            <span style="color:#d97706;flex-shrink:0;margin-top:1px;"><?= icon('alert-circle', 15) ?></span>
                            <div><strong>Penalty Notice:</strong> <?= e($penaltyNoticeText) ?></div>
                        </div>
                    </div>

                    <label id="termsLabelBox" for="termsCheck" style="display:flex;align-items:center;gap:12px;cursor:pointer;font-size:13.5px;color:#0f172a;font-weight:700;padding:14px 16px;border:2px solid #cbd5e1;border-radius:10px;background:#fff;transition:all 0.2s;" onclick="updateTermsCardStyle()">
                        <input type="checkbox" id="termsCheck" name="terms_accepted" value="1" style="width:18px;height:18px;accent-color:#122746;cursor:pointer;" onchange="updateTermsCardStyle()">
                        <span>I have read, understood, and agree to the USTP Accountability Guidelines.</span>
                    </label>

                    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:20px;padding-top:14px;border-top:1px solid #f1f5f9;">
                        <button type="button" class="btn btn-secondary" onclick="closeWizardModal()">Cancel</button>
                        <button type="button" class="btn btn-primary" onclick="nextStep(2)" style="padding:10px 20px;">Continue to Details &rarr;</button>
                    </div>
                </div>

                <!-- STEP 2: Request Form -->
                <div class="step-pane" id="step2">
                    <div class="form-group" id="facultySelectGroup" style="display:none;background:#fffbeb;border:1px solid #fde68a;padding:14px;border-radius:10px;margin-bottom:14px;">
                        <label class="form-label" style="color:#92400e;font-weight:700;margin-bottom:3px;display:flex;align-items:center;gap:6px;">
                            <?= icon('shield', 15) ?> Select Endorsing Instructor / Faculty *
                        </label>
                        <p style="font-size:12px;color:#b45309;margin:0 0 8px 0;">
                            This equipment requires faculty endorsement before the Custodian can release it.
                        </p>
                        <select name="faculty_id" id="facultySelect" style="display:none;">
                            <option value="">-- Select Supervising Instructor --</option>
                            <?php foreach ($activeFacultyList as $fac): ?>
                                <option value="<?= (int)$fac['id'] ?>"><?= e($fac['full_name']) ?> (<?= e($fac['department'] ?? 'Faculty') ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <div class="logeq-combo-wrap" id="wizFacultyComboWrap">
                            <div class="logeq-combo-input-box">
                                <span class="logeq-combo-search-icon"><?= icon('search', 15) ?></span>
                                <input type="text" id="facultySearchInput" class="form-control logeq-combo-input" placeholder="Search instructor name or click to select..." autocomplete="off" oninput="onWizFacultyType()" onfocus="openWizFacultyMenu()" onclick="openWizFacultyMenu()">
                                <button type="button" class="logeq-combo-chevron" onclick="toggleWizFacultyMenu(event)" title="Show Instructors">
                                    <?= icon('chevron-down', 15) ?>
                                </button>
                            </div>
                            <div class="logeq-combo-menu" id="facultyComboMenu">
                                <?php if (empty($activeFacultyList)): ?>
                                    <div class="logeq-combo-empty">No active faculty accounts found.</div>
                                <?php else: ?>
                                    <?php foreach ($activeFacultyList as $fac): 
                                        $facDept = !empty($fac['department']) ? $fac['department'] : 'Faculty';
                                        $facLabel = $fac['full_name'] . ' (' . $facDept . ')';
                                        $facSearch = strtolower($fac['full_name'] . ' ' . ($fac['school_id'] ?? '') . ' ' . $facDept);
                                    ?>
                                        <div class="logeq-combo-item wiz-fac-option"
                                             data-id="<?= (int)$fac['id'] ?>"
                                             data-label="<?= e($facLabel) ?>"
                                             data-search="<?= e($facSearch) ?>"
                                             onclick="selectWizFaculty(<?= (int)$fac['id'] ?>, '<?= e(addslashes($facLabel)) ?>')">
                                            <div class="logeq-combo-item-main">
                                                <span class="logeq-combo-item-name"><?= e($fac['full_name']) ?></span>
                                                <span class="logeq-combo-item-sub"><?= e($fac['school_id'] ?? 'FACULTY') ?></span>
                                            </div>
                                            <span class="logeq-combo-item-badge"><?= e($facDept) ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                    <div class="logeq-combo-empty" id="wizFacNoMatch" style="display:none;">No matching instructor found.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="grid-2" style="gap:14px;">
                        <div class="form-group" style="margin-bottom:12px;">
                            <label class="form-label">Purpose of Borrowing *</label>
                            <select name="purpose" id="purposeSelect" class="form-control" required onchange="toggleOtherPurpose();hideWizError();">
                                <option value="">-- Select Purpose --</option>
                                <option value="Academic / Class Project">Academic / Class Project</option>
                                <option value="Laboratory Activity">Laboratory Activity</option>
                                <option value="Official Campus Event">Official Campus Event</option>
                                <option value="Thesis / Capstone Research">Thesis / Capstone Research</option>
                                <option value="Other">Other (Specify)</option>
                            </select>
                        </div>
                        <div class="form-group" style="margin-bottom:12px;">
                            <label class="form-label" style="display:flex;justify-content:space-between;">
                                <span>Quantity *</span>
                                <span id="wizMaxQtyHint" style="font-size:11px;color:#059669;font-weight:700;"></span>
                            </label>
                            <input type="number" name="qty" id="qty" class="form-control" min="1" required oninput="hideWizError()">
                        </div>
                    </div>

                    <div class="form-group" id="otherPurposeDiv" style="display:none;margin-bottom:12px;">
                        <label class="form-label">Specify Purpose *</label>
                        <input type="text" name="other_purpose" id="otherPurposeInput" class="form-control" placeholder="Please describe your specific academic or event purpose..." oninput="hideWizError()">
                    </div>

                    <div class="form-group" style="margin-bottom:14px;">
                        <label class="form-label" style="display:flex;align-items:center;gap:5px;">
                            <?= icon('map-pin', 14) ?> Room / Location Where Equipment Will Be Used *
                        </label>
                        <input type="text" name="room_destination" id="roomDestinationInput" class="form-control" placeholder="Select a room below or type destination (e.g. AVR, CL - 1, CL - 2, Room 101, Room 102)" required oninput="hideWizError();syncWizRoomPills();">
                        <div style="display:flex;flex-wrap:wrap;gap:7px;margin-top:8px;align-items:center;">
                            <span style="font-size:11.5px;color:#64748b;font-weight:700;">Quick Pick:</span>
                            <?php foreach (['AVR', 'CL - 1', 'CL - 2', 'Room 101', 'Room 102'] as $quickRoom): ?>
                                <button type="button" class="wiz-room-pill" data-room="<?= e($quickRoom) ?>" onclick="document.getElementById('roomDestinationInput').value='<?= e($quickRoom) ?>';hideWizError();syncWizRoomPills();" style="background:#f8fafc;border:1.5px solid #cbd5e1;color:#080C16;border-radius:999px;padding:4px 12px;font-size:12px;font-weight:700;cursor:pointer;transition:all 0.15s;"><?= e($quickRoom) ?></button>
                            <?php endforeach; ?>
                        </div>
                        <script>
                        function syncWizRoomPills() {
                            var inp = document.getElementById('roomDestinationInput');
                            var cur = inp ? inp.value.trim() : '';
                            document.querySelectorAll('.wiz-room-pill').forEach(function(p) {
                                if (p.getAttribute('data-room') === cur) {
                                    p.style.background = '#F5B82E';
                                    p.style.borderColor = '#D97706';
                                    p.style.color = '#080C16';
                                    p.style.boxShadow = '0 2px 8px rgba(245, 184, 46, 0.35)';
                                } else {
                                    p.style.background = '#f8fafc';
                                    p.style.borderColor = '#cbd5e1';
                                    p.style.color = '#080C16';
                                    p.style.boxShadow = 'none';
                                }
                            });
                        }
                        </script>
                    </div>

                    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;">
                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label">Date Needed *</label>
                            <input type="date" name="date_needed" id="date_needed" class="form-control" required value="<?= date('Y-m-d') ?>" onchange="hideWizError()">
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label">Return Date *</label>
                            <input type="date" name="return_date" id="return_date" class="form-control" required value="<?= date('Y-m-d', strtotime('+1 day')) ?>" onchange="hideWizError()">
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label">Return Time *</label>
                            <input type="time" name="return_time" id="return_time" class="form-control" required value="17:00" onchange="hideWizError()">
                        </div>
                    </div>

                    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:22px;padding-top:14px;border-top:1px solid #f1f5f9;">
                        <button type="button" class="btn btn-secondary" onclick="nextStep(1)">&larr; Back</button>
                        <button type="button" class="btn btn-primary" onclick="nextStep(3)" style="padding:10px 20px;">Review Request &rarr;</button>
                    </div>
                </div>

                <!-- STEP 3: Review Summary -->
                <div class="step-pane" id="step3">
                    <div class="summary-card" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:14px 16px;margin-bottom:12px;">
                        <div style="font-size:11px;color:#64748b;font-weight:800;margin-bottom:8px;text-transform:uppercase;letter-spacing:0.05em;">Borrower Information</div>
                        <div style="display:flex;align-items:center;gap:14px;">
                            <div style="width:42px;height:42px;background:#0F1E36;color:#F5B82E;border:2px solid #F5B82E;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:17px;flex-shrink:0;">
                                <?= strtoupper(substr($user['name'], 0, 1)) ?>
                            </div>
                            <div style="flex:1;min-width:0;">
                                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                    <span style="font-weight:800;color:#0f172a;font-size:15px;"><?= e($user['name']) ?></span>
                                    <span class="font-mono font-bold text-navy" style="background:#e0e7ff;padding:2px 7px;border-radius:4px;font-size:11.5px;"><?= e($user['school_id']) ?></span>
                                    <span style="text-transform:capitalize;font-size:11.5px;font-weight:700;color:#475569;background:#e2e8f0;padding:2px 7px;border-radius:4px;"><?= e($user['role']) ?></span>
                                </div>
                                <div style="color:#64748b;font-size:12.5px;margin-top:4px;display:flex;flex-wrap:wrap;gap:10px;">
                                    <span><?= e($user['department'] ?? 'No Department') ?><?php if ($user['role'] === 'student' && !empty($user['year_level'])): ?> &bull; <?= e($user['year_level']) ?> Yr - Sec <?= e($user['section']) ?><?php endif; ?></span>
                                    <span>&bull; Contact: <strong style="color:#334155;"><?= e($user['phone'] ?? 'No phone provided') ?></strong></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="summary-card" style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:14px 16px;margin-bottom:12px;">
                        <div style="font-size:11px;color:#64748b;font-weight:800;margin-bottom:10px;text-transform:uppercase;letter-spacing:0.05em;">Borrowing Schedule &amp; Destination</div>
                        <div class="grid-2" style="font-size:13px;gap:10px;">
                            <div style="background:#f8fafc;padding:8px 11px;border-radius:7px;border:1px solid #f1f5f9;">
                                <div style="font-size:11px;color:#64748b;">Quantity Requested</div>
                                <strong id="revQty" style="color:#0f172a;font-size:14px;">1</strong>
                            </div>
                            <div style="background:#f8fafc;padding:8px 11px;border-radius:7px;border:1px solid #f1f5f9;">
                                <div style="font-size:11px;color:#64748b;">Purpose</div>
                                <strong id="revPurpose" style="color:#0f172a;">-</strong>
                            </div>
                            <div style="background:#f8fafc;padding:8px 11px;border-radius:7px;border:1px solid #f1f5f9;grid-column:span 2;">
                                <div style="font-size:11px;color:#64748b;">Room / Location of Use</div>
                                <strong id="revRoom" style="color:#122746;font-size:13.5px;">-</strong>
                            </div>
                            <div style="background:#f8fafc;padding:8px 11px;border-radius:7px;border:1px solid #f1f5f9;">
                                <div style="font-size:11px;color:#64748b;">Date Needed</div>
                                <strong id="revDate" style="color:#0f172a;">-</strong>
                            </div>
                            <div style="background:#f8fafc;padding:8px 11px;border-radius:7px;border:1px solid #f1f5f9;">
                                <div style="font-size:11px;color:#64748b;">Expected Return</div>
                                <strong id="revReturn" style="color:#b45309;">-</strong>
                            </div>
                        </div>
                        <div id="revFacRow" style="display:none;margin-top:10px;background:#fffbeb;border:1px solid #fde68a;border-radius:7px;padding:8px 11px;font-size:12.5px;color:#92400e;">
                            <span style="font-weight:600;">Endorsing Instructor:</span> <strong id="revFacName">-</strong>
                        </div>
                    </div>

                    <div class="route-box" id="revRouteBox"></div>

                    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:20px;padding-top:14px;border-top:1px solid #f1f5f9;">
                        <button type="button" class="btn btn-secondary" onclick="nextStep(2)">&larr; Edit Details</button>
                        <button type="button" class="btn btn-primary" onclick="nextStep(4)" style="padding:10px 20px;">Proceed to Submit &rarr;</button>
                    </div>
                </div>

                <!-- STEP 4: Final Confirmation -->
                <div class="step-pane" id="step4">
                    <div style="text-align:center;padding:20px 16px;">
                        <div style="width:64px;height:64px;border-radius:50%;background:#eff6ff;border:2px solid #bfdbfe;color:#122746;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;">
                            <?= icon('send', 28) ?>
                        </div>
                        <h3 style="font-size:20px;font-weight:800;color:#122746;margin-bottom:8px;">Confirm Borrowing Request</h3>
                        <p style="font-size:13.5px;color:#475569;max-width:440px;margin:0 auto 24px;line-height:1.55;">
                            By submitting this request, your application will be logged with an official transaction code and routed for approval.
                        </p>
                        <div style="display:flex;justify-content:center;gap:12px;">
                            <button type="button" class="btn btn-secondary" onclick="nextStep(3)">&larr; Back to Review</button>
                            <button type="submit" class="btn btn-primary" style="padding:11px 26px;font-size:14.5px;">
                                <?= icon('check', 16) ?> Submit Official Request
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
<!-- 3. Success Modal (Minimal Editorial) -->
<?php if ($submitted): ?>
<div id="successModal" class="logeq-modal-backdrop" style="display:flex;">
    <div class="logeq-modal logeq-modal-sm">
        <div class="logeq-modal-head">
            <div>
                <h2 class="logeq-modal-title">Request Submitted</h2>
                <div class="logeq-modal-sub">Application for <?= e($submitItemName) ?></div>
            </div>
            <button type="button" class="logeq-modal-close" onclick="document.getElementById('successModal').style.display='none'" aria-label="Close"><?= icon('x', 16) ?></button>
        </div>
        <div class="logeq-modal-body" style="text-align:center;">
            <div class="logeq-modal-kv" style="grid-template-columns:1fr;text-align:center;margin-bottom:14px;">
                <span class="logeq-kv-label">Transaction Code</span>
                <span class="font-mono" style="font-size:24px;font-weight:800;color:#0F1E36;margin-top:2px;"><?= e($txCode) ?></span>
            </div>
            <?php if ($needsFacultyGlobal && $user['role'] === 'student'): ?>
                <div style="background:#FFFBEB;border:1px solid #FDE68A;color:#92400E;border-radius:8px;padding:10px 12px;font-size:12.5px;text-align:left;"><strong>Next Step:</strong> Faculty endorsement is required.</div>
            <?php else: ?>
                <div style="background:#ECFDF5;border:1px solid #A7F3D0;color:#065F46;border-radius:8px;padding:10px 12px;font-size:12.5px;text-align:left;"><strong>Next Step:</strong> Proceed to the Custodian for release.</div>
            <?php endif; ?>
        </div>
        <div class="logeq-modal-foot">
            <button type="button" class="logeq-mbtn" onclick="document.getElementById('successModal').style.display='none'">Close</button>
            <button type="button" class="logeq-mbtn logeq-mbtn-primary" onclick="window.print()">Print Slip</button>
        </div>
    </div>
</div>
<?php endif; ?>
<script>
let currentEq=null;const userRole='<?= $user['role'] ?>';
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
        box.style.color = '#0f172a';
    }
}
function buildItemPolicyRules(eq){
    const needsFac = eq.restriction && eq.restriction.toLowerCase().includes('faculty');
    const cond = eq.condition || 'Good';
    const cat = (eq.category || '').toLowerCase();
    const rules = [];
    if (needsFac) {
        rules.push('<strong>Restriction Policy:</strong> Strict — Requires active Faculty / Instructor endorsement prior to Custodian release.');
    } else {
        rules.push('<strong>Restriction Policy:</strong> Standard — Direct Property Custodian verification and release.');
    }
    rules.push('<strong>Release &amp; Return Condition:</strong> Item is currently in <strong>' + cond + '</strong> condition and must be returned in the same working state with all cables/accessories intact.');
    if (cat.includes('laboratory') || cat.includes('audio')) {
        rules.push('<strong>Overdue Policy / Sanction:</strong> High-Value Lab/AV Tier — Late return incurs temporary borrowing suspension (7–14 days) and academic clearance hold until inspected.');
    } else if (cat.includes('key')) {
        rules.push('<strong>Overdue Policy / Sanction:</strong> Facility Key Tier — Must be returned immediately after class/room session; late return incurs formal incident report and clearance hold.');
    } else {
        rules.push('<strong>Overdue Policy / Sanction:</strong> Standard Tier — Late return incurs an official warning (1st Offense), laboratory service duty, or temporary borrowing suspension.');
    }
    return { needsFac, rules };
}
function openEqDetailModal(eq){
    currentEq=eq;
    if(eq.image&&eq.image.trim()!==''){document.getElementById('modalImg').src='<?= BASE_URL ?>'+eq.image;document.getElementById('modalImg').style.display='block';document.getElementById('modalImgIcon').style.display='none';}
    else{document.getElementById('modalImg').style.display='none';document.getElementById('modalImgIcon').style.display='block';}
    document.getElementById('modalCode').innerText=eq.code;
    document.getElementById('modalName').innerText=eq.name;document.getElementById('modalLoc').innerText=eq.location||'N/A';
    document.getElementById('modalCat').innerText=eq.category;
    document.getElementById('modalDesc').innerText=eq.description||'No description provided.';
    let bHtml='';
    if(eq.status==='Available') bHtml='<span class="badge" style="background:#ecfdf5;color:#059669;border:1px solid #a7f3d0;">Available</span>';
    else if(eq.status==='Unavailable' || eq.status==='Not Available') bHtml='<span class="badge" style="background:#fef2f2;color:#dc2626;border:1px solid #fecaca;">Not Available</span>';
    else bHtml='<span class="badge" style="background:#fff7ed;color:#ea580c;border:1px solid #fed7aa;">Maintenance</span>';
    const pol = buildItemPolicyRules(eq);
    if (pol.needsFac) {
        bHtml += ' <span class="badge" style="background:#fffbeb;color:#b45309;border:1px solid #fde68a;">Faculty Approval Required</span>';
    }
    document.getElementById('modalStatusBadge').innerHTML=bHtml;
    document.getElementById('modalAvailText').innerText=eq.available+' / '+eq.total;
    let pct=eq.total>0?Math.round((eq.available/eq.total)*100):0;
    let bc='#152B52';if(pct===0) bc='#ef4444';else if(pct<=30) bc='#f59e0b';
    document.getElementById('modalAvailBar').style.width='0%';setTimeout(()=>{document.getElementById('modalAvailBar').style.width=pct+'%';document.getElementById('modalAvailBar').style.background=bc;},50);
    let btn=document.getElementById('modalBorrowBtn');
    if(eq.available<1||eq.status!=='Available'){btn.style.opacity='0.5';btn.style.pointerEvents='none';btn.innerText='Not Available';}
    else{btn.style.opacity='1';btn.style.pointerEvents='auto';btn.innerText='Request to Borrow';}
    document.getElementById('eqDetailModal').style.display='flex';
}
function closeEqDetailModal(){document.getElementById('eqDetailModal').style.display='none';}
function openWizardModal(){
    closeEqDetailModal();
    document.getElementById('borrowForm').reset();
    document.getElementById('wizEqId').value=currentEq.id;
    document.getElementById('wizardEqName').innerText=currentEq.name;
    document.getElementById('wizardEqCode').innerText=currentEq.code || '';
    document.getElementById('wizardEqAvail').innerText=currentEq.available + ' of ' + currentEq.total + ' available';
    document.getElementById('wizMaxQtyHint').innerText='Max: ' + currentEq.available;
    document.getElementById('qty').max=currentEq.available;
    document.getElementById('qty').value=1;
    const pol = buildItemPolicyRules(currentEq);
    let needsFac = pol.needsFac;
    const wizPolBanner = document.getElementById('wizItemPolicyBanner');
    if (wizPolBanner) {
        wizPolBanner.innerHTML = '<div style="font-weight:800;margin-bottom:4px;color:#122746;">Item-Specific Rules &amp; Return Conditions (' + (currentEq.name || '') + '):</div><ul style="margin:0;padding-left:18px;line-height:1.45;">' + pol.rules.map(r => '<li>' + r + '</li>').join('') + '</ul>';
    }
    let rh = '<div><?= icon('git-merge',20) ?></div><div style="flex:1;"><div style="font-size:11px;opacity:0.8;">Approval Route</div>';
    if(needsFac && userRole === 'student'){
        rh += '<div>Student Request &rarr; <strong>Faculty Endorsement</strong> &rarr; Custodian Release</div></div>';
    } else {
        rh += '<div>Direct Submission &rarr; <strong>Custodian Verification &amp; Release</strong></div></div>';
    }
    document.getElementById('revRouteBox').innerHTML=rh;
    let facGroup = document.getElementById('facultySelectGroup');
    let facSelect = document.getElementById('facultySelect');
    let facSearch = document.getElementById('facultySearchInput');
    let facMenu = document.getElementById('facultyComboMenu');
    if (facSearch) {
        facSearch.value = '';
        facSearch.classList.remove('has-selection');
    }
    if (facMenu) {
        facMenu.classList.remove('open');
    }
    if (facGroup && facSelect) {
        if (needsFac && userRole === 'student') {
            facGroup.style.display = 'block';
            facSelect.required = true;
            facSelect.value = '';
        } else {
            facGroup.style.display = 'none';
            facSelect.required = false;
            facSelect.value = '';
        }
    }
    document.getElementById('termsCheck').checked=false;
    updateTermsCardStyle();
    hideWizError();
    toggleOtherPurpose();
    nextStep(1);
    document.getElementById('wizardModal').style.display='flex';
}
function closeWizardModal(){document.getElementById('wizardModal').style.display='none';}
function toggleOtherPurpose(){
    const s=document.getElementById('purposeSelect').value;const d=document.getElementById('otherPurposeDiv');const i=document.getElementById('otherPurposeInput');
    if(s==='Other'){d.style.display='block';i.required=true;}else{d.style.display='none';i.required=false;i.value='';}
}
function filterWizFacultyOptions(query) {
    var q = (query || '').toLowerCase().trim();
    var items = document.querySelectorAll('.wiz-fac-option');
    var matchCount = 0;
    items.forEach(function(item) {
        var searchBlob = item.getAttribute('data-search') || '';
        var label = (item.getAttribute('data-label') || '').toLowerCase();
        var visible = (!q || searchBlob.indexOf(q) !== -1 || label.indexOf(q) !== -1);
        item.style.display = visible ? 'flex' : 'none';
        if (visible) matchCount++;
    });
    var noMatch = document.getElementById('wizFacNoMatch');
    if (noMatch) {
        noMatch.style.display = (items.length > 0 && matchCount === 0) ? 'block' : 'none';
    }
}
function onWizFacultyType() {
    var inp = document.getElementById('facultySearchInput');
    var sel = document.getElementById('facultySelect');
    var menu = document.getElementById('facultyComboMenu');
    if (!inp || !menu) return;
    if (sel) sel.value = '';
    inp.classList.remove('has-selection');
    hideWizError();
    filterWizFacultyOptions(inp.value);
    menu.classList.add('open');
}
function openWizFacultyMenu() {
    var inp = document.getElementById('facultySearchInput');
    var sel = document.getElementById('facultySelect');
    var menu = document.getElementById('facultyComboMenu');
    if (!inp || !menu) return;
    // If an instructor is already selected, show all options on click; otherwise filter by typed text
    var queryToFilter = (sel && sel.value) ? '' : inp.value;
    filterWizFacultyOptions(queryToFilter);
    menu.classList.add('open');
}
function toggleWizFacultyMenu(e) {
    if (e) e.stopPropagation();
    var menu = document.getElementById('facultyComboMenu');
    var inp = document.getElementById('facultySearchInput');
    if (!menu) return;
    if (menu.classList.contains('open')) {
        menu.classList.remove('open');
    } else {
        filterWizFacultyOptions('');
        menu.classList.add('open');
        if (inp) inp.focus();
    }
}
function selectWizFaculty(id, label) {
    var sel = document.getElementById('facultySelect');
    var inp = document.getElementById('facultySearchInput');
    var menu = document.getElementById('facultyComboMenu');
    if (sel) sel.value = String(id);
    if (inp) {
        inp.value = label;
        inp.classList.add('has-selection');
    }
    if (menu) menu.classList.remove('open');
    hideWizError();
}
document.addEventListener('click', function(e) {
    var wrap = document.getElementById('wizFacultyComboWrap');
    var menu = document.getElementById('facultyComboMenu');
    if (wrap && menu && !wrap.contains(e.target)) {
        menu.classList.remove('open');
    }
});
function nextStep(step){
    hideWizError();
    if(step===2&&!document.getElementById('termsCheck').checked){
        const box = document.getElementById('termsLabelBox');
        if (box) {
            box.style.borderColor = '#dc2626';
            box.style.background = '#fef2f2';
        }
        showWizError('Palihog i-check una ang "I have read, understood, and agree to the USTP Accountability Guidelines" sa dili pa mopadayon.');
        return;
    }
    if(step===3){
        const p=document.getElementById('purposeSelect').value;
        const op=document.getElementById('otherPurposeInput').value.trim();
        const rm=document.getElementById('roomDestinationInput').value.trim();
        const q=parseInt(document.getElementById('qty').value, 10);
        const maxQ=parseInt(document.getElementById('qty').max, 10) || 1;
        const dn=document.getElementById('date_needed').value;
        const rd=document.getElementById('return_date').value;
        const rt=document.getElementById('return_time').value;
        const facSelect = document.getElementById('facultySelect');
        if (facSelect && facSelect.required && !facSelect.value) {
            showWizError('Please select an endorsing faculty instructor for this restricted equipment.');
            return;
        }
        if(!p||(p==='Other'&&!op)){
            showWizError('Please select or specify your purpose for borrowing.');
            return;
        }
        if(!rm){
            showWizError('Please enter or select the Room / Location where the equipment will be used.');
            return;
        }
        if(!q || q < 1 || q > maxQ){
            showWizError('Please enter a valid quantity between 1 and ' + maxQ + '.');
            return;
        }
        if(!dn||!rd||!rt){
            showWizError('Please fill in the Date Needed, Expected Return Date, and Return Time.');
            return;
        }
        document.getElementById('revPurpose').innerText=p==='Other'?op:p;
        document.getElementById('revRoom').innerText=rm;
        document.getElementById('revQty').innerText=q + (q === 1 ? ' unit' : ' units');
        document.getElementById('revDate').innerText=dn;
        document.getElementById('revReturn').innerText=rd+' '+rt;
        const revFacRow = document.getElementById('revFacRow');
        if (revFacRow) {
            if (facSelect && facSelect.value) {
                revFacRow.style.display = 'block';
                document.getElementById('revFacName').innerText = facSelect.options[facSelect.selectedIndex].text;
            } else {
                revFacRow.style.display = 'none';
            }
        }
    }
    document.querySelectorAll('.step-pane').forEach(el=>el.classList.remove('active'));document.getElementById('step'+step).classList.add('active');
    for(let i=1;i<=4;i++){
        const ind=document.getElementById('step'+i+'-ind');
        if(i<step){ind.className='step completed';ind.querySelector('.step-circle').innerHTML='<?= icon('check',16) ?>';}
        else if(i===step){ind.className='step active';ind.querySelector('.step-circle').innerHTML=i;}
        else{ind.className='step';ind.querySelector('.step-circle').innerHTML=i;}
    }
}
document.getElementById('eqDetailModal').addEventListener('click',function(e){if(e.target===this)closeEqDetailModal();});
document.getElementById('wizardModal').addEventListener('click',function(e){if(e.target===this)closeWizardModal();});

var catalogCurrentPage = 1;
var catalogPageSize = 9; // 3 x 3 grid = 9 items per page

function filterCatalog(resetPage) {
    if (resetPage !== false) {
        catalogCurrentPage = 1;
    }
    var searchInput = document.getElementById('catalogSearchInput');
    var catSelect = document.getElementById('catalogCategorySelect');
    if (!searchInput || !catSelect) return;
    
    var searchVal = searchInput.value.toLowerCase().trim();
    var catVal = catSelect.value;
    var cards = Array.from(document.querySelectorAll('.eq-item-card'));
    
    var matchedCards = cards.filter(function(card) {
        var cardCat = card.getAttribute('data-cat') || '';
        var searchBlob = card.getAttribute('data-search') || '';
        var matchesCat = (catVal === 'all' || catVal === '' || cardCat === catVal);
        var matchesSearch = (searchVal === '' || searchBlob.indexOf(searchVal) !== -1);
        return matchesCat && matchesSearch;
    });

    var totalMatched = matchedCards.length;
    var totalPages = Math.ceil(totalMatched / catalogPageSize) || 1;
    if (catalogCurrentPage > totalPages) {
        catalogCurrentPage = 1;
    }

    var startIndex = (catalogCurrentPage - 1) * catalogPageSize;
    var endIndex = Math.min(startIndex + catalogPageSize, totalMatched);

    cards.forEach(function(card) {
        card.style.display = 'none';
    });

    for (var i = startIndex; i < endIndex; i++) {
        matchedCards[i].style.display = 'flex';
    }

    var noMatch = document.getElementById('catalogNoMatches');
    if (noMatch) {
        noMatch.style.display = (totalMatched === 0) ? 'block' : 'none';
    }

    renderCatalogPagination(totalMatched, totalPages);
}

function renderCatalogPagination(totalMatched, totalPages) {
    var pagContainer = document.getElementById('catalogPagination');
    var infoEl = document.getElementById('catalogPaginationInfo');
    var btnContainer = document.getElementById('catalogPaginationButtons');
    if (!pagContainer || !infoEl || !btnContainer) return;

    if (totalMatched === 0) {
        pagContainer.style.display = 'none';
        return;
    }

    pagContainer.style.display = 'flex';
    var startNum = (catalogCurrentPage - 1) * catalogPageSize + 1;
    var endNum = Math.min(catalogCurrentPage * catalogPageSize, totalMatched);
    infoEl.innerText = 'Showing ' + startNum + ' to ' + endNum + ' of ' + totalMatched + ' equipment items';

    if (totalPages <= 1) {
        btnContainer.innerHTML = '';
        return;
    }

    var html = '';
    html += '<button type="button" class="cems-page-btn" ' + (catalogCurrentPage === 1 ? 'disabled' : '') + ' onclick="goCatalogPage(' + (catalogCurrentPage - 1) + ')">&laquo; Prev</button>';

    for (var p = 1; p <= totalPages; p++) {
        if (p === 1 || p === totalPages || (p >= catalogCurrentPage - 2 && p <= catalogCurrentPage + 2)) {
            var activeClass = (p === catalogCurrentPage) ? ' active' : '';
            html += '<button type="button" class="cems-page-btn' + activeClass + '" onclick="goCatalogPage(' + p + ')">' + p + '</button>';
        } else if (p === catalogCurrentPage - 3 || p === catalogCurrentPage + 3) {
            html += '<span class="cems-page-ellipsis">...</span>';
        }
    }

    html += '<button type="button" class="cems-page-btn" ' + (catalogCurrentPage === totalPages ? 'disabled' : '') + ' onclick="goCatalogPage(' + (catalogCurrentPage + 1) + ')">Next &raquo;</button>';

    btnContainer.innerHTML = html;
}

function goCatalogPage(p) {
    catalogCurrentPage = p;
    filterCatalog(false);
    var head = document.querySelector('.ec-toolbar') || document.querySelector('.page-head');
    if (head) {
        head.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}
document.addEventListener('keydown', function(e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        var inp = document.getElementById('catalogSearchInput');
        if (inp) inp.focus();
    }
});
document.addEventListener('DOMContentLoaded', function() { filterCatalog(true); });
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>






