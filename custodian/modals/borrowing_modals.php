<!-- Full Borrowing Transaction Details Modal (Scrollable with Hidden Scrollbar) -->
<div id="custodianDetailModal" class="modal-overlay" style="display:none; position:fixed; inset:0; background:rgba(8,12,22,0.68); backdrop-filter:blur(4px); z-index:9999; align-items:center; justify-content:center; padding:16px;">
  <div class="card" style="width:100%; max-width:580px; max-height:calc(100vh - 32px); display:flex; flex-direction:column; border-radius:16px; overflow:hidden; box-shadow:0 25px 50px -12px rgba(0,0,0,0.45); background:#fff; border:1px solid rgba(255,255,255,0.2);">
    <!-- Header -->
    <div style="padding:14px 20px; border-bottom:3.5px solid #F5B82E; display:flex; justify-content:space-between; align-items:center; background:linear-gradient(135deg, #080C16 0%, #0F1E36 55%, #152B52 100%); color:#fff; flex-shrink:0;">
      <div>
        <div style="display:flex; align-items:center; gap:8px;">
          <h2 style="margin:0; font-size:16.5px; font-weight:800; color:#fff;">Transaction Details</h2>
          <span id="cdmStatusBadge"></span>
        </div>
        <div style="font-family:'JetBrains Mono', monospace; font-size:12px; color:#F5B82E; font-weight:700; margin-top:2px;" id="cdmReqCode"></div>
      </div>
      <button type="button" onclick="closeCustodianDetailModal()" style="background:rgba(255,255,255,0.12); border:none; cursor:pointer; color:#fff; width:30px; height:30px; display:flex; align-items:center; justify-content:center; border-radius:8px;" title="Close">
        <?= icon('x', 16) ?>
      </button>
    </div>

    <!-- Scrollable Body (Hidden Scrollbar) -->
    <div class="no-visible-scrollbar" style="padding:18px 20px; flex:1;">
      <!-- 1. Equipment & Serial Strip -->
      <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:12px 14px; margin-bottom:14px; display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
        <div style="display:flex; align-items:center; gap:12px;">
          <div id="cdmEqImg" style="width:48px; height:48px; flex-shrink:0;"></div>
          <div>
            <div style="font-size:15.5px; font-weight:800; color:#080C16;" id="cdmEqName"></div>
            <div style="font-size:12px; color:#64748b; margin-top:2px;">
              <strong class="font-mono" id="cdmEqCode" style="color:#152B52;"></strong>
              <span style="margin:0 5px; color:#cbd5e1;">&bull;</span>
              <span id="cdmEqCat"></span>
            </div>
          </div>
        </div>
        <div id="cdmSerialWrap" style="text-align:right;"></div>
      </div>

      <!-- 2. Borrower Complete Profile -->
      <div style="border:1px solid #e2e8f0; border-radius:12px; padding:12px 14px; margin-bottom:14px; background:#fff;">
        <div style="font-size:11px; font-weight:800; color:#080C16; text-transform:uppercase; letter-spacing:0.05em; margin-bottom:8px; display:flex; align-items:center; gap:6px;">
          <span style="color:#D97706; display:inline-flex;"><?= icon('user', 14) ?></span> Borrower Information
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; font-size:12.5px;">
          <div>
            <div style="font-size:10.5px; color:#64748b; font-weight:700; text-transform:uppercase;">Full Name</div>
            <div style="font-weight:800; color:#080C16; margin-top:1px;" id="cdmUserName"></div>
          </div>
          <div>
            <div style="font-size:10.5px; color:#64748b; font-weight:700; text-transform:uppercase;">ID &amp; Role</div>
            <div class="font-mono" style="font-weight:700; color:#152B52; margin-top:1px;" id="cdmUserRole"></div>
          </div>
          <div>
            <div style="font-size:10.5px; color:#64748b; font-weight:700; text-transform:uppercase;">Contact Phone</div>
            <div class="font-mono" style="font-weight:700; color:#D97706; margin-top:1px;" id="cdmUserPhone"></div>
          </div>
          <div>
            <div style="font-size:10.5px; color:#64748b; font-weight:700; text-transform:uppercase;">Email Address</div>
            <div style="font-weight:600; color:#334155; margin-top:1px; word-break:break-all;" id="cdmUserEmail"></div>
          </div>
          <div style="grid-column:span 2;">
            <div style="font-size:10.5px; color:#64748b; font-weight:700; text-transform:uppercase;">Department / Year &amp; Section</div>
            <div style="font-weight:600; color:#334155; margin-top:1px;" id="cdmUserDept"></div>
          </div>
        </div>
      </div>

      <!-- 3. Room & Purpose Grid -->
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:14px;">
        <div style="border:1px solid #e2e8f0; border-radius:10px; padding:10px 12px; background:#fff;">
          <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700;">Room &amp; Quantity</div>
          <div style="font-size:13px; font-weight:800; color:#080C16; margin-top:2px;">
            <span id="cdmQty"></span> unit(s) &bull; <span id="cdmRoom" style="color:#D97706;"></span>
          </div>
        </div>
        <div style="border:1px solid #e2e8f0; border-radius:10px; padding:10px 12px; background:#fff;">
          <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700;">Purpose</div>
          <div style="font-size:13px; font-weight:700; color:#080C16; margin-top:2px;" id="cdmPurpose"></div>
        </div>
      </div>

      <!-- Real-Time Borrowing & Return Log -->
      <div style="background:#FFF8EB; border:1px solid #FDE68A; border-radius:10px; padding:12px 14px; margin-bottom:14px;">
        <div style="font-size:10.5px; text-transform:uppercase; color:#92400E; font-weight:800; letter-spacing:0.5px; margin-bottom:8px; display:flex; align-items:center; gap:6px;">
          <?= icon('clock', 13) ?> Real-Time Borrowing &amp; Return Log
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; font-size:12px;">
          <div style="background:#fff; border:1px solid #FDE68A; border-radius:8px; padding:8px 10px;">
            <div style="color:#64748b; font-size:10px; font-weight:700; text-transform:uppercase;">Borrowed (Released)</div>
            <div id="cdmBorrowedAt" class="font-mono" style="font-weight:800; color:#080C16; font-size:12px; margin-top:2px;">—</div>
          </div>
          <div style="background:#fff; border:1px solid #FDE68A; border-radius:8px; padding:8px 10px;">
            <div style="color:#64748b; font-size:10px; font-weight:700; text-transform:uppercase;">Returned (Actual)</div>
            <div id="cdmReturnedAt" class="font-mono" style="font-weight:800; color:#15803d; font-size:12px; margin-top:2px;">—</div>
          </div>
          <div style="background:#fff; border:1px solid #e2e8f0; border-radius:8px; padding:7px 10px;">
            <div style="color:#64748b; font-size:10px; font-weight:700; text-transform:uppercase;">Requested On</div>
            <div id="cdmRequestedAt" class="font-mono" style="font-weight:600; color:#475569; font-size:11.5px; margin-top:2px;">—</div>
          </div>
          <div style="background:#fff; border:1px solid #e2e8f0; border-radius:8px; padding:7px 10px;">
            <div style="color:#64748b; font-size:10px; font-weight:700; text-transform:uppercase;">Expected Return Deadline</div>
            <div id="cdmDueAt" class="font-mono" style="font-weight:700; color:#B45309; font-size:11.5px; margin-top:2px;">—</div>
          </div>
        </div>
      </div>

      <!-- 4. Endorsement & Inspection Summary -->
      <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:11px 14px; font-size:12px; display:flex; flex-direction:column; gap:7px;">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
          <div>
            <span style="font-weight:700; color:#334155;">Faculty Endorsement:</span>
            <span id="cdmFacInfo" style="color:#475569; margin-left:4px;"></span>
          </div>
          <span id="cdmFacBadge"></span>
        </div>
        <div id="cdmFacRemarks" style="display:none; font-size:11.5px; color:#64748b; font-style:italic;"></div>
        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; border-top:1px dashed #e2e8f0; padding-top:6px;">
          <div>
            <span style="font-weight:700; color:#334155;">Condition (Out / In):</span>
            <span id="cdmConditions" style="color:#080C16; font-weight:700; margin-left:4px;"></span>
          </div>
          <span id="cdmCustRemarks" style="font-size:11.5px; color:#64748b; font-style:italic;"></span>
        </div>
      </div>

      <!-- 5. Damage / Penalty Section (only shown if actual issue exists) -->
      <div id="cdmDamageBox" style="display:none; margin-top:10px; background:#fef2f2; border:1px solid #fecaca; border-radius:10px; padding:10px 14px; font-size:12px; color:#7f1d1d;">
        <div style="font-weight:800; color:#991b1b; margin-bottom:3px; display:flex; align-items:center; justify-content:space-between;">
          <span style="display:inline-flex; align-items:center; gap:5px;"><?= icon('alert', 14) ?> Accountability / Damage Note</span>
          <span id="cdmPenaltyBadge" style="font-size:11px; font-weight:800;"></span>
        </div>
        <div id="cdmDamageText"></div>
      </div>
    </div>

    <!-- Footer -->
    <div style="padding:12px 20px; background:#f8fafc; border-top:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center; flex-shrink:0;">
      <button type="button" class="btn btn-secondary btn-sm" onclick="closeCustodianDetailModal()">Close</button>
      <div id="cdmFooterActions" style="display:flex; gap:8px;"></div>
    </div>
  </div>
</div>

<!-- Quick Walk-in Borrow Modal (Aligned to LOGEQ Midnight Navy & Academic Gold) -->
<div id="walkinModal" class="modal-overlay" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(8,12,22,0.68);backdrop-filter:blur(4px);z-index:9999;align-items:center;justify-content:center;overflow-y:auto;padding:16px;">
  <div class="card" style="width:100%;max-width:740px;border-radius:16px;overflow:hidden;box-shadow:0 25px 50px -12px rgba(0,0,0,0.45);margin:auto;background:#fff;border:1px solid rgba(255,255,255,0.2);">
    <div style="background:linear-gradient(135deg, #080C16 0%, #0F1E36 55%, #152B52 100%); border-bottom:3.5px solid #F5B82E; color:#fff; display:flex; justify-content:space-between; align-items:center; padding:16px 24px;">
      <div>
        <div style="display:flex; align-items:center; gap:9px;">
          <span style="color:#F5B82E; display:flex; align-items:center;"><?= icon('key', 18) ?></span>
          <h2 style="font-size:17.5px; font-weight:800; margin:0; color:#fff;">Quick Walk-in Equipment Checkout</h2>
        </div>
        <div style="font-size:12px; color:#cbd5e1; margin-top:3px;">Custodian Counter &bull; Instant checkout for keys, remotes, and same-day classroom items</div>
      </div>
      <button type="button" onclick="closeWalkinModal()" style="background:rgba(255,255,255,0.12); border:none; color:#fff; cursor:pointer; width:32px; height:32px; border-radius:8px; display:flex; align-items:center; justify-content:center;">
        <?= icon('x', 18) ?>
      </button>
    </div>

    <form method="post" id="walkinForm" style="padding:22px 24px;">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="quick_walkin_borrow">

      <div style="display:grid; grid-template-columns: 1fr 1fr; gap:18px; margin-bottom:16px;">
        <!-- Borrower Selection -->
        <div class="form-group" style="margin-bottom:0;">
          <label style="font-size:12px; font-weight:700; color:#334155; text-transform:uppercase; letter-spacing:0.5px; display:block; margin-bottom:6px;">
            Borrower (Student / Faculty) <span style="color:#ef4444;">*</span>
          </label>
          <select name="borrower_id" id="walkinBorrowerSelect" style="display:none;" onchange="updateBorrowerPreview()">
            <option value="">-- Select Active Borrower --</option>
            <?php foreach ($activeBorrowers as $ab): ?>
              <option value="<?= (int)$ab['id'] ?>" 
                data-school-id="<?= e($ab['school_id']) ?>"
                data-role="<?= e(strtoupper($ab['role'])) ?>"
                data-name="<?= e($ab['full_name']) ?>"
                data-phone="<?= e($ab['phone'] ?: 'No phone recorded') ?>"
                data-dept="<?= e($ab['department'] ?: 'N/A') ?>">
                [<?= e($ab['school_id']) ?>] <?= e($ab['full_name']) ?> (<?= strtoupper(e($ab['role'])) ?>)
              </option>
            <?php endforeach; ?>
          </select>
          <div class="logeq-combo-wrap" id="walkinBorrowerComboWrap">
            <div class="logeq-combo-input-box">
              <span class="logeq-combo-search-icon"><?= icon('search', 15) ?></span>
              <input type="text" id="walkinBorrowerSearchInput" class="form-control logeq-combo-input" placeholder="Search borrower name or ID..." autocomplete="off" style="font-size:13px;" oninput="onWalkinComboType('borrower')" onfocus="openWalkinComboMenu('borrower')" onclick="openWalkinComboMenu('borrower')">
              <button type="button" class="logeq-combo-chevron" onclick="toggleWalkinComboMenu('borrower', event)" title="Show Borrowers">
                <?= icon('chevron-down', 15) ?>
              </button>
            </div>
            <div class="logeq-combo-menu" id="walkinBorrowerComboMenu">
              <?php if (empty($activeBorrowers)): ?>
                <div class="logeq-combo-empty">No active borrowers found.</div>
              <?php else: ?>
                <?php foreach ($activeBorrowers as $ab): 
                  $bLabel = '[' . $ab['school_id'] . '] ' . $ab['full_name'] . ' (' . strtoupper($ab['role']) . ')';
                  $bSearch = strtolower($ab['full_name'] . ' ' . $ab['school_id'] . ' ' . $ab['role'] . ' ' . ($ab['department'] ?? ''));
                ?>
                  <div class="logeq-combo-item walkin-borrower-opt"
                       data-id="<?= (int)$ab['id'] ?>"
                       data-label="<?= e($bLabel) ?>"
                       data-search="<?= e($bSearch) ?>"
                       onclick="selectWalkinCombo('borrower', <?= (int)$ab['id'] ?>, '<?= e(addslashes($bLabel)) ?>')">
                    <div class="logeq-combo-item-main">
                      <span class="logeq-combo-item-name"><?= e($ab['full_name']) ?></span>
                      <span class="logeq-combo-item-sub"><?= e($ab['school_id']) ?> &bull; <?= e($ab['department'] ?: 'N/A') ?></span>
                    </div>
                    <span class="logeq-combo-item-badge"><?= strtoupper(e($ab['role'])) ?></span>
                  </div>
                <?php endforeach; ?>
                <div class="logeq-combo-empty" id="walkinBorrowerNoMatch" style="display:none;">No matching borrower found.</div>
              <?php endif; ?>
            </div>
          </div>
          <!-- Borrower Quick Card Preview -->
          <div id="walkinBorrowerPreview" style="display:none; margin-top:8px; padding:10px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; font-size:12px;">
            <div style="font-weight:800; color:#080C16;" id="wbName"></div>
            <div style="color:#64748b;" id="wbMeta"></div>
            <div style="color:#D97706; font-weight:700; margin-top:3px; display:flex; align-items:center; gap:4px;">
              <?= icon('phone', 12) ?> <span id="wbPhone"></span>
            </div>
          </div>
        </div>

        <!-- Equipment Selection -->
        <div class="form-group" style="margin-bottom:0;">
          <label style="font-size:12px; font-weight:700; color:#334155; text-transform:uppercase; letter-spacing:0.5px; display:block; margin-bottom:6px;">
            Equipment / Item <span style="color:#ef4444;">*</span>
          </label>
          <select name="equipment_id" id="walkinEquipmentSelect" style="display:none;" onchange="updateEquipmentPreview()">
            <option value="">-- Select Available Item --</option>
            <?php foreach ($availableEquipment as $eq): ?>
              <option value="<?= (int)$eq['id'] ?>"
                data-code="<?= e($eq['code']) ?>"
                data-avail="<?= (int)$eq['available_quantity'] ?>"
                data-loc="<?= e($eq['location'] ?: 'Custodian Office') ?>"
                data-restriction="<?= e($eq['restriction'] ?? 'None') ?>"
                data-name="<?= e($eq['name']) ?>">
                <?= e($eq['name']) ?> (<?= e($eq['code']) ?>) - Stock: <?= (int)$eq['available_quantity'] ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div class="logeq-combo-wrap" id="walkinEquipmentComboWrap">
            <div class="logeq-combo-input-box">
              <span class="logeq-combo-search-icon"><?= icon('search', 15) ?></span>
              <input type="text" id="walkinEquipmentSearchInput" class="form-control logeq-combo-input" placeholder="Search equipment name or code..." autocomplete="off" style="font-size:13px;" oninput="onWalkinComboType('equipment')" onfocus="openWalkinComboMenu('equipment')" onclick="openWalkinComboMenu('equipment')">
              <button type="button" class="logeq-combo-chevron" onclick="toggleWalkinComboMenu('equipment', event)" title="Show Equipment">
                <?= icon('chevron-down', 15) ?>
              </button>
            </div>
            <div class="logeq-combo-menu" id="walkinEquipmentComboMenu">
              <?php if (empty($availableEquipment)): ?>
                <div class="logeq-combo-empty">No available equipment in stock.</div>
              <?php else: ?>
                <?php foreach ($availableEquipment as $eq): 
                  $eqLabel = $eq['name'] . ' (' . $eq['code'] . ') - Stock: ' . (int)$eq['available_quantity'];
                  $eqSearch = strtolower($eq['name'] . ' ' . $eq['code'] . ' ' . ($eq['category'] ?? '') . ' ' . ($eq['location'] ?? ''));
                ?>
                  <div class="logeq-combo-item walkin-equipment-opt"
                       data-id="<?= (int)$eq['id'] ?>"
                       data-label="<?= e($eqLabel) ?>"
                       data-search="<?= e($eqSearch) ?>"
                       onclick="selectWalkinCombo('equipment', <?= (int)$eq['id'] ?>, '<?= e(addslashes($eqLabel)) ?>')">
                    <div class="logeq-combo-item-main">
                      <span class="logeq-combo-item-name"><?= e($eq['name']) ?></span>
                      <span class="logeq-combo-item-sub"><?= e($eq['code']) ?> &bull; <?= e($eq['category']) ?></span>
                    </div>
                    <span class="logeq-combo-item-badge" style="color:#059669; background:#ecfdf5; border-color:#a7f3d0;">Avail: <?= (int)$eq['available_quantity'] ?></span>
                  </div>
                <?php endforeach; ?>
                <div class="logeq-combo-empty" id="walkinEquipmentNoMatch" style="display:none;">No matching equipment found.</div>
              <?php endif; ?>
            </div>
          </div>
          <div id="walkinEquipmentPreview" style="display:none; margin-top:8px; padding:10px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; font-size:12px;">
            <div style="display:flex; justify-content:space-between; align-items:center;">
              <span style="font-weight:800; color:#080C16;" id="weCode"></span>
              <span style="color:#10b981; font-weight:700;" id="weAvail"></span>
            </div>
            <div style="display:flex; justify-content:space-between; align-items:center; margin-top:3px; gap:8px;">
              <span style="color:#64748b;">Location: <span id="weLoc"></span></span>
              <span id="weRestrictBadge" style="display:none; font-size:10px; font-weight:800; background:#FEF3C7; color:#B45309; border:1px solid #FDE68A; padding:1px 7px; border-radius:999px;">Faculty Auth Required</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Instructing / Authorizing Faculty (Shown when Borrower is a Student) -->
      <div id="walkinFacultyWrap" style="display:none; margin-bottom:16px; padding:12px 14px; background:#fffbeb; border:1.5px solid #fde68a; border-radius:10px; transition:all 0.2s ease;">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px; margin-bottom:6px;">
          <label for="walkinFacultySearchInput" style="font-size:12px; font-weight:800; color:#080C16; text-transform:uppercase; letter-spacing:0.4px; display:flex; align-items:center; gap:6px; margin:0;">
            <span style="color:#D97706; display:inline-flex;"><?= icon('shield', 14) ?></span>
            Instructing / Authorizing Faculty <span id="walkinFacReqStar" style="color:#ef4444; display:none;">*</span>
          </label>
          <span id="walkinFacHintBadge" style="font-size:10.5px; font-weight:800; padding:2px 8px; border-radius:999px; background:#FEF3C7; color:#B45309; border:1px solid #FDE68A;">
            Optional
          </span>
        </div>
        <select name="walkin_faculty_id" id="walkinFacultySelect" style="display:none;">
          <option value="">-- Select Instructing Faculty Member --</option>
          <?php foreach ($activeBorrowers as $ab): if (strtolower($ab['role']) !== 'faculty') continue; ?>
            <option value="<?= (int)$ab['id'] ?>">
              [<?= e($ab['school_id']) ?>] <?= e($ab['full_name']) ?> &bull; <?= e($ab['department'] ?: 'Faculty') ?>
            </option>
          <?php endforeach; ?>
        </select>
        <div class="logeq-combo-wrap" id="walkinFacultyComboWrap">
          <div class="logeq-combo-input-box">
            <span class="logeq-combo-search-icon"><?= icon('search', 15) ?></span>
            <input type="text" id="walkinFacultySearchInput" class="form-control logeq-combo-input" placeholder="Search instructing faculty name or ID..." autocomplete="off" style="font-size:13px;" oninput="onWalkinComboType('faculty')" onfocus="openWalkinComboMenu('faculty')" onclick="openWalkinComboMenu('faculty')">
            <button type="button" class="logeq-combo-chevron" onclick="toggleWalkinComboMenu('faculty', event)" title="Show Faculty">
              <?= icon('chevron-down', 15) ?>
            </button>
          </div>
          <div class="logeq-combo-menu" id="walkinFacultyComboMenu">
            <?php 
              $hasFacWalkin = false;
              foreach ($activeBorrowers as $ab): 
                if (strtolower($ab['role']) !== 'faculty') continue;
                $hasFacWalkin = true;
                $fDept = $ab['department'] ?: 'Faculty';
                $fLabel = '[' . $ab['school_id'] . '] ' . $ab['full_name'] . ' (' . $fDept . ')';
                $fSearch = strtolower($ab['full_name'] . ' ' . $ab['school_id'] . ' ' . $fDept);
            ?>
              <div class="logeq-combo-item walkin-faculty-opt"
                   data-id="<?= (int)$ab['id'] ?>"
                   data-label="<?= e($fLabel) ?>"
                   data-search="<?= e($fSearch) ?>"
                   onclick="selectWalkinCombo('faculty', <?= (int)$ab['id'] ?>, '<?= e(addslashes($fLabel)) ?>')">
                <div class="logeq-combo-item-main">
                  <span class="logeq-combo-item-name"><?= e($ab['full_name']) ?></span>
                  <span class="logeq-combo-item-sub"><?= e($ab['school_id']) ?></span>
                </div>
                <span class="logeq-combo-item-badge"><?= e($fDept) ?></span>
              </div>
            <?php endforeach; ?>
            <?php if (!$hasFacWalkin): ?>
              <div class="logeq-combo-empty">No active faculty accounts found.</div>
            <?php else: ?>
              <div class="logeq-combo-empty" id="walkinFacultyNoMatch" style="display:none;">No matching instructor found.</div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Room Destination / Location -->
      <div class="form-group" style="margin-bottom:16px;">
        <label style="font-size:12px; font-weight:700; color:#334155; text-transform:uppercase; letter-spacing:0.5px; display:block; margin-bottom:6px;">
          Student Location / Room Destination <span style="color:#ef4444;">*</span>
        </label>
        <div style="display:flex; gap:10px; align-items:center;">
          <input type="text" name="room_destination" id="walkinRoomInput" class="form-control" placeholder="Select a room below or type destination (e.g. AVR, CL - 1, CL - 2, Room 101, Room 102)" required style="flex:1;" oninput="syncWalkinRoomButtons()">
        </div>
        <div style="display:flex; gap:7px; margin-top:8px; flex-wrap:wrap; align-items:center;">
          <span style="font-size:11.5px; color:#64748b; font-weight:700;">Quick Pick:</span>
          <?php foreach (['AVR', 'CL - 1', 'CL - 2', 'Room 101', 'Room 102'] as $qrRoom): ?>
            <button type="button" class="walkin-room-pill" data-room="<?= e($qrRoom) ?>" onclick="setQuickRoom('<?= e($qrRoom) ?>', this)" style="padding:4px 12px; font-size:12px; font-weight:700; border-radius:999px; background:#f8fafc; color:#080C16; border:1.5px solid #cbd5e1; cursor:pointer; transition:all 0.15s;"><?= e($qrRoom) ?></button>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Duration, Quantity, Tag -->
      <div style="display:grid; grid-template-columns: 1fr 1fr 1fr; gap:15px; margin-bottom:16px;">
        <div class="form-group" style="margin-bottom:0;">
          <label style="font-size:12px; font-weight:700; color:#334155; text-transform:uppercase; letter-spacing:0.5px; display:block; margin-bottom:6px;">
            Duration Limit <span style="color:#ef4444;">*</span>
          </label>
          <select name="duration_hours" class="form-control" required style="font-size:13px;">
            <?php
              $wkCap = max(1, (int)($walkinMaxHours ?? 4));
              $wkPresets = [
                  1 => '1 Hour (Short session)',
                  2 => '2 Hours (Standard Class)',
                  3 => '3 Hours (Laboratory)',
                  4 => '4 Hours (Half Day)',
                  8 => '8 Hours (Full Day)',
              ];
              if (!isset($wkPresets[$wkCap])) {
                  $wkPresets[$wkCap] = $wkCap . ' Hour(s) (Max Policy)';
                  ksort($wkPresets);
              }
              foreach ($wkPresets as $hrs => $lbl):
                  if ($hrs > $wkCap) continue;
                  $sel = ($hrs === min(2, $wkCap)) ? ' selected' : '';
            ?>
              <option value="<?= (int)$hrs ?>"<?= $sel ?>><?= e($lbl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group" style="margin-bottom:0;">
          <label style="font-size:12px; font-weight:700; color:#334155; text-transform:uppercase; letter-spacing:0.5px; display:block; margin-bottom:6px;">
            Quantity
          </label>
          <input type="number" name="quantity" class="form-control" value="1" min="1" max="10" required style="font-size:13px;">
        </div>
        <div class="form-group" style="margin-bottom:0;">
          <label style="font-size:12px; font-weight:700; color:#334155; text-transform:uppercase; letter-spacing:0.5px; display:block; margin-bottom:6px;">
            Key Tag / Specific Serial
          </label>
          <input type="text" name="released_serial" id="walkinSerialInput" class="form-control" placeholder="e.g. Tag #1, SN-01" style="font-size:13px;">
        </div>
      </div>

      <!-- Purpose & Condition -->
      <div style="display:grid; grid-template-columns: 2fr 1fr; gap:15px; margin-bottom:20px;">
        <div class="form-group" style="margin-bottom:0;">
          <label style="font-size:12px; font-weight:700; color:#334155; text-transform:uppercase; letter-spacing:0.5px; display:block; margin-bottom:6px;">
            Purpose / Activity Note
          </label>
          <input type="text" name="purpose" class="form-control" value="Classroom &amp; Laboratory Session" required style="font-size:13px;">
        </div>
        <div class="form-group" style="margin-bottom:0;">
          <label style="font-size:12px; font-weight:700; color:#334155; text-transform:uppercase; letter-spacing:0.5px; display:block; margin-bottom:6px;">
            Counter Condition
          </label>
          <div style="display:flex; gap:15px; align-items:center; height:38px; font-size:13px;">
            <label style="display:flex; align-items:center; gap:5px; cursor:pointer;"><input type="radio" name="condition_before" value="Good" checked style="accent-color:#080C16;"> Good</label>
            <label style="display:flex; align-items:center; gap:5px; cursor:pointer;"><input type="radio" name="condition_before" value="Minor Damage" style="accent-color:#080C16;"> Minor</label>
          </div>
        </div>
      </div>

      <div style="display:flex; justify-content:flex-end; gap:10px; border-top:1px solid #e2e8f0; padding-top:16px;">
        <button type="button" class="btn btn-secondary" onclick="closeWalkinModal()">Cancel</button>
        <button type="submit" class="btn btn-primary" style="font-weight:800;">
          <?= icon('check', 16) ?> Complete Walk-in Checkout
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Release Verification Modal -->
<div id="releaseModal" class="modal-overlay" style="display:none; position:fixed; inset:0; background:rgba(8,12,22,0.72); backdrop-filter:blur(6px); z-index:9999; align-items:center; justify-content:center; padding:16px;">
  <div class="card" style="width:100%; max-width:820px; max-height:calc(100vh - 36px); display:flex; flex-direction:column; border-radius:16px; overflow:hidden; box-shadow:0 25px 60px -15px rgba(0,0,0,0.55); border:1px solid rgba(255,255,255,0.2); background:#fff;">
    <!-- Modal Header (Fixed at top) -->
    <div style="background:linear-gradient(135deg, #080C16 0%, #0F1E36 55%, #152B52 100%); border-bottom:3.5px solid #F5B82E; color:#fff; display:flex; justify-content:space-between; align-items:center; padding:16px 24px; flex-shrink:0;">
      <div>
        <div style="display:flex; align-items:center; gap:8px;">
          <h2 style="font-size:17.5px; font-weight:800; margin:0; color:#fff; letter-spacing:0.02em;">Verify Borrower &amp; Release Equipment</h2>
          <span class="badge" style="background:rgba(245,184,46,0.2); color:#F5B82E; border:1px solid rgba(245,184,46,0.35); font-size:10.5px; font-weight:700;">Counter Inspection</span>
        </div>
        <div style="font-size:12px; color:#cbd5e1; font-weight:500; margin-top:3px;">USTP Jasaan Campus &bull; Physical Handover Verification</div>
      </div>
      <button type="button" onclick="document.getElementById('releaseModal').style.display='none'" style="background:rgba(255,255,255,0.12); border:none; color:#fff; cursor:pointer; width:32px; height:32px; border-radius:8px; display:flex; align-items:center; justify-content:center;" title="Close">
        <?= icon('x', 18) ?>
      </button>
    </div>

    <!-- Scrollable Modal Body -->
    <div class="card-body no-visible-scrollbar" style="padding:20px 24px; overflow-y:auto; flex:1;">
      <!-- Grid: Borrower & Equipment Info -->
      <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:16px; margin-bottom:16px;">
        <!-- Borrower Info Card -->
        <div style="border:1px solid #e2e8f0; border-radius:12px; padding:15px 16px; background:#ffffff; box-shadow:0 1px 3px rgba(0,0,0,0.02);">
          <div style="display:flex; align-items:center; gap:8px; font-weight:800; color:#080C16; margin-bottom:12px; font-size:12px; text-transform:uppercase; letter-spacing:0.04em; border-bottom:1px solid #f1f5f9; padding-bottom:8px;">
            <span style="color:#D97706; display:inline-flex;"><?= icon('user', 15) ?></span> Borrower Information
          </div>
          <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Full Name</div>
              <div style="font-weight:800; font-size:14px; color:#080C16; margin-top:2px;" id="relUserName"></div>
            </div>
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">School ID &amp; Role</div>
              <div style="font-size:12.5px; color:#152B52; font-family:monospace; font-weight:700; margin-top:2px;" id="relUserRole"></div>
            </div>
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Academic Dept / Year</div>
              <div style="font-size:12px; color:#334155; font-weight:600; margin-top:2px;" id="relUserAcad"></div>
            </div>
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Contact Phone</div>
              <div style="font-size:12.5px; color:#0284c7; font-weight:700; font-family:monospace; margin-top:2px;" id="relUserPhone">—</div>
            </div>
          </div>
        </div>

        <!-- Equipment Info Card -->
        <div style="border:1px solid #e2e8f0; border-radius:12px; padding:15px 16px; background:#ffffff; box-shadow:0 1px 3px rgba(0,0,0,0.02);">
          <div style="display:flex; align-items:center; gap:8px; font-weight:800; color:#080C16; margin-bottom:12px; font-size:12px; text-transform:uppercase; letter-spacing:0.04em; border-bottom:1px solid #f1f5f9; padding-bottom:8px;">
            <span style="color:#1769D2; display:inline-flex;"><?= icon('package', 15) ?></span> Equipment Information
          </div>
          <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Equipment Name</div>
              <div style="font-weight:800; font-size:14px; color:#080C16; margin-top:2px;" id="relEqName"></div>
            </div>
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Quantity</div>
              <div style="font-weight:800; font-size:13px; color:#080C16; margin-top:2px;" id="relEqQty"></div>
            </div>
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Equipment Code</div>
              <div style="font-weight:700; font-size:12.5px; color:#1769D2; font-family:monospace; margin-top:2px;" id="relEqCode"></div>
            </div>
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Expected Return</div>
              <div style="font-weight:800; font-size:12px; color:#dc2626; margin-top:2px;" id="relEqReturn"></div>
            </div>
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Purpose</div>
              <div style="font-size:12px; color:#334155; margin-top:2px;" id="relEqPurpose"></div>
            </div>
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Room / Location</div>
              <div style="font-size:12px; color:#0284c7; font-weight:700; margin-top:2px;" id="relRoomDest">—</div>
            </div>
          </div>
        </div>
      </div>

      <!-- Faculty Endorsement Info Card -->
      <div style="border:1px solid #e2e8f0; border-radius:12px; padding:14px 16px; background:#ffffff; margin-bottom:16px; box-shadow:0 1px 3px rgba(0,0,0,0.02);">
        <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:10px; border-bottom:1px solid #f1f5f9; padding-bottom:8px;">
          <div style="display:flex; align-items:center; gap:8px; font-weight:800; color:#080C16; font-size:12px; text-transform:uppercase; letter-spacing:0.04em;">
            <span style="color:#10b981; display:inline-flex;"><?= icon('shield', 15) ?></span> Faculty Endorsement
          </div>
          <span id="relFacBadge" class="badge" style="font-size:10.5px; font-weight:700;"></span>
        </div>
        <div id="relFacContent">
          <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:8px;">
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Endorsing Instructor</div>
              <div style="font-weight:800; font-size:13.5px; color:#080C16; margin-top:2px;" id="relFacName"></div>
            </div>
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Faculty ID &amp; Dept</div>
              <div style="font-size:12px; color:#334155; margin-top:2px;" id="relFacDept"></div>
            </div>
          </div>
          <div>
            <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em; margin-bottom:3px;">Faculty Remarks</div>
            <div style="font-size:12px; color:#1e293b; background:#f8fafc; padding:8px 12px; border-radius:8px; border:1px solid #e2e8f0; font-style:italic;" id="relFacRemarks"></div>
          </div>
        </div>
        <div id="relFacNone" style="display:none; color:#64748b; font-size:12px; line-height:1.4; padding-top:4px;">
          Unrestricted item. Faculty endorsement is not required for this checkout.
        </div>
      </div>

      <!-- Form (Release Details) -->
      <form method="post" id="releaseForm">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="release">
        <input type="hidden" name="request_id" id="relReqId" value="">
        
        <!-- Condition Inspection Before Release (Section 16) -->
        <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:16px;">
          <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:12px;">
            <div style="font-weight:800; color:#080C16; font-size:12px; text-transform:uppercase; letter-spacing:0.04em;">
              Condition Inspection Before Release (Section 16)
            </div>
            <span style="font-size:11px; color:#64748b; font-weight:600;">Handover Physical Assessment</span>
          </div>
          
          <div style="margin-bottom:16px;">
            <div style="font-size:11px; font-weight:700; color:#475569; text-transform:uppercase; margin-bottom:8px;">Observed Physical Condition:</div>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(130px, 1fr)); gap:10px;">
              <label style="display:flex; align-items:center; gap:8px; padding:10px 14px; border:1.5px solid #cbd5e1; border-radius:10px; background:#fff; cursor:pointer; transition:all 0.15s ease;">
                <input type="radio" name="condition_before" value="Good" checked style="accent-color:#10b981; width:16px; height:16px;">
                <span style="font-size:13px; font-weight:700; color:#0f172a;">Good</span>
              </label>
              <label style="display:flex; align-items:center; gap:8px; padding:10px 14px; border:1.5px solid #cbd5e1; border-radius:10px; background:#fff; cursor:pointer; transition:all 0.15s ease;">
                <input type="radio" name="condition_before" value="Minor Damage" style="accent-color:#f59e0b; width:16px; height:16px;">
                <span style="font-size:13px; font-weight:700; color:#0f172a;">Minor Damage</span>
              </label>
              <label style="display:flex; align-items:center; gap:8px; padding:10px 14px; border:1.5px solid #cbd5e1; border-radius:10px; background:#fff; cursor:pointer; transition:all 0.15s ease;">
                <input type="radio" name="condition_before" value="Major Damage" style="accent-color:#ef4444; width:16px; height:16px;">
                <span style="font-size:13px; font-weight:700; color:#0f172a;">Major Damage</span>
              </label>
            </div>
          </div>
          
          <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap:14px;">
            <div class="form-group" style="margin-bottom:0;">
              <label style="font-size:11px; font-weight:700; color:#334155; text-transform:uppercase; margin-bottom:5px; display:block;">
                Specific Serial Code (Assigned Unit) <span style="color:#ef4444;">*</span>
              </label>
              <input type="text" name="released_serial" class="form-control" placeholder="e.g. SN-998822 or Property Tag #" required style="border-radius:8px; border:1.5px solid #cbd5e1; padding:9px 12px; font-size:13px; font-family:monospace; font-weight:700; color:#152B52; background:#fff;">
            </div>
            <div class="form-group" style="margin-bottom:0;">
              <label style="font-size:11px; font-weight:700; color:#334155; text-transform:uppercase; margin-bottom:5px; display:block;">
                Inspection Notes / Included Accessories
              </label>
              <input type="text" name="inspection_notes" class="form-control" placeholder="e.g. Tested functional, includes power cable & bag" style="border-radius:8px; border:1.5px solid #cbd5e1; padding:9px 12px; font-size:13px; background:#fff;">
            </div>
          </div>
        </div>
    </div>

    <!-- Modal Footer (Fixed at bottom) -->
    <div style="background:#f8fafc; border-top:1px solid #e2e8f0; padding:14px 24px; display:flex; justify-content:flex-end; align-items:center; gap:12px; flex-shrink:0;">
      <button type="button" class="btn btn-secondary" onclick="document.getElementById('releaseModal').style.display='none'" style="font-weight:700; padding:9px 18px; border-radius:8px; border:1px solid #cbd5e1; background:#fff; color:#475569;">Cancel</button>
      <button type="submit" class="btn btn-primary" data-loading-text="Releasing..." style="font-weight:800; padding:9px 22px; border-radius:8px; background:linear-gradient(135deg, #152B52 0%, #1769D2 100%); color:#fff; border:none; box-shadow:0 4px 12px rgba(23,105,210,0.25); display:inline-flex; align-items:center; gap:7px;">
        <?= icon('check', 16) ?> Release Equipment
      </button>
    </div>
      </form>
  </div>
</div>

<!-- Return Verification Modal -->
<div id="returnModal" class="modal-overlay" style="display:none; position:fixed; inset:0; background:rgba(8,12,22,0.72); backdrop-filter:blur(6px); z-index:9999; align-items:center; justify-content:center; padding:16px;">
  <div class="card" style="width:100%; max-width:820px; max-height:calc(100vh - 36px); display:flex; flex-direction:column; border-radius:16px; overflow:hidden; box-shadow:0 25px 60px -15px rgba(0,0,0,0.55); border:1px solid rgba(255,255,255,0.2); background:#fff;">
    <!-- Header (Fixed at top) -->
    <div style="background:linear-gradient(135deg, #080C16 0%, #0F1E36 55%, #152B52 100%); border-bottom:3.5px solid #F5B82E; color:#fff; display:flex; justify-content:space-between; align-items:center; padding:16px 24px; flex-shrink:0;">
      <div>
        <div style="display:flex; align-items:center; gap:8px;">
          <h2 style="font-size:17.5px; font-weight:800; margin:0; color:#fff;">Process Equipment Return</h2>
          <span class="badge" style="background:rgba(245,184,46,0.2); color:#F5B82E; border:1px solid rgba(245,184,46,0.35); font-size:10.5px; font-weight:700;">Check-in Counter</span>
        </div>
        <div style="font-size:12px; color:#cbd5e1; font-weight:500; margin-top:3px;">USTP Jasaan Custodian Counter &bull; Transaction: <span id="retTransCode" class="font-mono" style="color:#F5B82E; font-weight:700;"></span></div>
      </div>
      <button type="button" onclick="document.getElementById('returnModal').style.display='none'" style="background:rgba(255,255,255,0.12); border:none; color:#fff; cursor:pointer; width:32px; height:32px; border-radius:8px; display:flex; align-items:center; justify-content:center;" title="Close">
        <?= icon('x', 18) ?>
      </button>
    </div>
    
    <!-- Scrollable Body -->
    <div class="card-body no-visible-scrollbar" style="padding:20px 24px; overflow-y:auto; flex:1;">
      <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:16px; margin-bottom:16px;">
        <!-- Borrower Info Card -->
        <div style="border:1px solid #e2e8f0; border-radius:12px; padding:15px 16px; background:#ffffff; box-shadow:0 1px 3px rgba(0,0,0,0.02);">
          <div style="display:flex; align-items:center; gap:8px; font-weight:800; color:#080C16; margin-bottom:12px; font-size:12px; text-transform:uppercase; letter-spacing:0.04em; border-bottom:1px solid #f1f5f9; padding-bottom:8px;">
            <span style="color:#D97706; display:inline-flex;"><?= icon('user', 15) ?></span> Borrower Information
          </div>
          <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Full Name</div>
              <div style="font-weight:800; font-size:14px; color:#080C16; margin-top:2px;" id="retUserName"></div>
            </div>
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">School ID &amp; Role</div>
              <div style="font-size:12.5px; color:#152B52; font-family:monospace; font-weight:700; margin-top:2px;" id="retUserRole"></div>
            </div>
            <div style="grid-column: span 2;">
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Contact Phone</div>
              <div style="font-size:12.5px; color:#0284c7; font-weight:700; font-family:monospace; margin-top:2px;" id="retUserPhone">—</div>
            </div>
          </div>
        </div>
        
        <!-- Equipment Info Card -->
        <div style="border:1px solid #e2e8f0; border-radius:12px; padding:15px 16px; background:#ffffff; box-shadow:0 1px 3px rgba(0,0,0,0.02);">
          <div style="display:flex; align-items:center; gap:8px; font-weight:800; color:#080C16; margin-bottom:12px; font-size:12px; text-transform:uppercase; letter-spacing:0.04em; border-bottom:1px solid #f1f5f9; padding-bottom:8px;">
            <span style="color:#1769D2; display:inline-flex;"><?= icon('package', 15) ?></span> Equipment Details
          </div>
          <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Equipment Name</div>
              <div style="font-weight:800; font-size:14px; color:#080C16; margin-top:2px;" id="retEqName"></div>
            </div>
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Quantity</div>
              <div style="font-weight:800; font-size:13px; color:#080C16; margin-top:2px;" id="retEqQty"></div>
            </div>
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Specific Serial</div>
              <div style="font-weight:700; font-size:12.5px; color:#1769D2; font-family:monospace; margin-top:2px;" id="retEqSerial"></div>
            </div>
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Borrow Type</div>
              <div style="font-weight:700; font-size:12px; color:#475569; margin-top:2px;" id="retBorrowType">—</div>
            </div>
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Room Location</div>
              <div style="font-size:12px; color:#0284c7; font-weight:700; margin-top:2px;" id="retRoomLoc">—</div>
            </div>
            <div>
              <div style="font-size:10px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.03em;">Released By</div>
              <div style="font-size:12px; color:#334155; margin-top:2px;" id="retRelBy">—</div>
            </div>
          </div>
        </div>
      </div>

      <!-- Condition & Penalty Assessment Form -->
      <form method="post" id="returnForm">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="return">
        <input type="hidden" name="request_id" id="retReqId" value="">
        
        <!-- Condition After Returning -->
        <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:16px; margin-bottom:14px;">
          <div style="font-weight:800; color:#080C16; font-size:12px; text-transform:uppercase; letter-spacing:0.04em; margin-bottom:12px;">
            Equipment Condition After Returning
          </div>
          <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(130px, 1fr)); gap:10px;">
            <label style="display:flex; align-items:center; gap:8px; padding:10px 14px; border:1.5px solid #cbd5e1; border-radius:10px; background:#fff; cursor:pointer;">
              <input type="radio" name="condition_after" value="Good" checked onchange="toggleDamageForm()" style="accent-color:#10b981; width:16px; height:16px;">
              <span style="font-size:13px; font-weight:700; color:#0f172a;">Good</span>
            </label>
            <label style="display:flex; align-items:center; gap:8px; padding:10px 14px; border:1.5px solid #cbd5e1; border-radius:10px; background:#fff; cursor:pointer;">
              <input type="radio" name="condition_after" value="Minor Damage" onchange="toggleDamageForm()" style="accent-color:#f59e0b; width:16px; height:16px;">
              <span style="font-size:13px; font-weight:700; color:#0f172a;">Minor Damage</span>
            </label>
            <label style="display:flex; align-items:center; gap:8px; padding:10px 14px; border:1.5px solid #cbd5e1; border-radius:10px; background:#fff; cursor:pointer;">
              <input type="radio" name="condition_after" value="Major Damage" onchange="toggleDamageForm()" style="accent-color:#ef4444; width:16px; height:16px;">
              <span style="font-size:13px; font-weight:700; color:#0f172a;">Major Damage</span>
            </label>
            <label style="display:flex; align-items:center; gap:8px; padding:10px 14px; border:1.5px solid #cbd5e1; border-radius:10px; background:#fff; cursor:pointer;">
              <input type="radio" name="condition_after" value="Lost" onchange="toggleDamageForm()" style="accent-color:#64748b; width:16px; height:16px;">
              <span style="font-size:13px; font-weight:700; color:#0f172a;">Lost Item</span>
            </label>
          </div>
        </div>

        <!-- Incident / Penalty Section (Dynamically Highlighted) -->
        <div id="damageForm" style="background:#fffbeb; border:1.5px solid #fde68a; border-radius:12px; padding:16px; transition:all 0.2s ease;">
          <div id="damageFormHeader" style="font-weight:800; color:#b45309; font-size:12.5px; text-transform:uppercase; letter-spacing:0.04em; margin-bottom:12px; display:flex; align-items:center; gap:7px;">
            <?= icon('alert-triangle', 16) ?>
            <span>Penalty &amp; Incident Management (Optional if Good Condition)</span>
          </div>

          <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap:14px; margin-bottom:12px;">
            <div class="form-group" style="margin-bottom:0;">
              <label style="font-size:11px; font-weight:700; color:#334155; text-transform:uppercase; margin-bottom:5px; display:block;">Penalty Status:</label>
              <select name="penalty_status" id="retPenaltyStatus" class="form-control" style="background:#fff; border-radius:8px; border:1.5px solid #cbd5e1; padding:9px 12px; font-size:13px; font-weight:600;">
                <option value="No Penalty">No Penalty (Cleared)</option>
                <option value="Assessed">Assessed (Issue Active Penalty)</option>
                <option value="Pending Assessment">Pending Assessment (For Review)</option>
                <option value="Settled">Settled (Resolved Immediately)</option>
              </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
              <label style="font-size:11px; font-weight:700; color:#334155; text-transform:uppercase; margin-bottom:5px; display:block;">Penalty Action / Sanction:</label>
              <select name="penalty_action" id="retPenaltyAction" class="form-control" style="background:#fff; border-radius:8px; border:1.5px solid #cbd5e1; padding:9px 12px; font-size:13px; font-weight:600;" onchange="toggleRetPenOther()">
                <option value="Warning / First Offense Notice">Warning / First Offense Notice</option>
                <option value="Temporary Borrowing Suspension (3–7 Days)">Temporary Borrowing Suspension (3–7 Days)</option>
                <option value="Laboratory Community Service / Duty">Laboratory Community Service / Duty</option>
                <option value="Repair / Exact Item Replacement Required">Repair / Exact Item Replacement Required</option>
                <option value="Withholding of Semester Clearance">Withholding of Semester Clearance</option>
                <option value="Others">Others (Specify Custom Sanction)</option>
              </select>
              <input type="text" name="penalty_action_other" id="retPenaltyActionOther" class="form-control" placeholder="Specify custom penalty..." style="display:none; margin-top:6px; font-size:13px; border-color:#F5B82E; background:#fffbeb;">
            </div>
          </div>
          
          <div class="form-group" style="margin-bottom:12px;">
            <label style="font-size:11px; font-weight:700; color:#334155; text-transform:uppercase; margin-bottom:5px; display:block;">Violation / Damage Description <span id="damageReqStar" style="color:#ef4444; display:none;">*</span></label>
            <textarea name="damage_description" id="damage_description" class="form-control" rows="2" placeholder="Describe late return violation, damaged parts, or missing accessories..." style="border-radius:8px; border:1.5px solid #cbd5e1; font-size:13px; background:#fff;"></textarea>
          </div>
          
          <div class="form-group" style="margin-bottom:0;">
            <label style="font-size:11px; font-weight:700; color:#334155; text-transform:uppercase; margin-bottom:5px; display:block;">Custodian Remarks / Borrower Agreement</label>
            <input type="text" name="damage_remarks" class="form-control" placeholder="e.g. Borrower agreed to replace item or serve suspension..." style="border-radius:8px; border:1.5px solid #cbd5e1; font-size:13px; background:#fff;">
          </div>
        </div>
    </div>

    <!-- Footer (Fixed at bottom) -->
    <div style="background:#f8fafc; border-top:1px solid #e2e8f0; padding:14px 24px; display:flex; justify-content:flex-end; align-items:center; gap:12px; flex-shrink:0;">
      <button type="button" class="btn btn-secondary" onclick="document.getElementById('returnModal').style.display='none'" style="font-weight:700; padding:9px 18px; border-radius:8px; border:1px solid #cbd5e1; background:#fff; color:#475569;">Cancel</button>
      <button type="submit" class="btn btn-primary" data-loading-text="Confirming Return..." style="font-weight:800; padding:9px 22px; border-radius:8px; background:linear-gradient(135deg, #152B52 0%, #1769D2 100%); color:#fff; border:none; box-shadow:0 4px 12px rgba(23,105,210,0.25); display:inline-flex; align-items:center; gap:7px;">
        <?= icon('check', 16) ?> Confirm Return
      </button>
    </div>
      </form>
  </div>
</div>

<!-- Reject Modal -->
<div id="rejectModal" class="modal-overlay" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(8,12,22,0.68);backdrop-filter:blur(4px);z-index:9999;align-items:center;justify-content:center;padding:16px;">
    <div class="card" style="width:100%;max-width:420px;border-radius:16px;overflow:hidden;box-shadow:0 25px 50px -12px rgba(0,0,0,0.45);border:1px solid rgba(255,255,255,0.2);">
        <div style="background:linear-gradient(135deg, #080C16 0%, #152B52 100%); border-bottom:3px solid #ef4444; color:#fff; display:flex; align-items:center; justify-content:space-between; padding:14px 20px;">
            <span style="font-weight:800; font-size:15px; color:#fff;">Reject Request</span>
            <button type="button" onclick="document.getElementById('rejectModal').style.display='none'" style="background:rgba(255,255,255,0.12);border:none;color:#fff;width:28px;height:28px;border-radius:6px;cursor:pointer;display:flex;align-items:center;justify-content:center;"><?= icon('x', 16) ?></button>
        </div>
        <div class="card-body" style="text-align:center;padding:24px;">
            <div style="width:48px;height:48px;margin:0 auto 14px;border:2px solid #ef4444;background:#fef2f2;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#ef4444;">
                <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </div>
            <h2 style="font-size:17px;font-weight:800;color:#080C16;margin-bottom:8px;">Reject Borrowing Request?</h2>
            <p class="text-muted text-sm mb-4" style="line-height:1.5;">You are about to reject <strong id="rejUserName" style="color:#080C16;"></strong>'s request for <strong id="rejEqName" style="color:#152B52;"></strong>.</p>
            <form method="post" style="text-align:left;">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="reject_custodian">
                <input type="hidden" name="request_id" id="rejectReqId" value="">
                
                <div class="form-group">
                    <label style="font-size:12px; font-weight:700; color:#475569; display:block; margin-bottom:5px;">Remarks / Reason for Rejection *</label>
                    <textarea name="remarks" class="form-control" rows="3" required placeholder="e.g. Item is currently not available or under maintenance..."></textarea>
                </div>

                <div style="display:flex; gap:10px; justify-content:center; margin-top:18px;">
                    <button type="button" class="btn btn-secondary" onclick="document.getElementById('rejectModal').style.display='none'" style="flex:1;">Cancel</button>
                    <button type="submit" class="btn btn-danger" style="flex:1;">Reject Request</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Approve Modal -->
<div id="approveModal" class="modal-overlay" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(8,12,22,0.68);backdrop-filter:blur(4px);z-index:9999;align-items:center;justify-content:center;padding:16px;">
    <div class="card" style="width:100%;max-width:420px;border-radius:16px;overflow:hidden;box-shadow:0 25px 50px -12px rgba(0,0,0,0.45);border:1px solid rgba(255,255,255,0.2);">
        <div style="background:linear-gradient(135deg, #080C16 0%, #152B52 100%); border-bottom:3px solid #F5B82E; color:#fff; display:flex; align-items:center; justify-content:space-between; padding:14px 20px;">
            <span style="font-weight:800; font-size:15px; color:#fff;">Approve Request</span>
            <button type="button" onclick="document.getElementById('approveModal').style.display='none'" style="background:rgba(255,255,255,0.12);border:none;color:#fff;width:28px;height:28px;border-radius:6px;cursor:pointer;display:flex;align-items:center;justify-content:center;"><?= icon('x', 16) ?></button>
        </div>
        <div class="card-body" style="text-align:center;padding:24px;">
            <div style="width:48px;height:48px;margin:0 auto 14px;border:2px solid #F5B82E;background:#fffbeb;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#D97706;">
                <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
            </div>
            <h2 style="font-size:17px;font-weight:800;color:#080C16;margin-bottom:8px;">Approve Borrowing Request?</h2>
            <p class="text-muted text-sm mb-4" style="line-height:1.5;">Approve <strong id="apprUserName" style="color:#080C16;"></strong>'s request for <strong id="apprEqName" style="color:#152B52;"></strong>? The borrower will present their ID/pass for physical release.</p>
            <form method="post" style="display:flex; gap:10px; justify-content:center; margin-top:18px;">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="approve_custodian">
                <input type="hidden" name="request_id" id="approveReqId" value="">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('approveModal').style.display='none'" style="flex:1;">Cancel</button>
                <button type="submit" class="btn btn-primary" style="flex:1; font-weight:800;">Approve Request</button>
            </form>
        </div>
    </div>
</div>

<!-- Quick Return Confirmation Modal -->
<div id="quickReturnModal" class="modal-overlay" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(8,12,22,0.68);backdrop-filter:blur(4px);z-index:9999;align-items:center;justify-content:center;padding:16px;">
    <div class="card" style="width:100%;max-width:460px;border-radius:16px;overflow:hidden;box-shadow: 0 25px 50px -12px rgba(0,0,0,0.45);background:#fff;border:1px solid rgba(255,255,255,0.2);">
        <div style="background:linear-gradient(135deg, #080C16 0%, #152B52 100%); border-bottom:3px solid #F5B82E; color:#fff; display:flex; justify-content:space-between; align-items:center; padding:14px 20px;">
            <div style="display:flex; align-items:center; gap:8px; font-weight:800; font-size:15px; color:#fff;">
                <span style="color:#F5B82E; display:flex; align-items:center;"><?= icon('check', 18) ?></span> Quick Return Confirmation
            </div>
            <button type="button" onclick="closeQuickReturnModal()" style="background:rgba(255,255,255,0.12);border:none;color:#fff;cursor:pointer;width:28px;height:28px;border-radius:6px;display:flex;align-items:center;justify-content:center;"><?= icon('x', 16) ?></button>
        </div>
        <div class="card-body" style="padding:22px; text-align:center;">
            <div style="width:50px;height:50px;margin:0 auto 14px;border:2px solid #F5B82E;background:#fffbeb;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#D97706;">
                <svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
            </div>
            <h2 style="font-size:17px;font-weight:800;color:#080C16;margin-bottom:6px;">Confirm Equipment Return?</h2>
            <p class="text-muted text-sm mb-3" style="line-height:1.5;">Confirm the counter return of this item in <strong>Good Condition</strong>.</p>
            
            <div style="text-align:left; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:13px 15px; margin-bottom:18px; font-size:12.5px;">
                <div style="display:flex; justify-content:space-between; margin-bottom:5px;">
                    <span style="color:#64748b;">Equipment:</span>
                    <strong style="color:#080C16;" id="qrEqName">—</strong>
                </div>
                <div style="display:flex; justify-content:space-between; margin-bottom:5px;">
                    <span style="color:#64748b;">Borrower:</span>
                    <strong style="color:#0f172a;" id="qrBorrowerName">—</strong>
                </div>
                <div style="display:flex; justify-content:space-between; margin-bottom:5px;">
                    <span style="color:#64748b;">Room Location:</span>
                    <strong style="color:#D97706;" id="qrRoomDest">—</strong>
                </div>
                <div style="display:flex; justify-content:space-between; margin-bottom:5px;">
                    <span style="color:#64748b;">Condition:</span>
                    <span class="badge badge-available" style="font-size:10px; padding:2px 6px;">Good (No Damage)</span>
                </div>
                <div style="display:flex; justify-content:space-between;">
                    <span style="color:#64748b;">Inventory Stock:</span>
                    <span style="color:#059669; font-weight:700;">+ Restores stock to available</span>
                </div>
            </div>

            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="quick_return">
                <input type="hidden" name="request_id" id="qrReqId" value="">
                
                <div style="display:flex; gap:10px; justify-content:center;">
                    <button type="button" class="btn btn-secondary" onclick="closeQuickReturnModal()" style="flex:1;">Cancel</button>
                    <button type="submit" class="btn btn-primary" style="flex:1; font-weight:800;">Confirm Return</button>
                </div>
            </form>
        </div>
    </div>
</div>
