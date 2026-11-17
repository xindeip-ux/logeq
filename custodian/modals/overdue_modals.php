<!-- =========================================================================
     MODAL 0: OVERDUE TRANSACTION DETAILS MODAL (LOGEQ Midnight Navy & Academic Gold)
     ========================================================================= -->
<div id="overdueDetailsModal" class="modal-overlay" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(8,12,22,0.72); backdrop-filter:blur(4px); z-index:9999; align-items:center; justify-content:center; padding:16px;">
  <div class="card" style="width:100%; max-width:560px; max-height:calc(100vh - 32px); display:flex; flex-direction:column; border-radius:14px; overflow:hidden; border:1px solid #1E3A6D; box-shadow:0 24px 48px rgba(8,12,22,0.38);">
    <!-- Header -->
    <div style="background:linear-gradient(135deg, #080C16 0%, #152B52 100%); border-bottom:2px solid #F5B82E; color:#fff; padding:14px 18px; display:flex; justify-content:space-between; align-items:center; flex-shrink:0;">
      <div style="display:flex; align-items:center; gap:10px;">
        <span style="width:34px; height:34px; border-radius:9px; background:rgba(245,184,46,0.16); border:1px solid rgba(245,184,46,0.4); color:#F5B82E; display:inline-flex; align-items:center; justify-content:center;">
          <?= icon('clock', 18) ?>
        </span>
        <div>
          <h3 style="margin:0; font-size:15px; font-weight:800; color:#fff;">Overdue Borrowing Details</h3>
          <div style="display:flex; align-items:center; gap:8px; margin-top:2px;">
            <span id="odmRequestCode" style="font-size:12px; color:#F5B82E; font-family:'JetBrains Mono', monospace; font-weight:800;">TXN-0000</span>
            <span id="odmWalkinBadge" class="badge" style="display:none; background:rgba(245,184,46,0.18); color:#F5B82E; border:1px solid rgba(245,184,46,0.4); font-size:9.5px; padding:1px 6px; font-weight:700;">WALK-IN</span>
          </div>
        </div>
      </div>
      <button type="button" onclick="closeOverdueDetailsModal()" style="background:rgba(255,255,255,0.08); border:1px solid rgba(255,255,255,0.15); border-radius:8px; width:30px; height:30px; color:#fff; cursor:pointer; display:inline-flex; align-items:center; justify-content:center;"><?= icon('x', 16) ?></button>
    </div>

    <!-- Scrollable Body (Hidden Scrollbar) -->
    <div class="no-visible-scrollbar" style="padding:16px 18px; overflow-y:auto; flex:1 1 auto; display:flex; flex-direction:column; gap:12px;">
      <!-- Borrower + Equipment Compact Grid -->
      <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px 14px;">
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px 14px; font-size:12.5px;">
          <div>
            <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase; letter-spacing:0.4px;">Borrower</div>
            <div id="odmUserName" style="font-weight:800; color:#080C16; margin-top:2px;">—</div>
            <div style="font-size:11.5px; color:#64748b; margin-top:1px;">
              <span id="odmSchoolId" class="font-mono">—</span> &bull; <span id="odmUserRole">Borrower</span>
            </div>
            <div id="odmDepartment" style="display:none;"></div>
          </div>
          <div>
            <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase; letter-spacing:0.4px;">Contact Details</div>
            <div id="odmUserPhone" style="margin-top:2px; font-size:12px;">—</div>
            <div id="odmUserEmail" style="margin-top:1px; font-size:11.5px; word-break:break-all;">—</div>
          </div>
          <div style="padding-top:8px; border-top:1px solid #e2e8f0;">
            <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase; letter-spacing:0.4px;">Equipment</div>
            <div id="odmEquipmentName" style="font-weight:800; color:#080C16; margin-top:2px;">—</div>
            <div style="font-size:11.5px; color:#64748b; margin-top:1px;">
              <span id="odmEqCode" class="font-mono">—</span> &bull; <span id="odmQuantitySerial">—</span>
            </div>
            <div id="odmCategory" style="display:none;"></div>
            <div id="odmRestriction" style="display:none;"></div>
          </div>
          <div style="padding-top:8px; border-top:1px solid #e2e8f0;">
            <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase; letter-spacing:0.4px;">Room &amp; Purpose</div>
            <div id="odmRoomDestination" style="font-weight:800; color:#B45309; margin-top:2px;">—</div>
            <div id="odmPurpose" style="font-size:11.5px; color:#475569; margin-top:1px;">—</div>
          </div>
        </div>
      </div>

      <!-- Real-Time Schedule & Overdue Status -->
      <div style="background:#fef2f2; border:1px solid #fecaca; border-radius:10px; padding:12px 14px;">
        <div style="font-size:10.5px; text-transform:uppercase; color:#991b1b; font-weight:800; letter-spacing:0.5px; margin-bottom:8px; display:flex; align-items:center; gap:6px;">
          <?= icon('clock', 13) ?> Real-Time Schedule &amp; Overdue Status
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; font-size:12.5px;">
          <div style="background:#fff; border:1px solid #fee2e2; border-radius:8px; padding:8px 10px;">
            <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase;">Borrowed (Released)</div>
            <div id="odmBorrowDate" class="font-mono" style="font-weight:700; color:#0f172a; font-size:12px; margin-top:2px;">—</div>
          </div>
          <div style="background:#fff; border:1px solid #fecaca; border-radius:8px; padding:8px 10px;">
            <div style="color:#991b1b; font-size:10.5px; font-weight:700; text-transform:uppercase;">Expected Return Deadline</div>
            <div id="odmDueDate" class="font-mono" style="font-weight:800; color:#dc2626; font-size:12px; margin-top:2px;">—</div>
          </div>
          <div>
            <div style="color:#991b1b; font-size:10.5px; font-weight:700; text-transform:uppercase;">Overdue Duration</div>
            <div id="odmDuration" style="font-weight:800; color:#b91c1c; margin-top:1px;">—</div>
          </div>
          <div>
            <div style="color:#991b1b; font-size:10.5px; font-weight:700; text-transform:uppercase;">Recommended Sanction</div>
            <div id="odmSanctionBadge" style="font-size:12.5px; font-weight:800; color:#b91c1c; margin-top:1px;">Warning Notice</div>
          </div>
        </div>
        <div style="margin-top:8px; padding-top:8px; border-top:1px dashed #fca5a5; font-size:11.5px; color:#7f1d1d;">
          <span style="font-weight:700;">Guideline:</span>
          <span id="odmRuleSummary">—</span>
        </div>
      </div>
    </div>

    <!-- Modal Footer Actions -->
    <div style="background:#f8fafc; border-top:1px solid #e2e8f0; padding:12px 18px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; flex-shrink:0;">
      <div style="display:flex; align-items:center; gap:6px;">
        <form method="post" id="odmReminderForm" data-no-loading onsubmit="return sendReminderAjax(event, this)" style="display:inline; margin:0;">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="send_reminder">
          <input type="hidden" name="ajax" value="1">
          <input type="hidden" name="request_id" id="odmReminderReqId" value="">
          <button type="submit" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:5px; font-size:11.5px; font-weight:700;">
            <?= icon('bell', 13) ?> Send Reminder
          </button>
        </form>
        <button type="button" id="odmImposeFineBtn" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:5px; font-size:11.5px; font-weight:700; color:#B45309; background:#FFF8EB; border-color:#F5B82E;">
          <?= icon('alert', 13) ?> Impose Sanction
        </button>
      </div>

      <div style="display:flex; align-items:center; gap:8px;">
        <button type="button" class="btn btn-secondary btn-sm" onclick="closeOverdueDetailsModal()">Close</button>
        <?php if ($isAdminEditorial): ?>
          <button type="button" id="odmReturnBtn" class="btn btn-primary btn-sm" style="padding:7px 16px; font-weight:800; background:linear-gradient(135deg, #080C16 0%, #152B52 100%); border-color:#080C16; color:#F5B82E;">
            Process Return &rarr;
          </button>
        <?php else: ?>
          <a id="odmReturnLink" href="#" class="btn btn-primary btn-sm" style="padding:7px 16px; font-weight:800; background:linear-gradient(135deg, #080C16 0%, #152B52 100%); border-color:#080C16; color:#F5B82E;">
            Process Return &rarr;
          </a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- =========================================================================
     MODAL 0.5: PENALTY & INCIDENT DETAILS MODAL (LOGEQ Midnight Navy & Academic Gold)
     ========================================================================= -->
<div id="penaltyDetailsModal" class="modal-overlay" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(8,12,22,0.72); backdrop-filter:blur(4px); z-index:9999; align-items:center; justify-content:center; padding:16px;">
  <div class="card" style="width:100%; max-width:560px; max-height:calc(100vh - 32px); display:flex; flex-direction:column; border-radius:14px; overflow:hidden; border:1px solid #1E3A6D; box-shadow:0 24px 48px rgba(8,12,22,0.38);">
    <!-- Header -->
    <div style="background:linear-gradient(135deg, #080C16 0%, #152B52 100%); border-bottom:2px solid #F5B82E; color:#fff; padding:14px 18px; display:flex; justify-content:space-between; align-items:center; flex-shrink:0;">
      <div style="display:flex; align-items:center; gap:10px;">
        <span style="width:34px; height:34px; border-radius:9px; background:rgba(245,184,46,0.16); border:1px solid rgba(245,184,46,0.4); color:#F5B82E; display:inline-flex; align-items:center; justify-content:center;">
          <?= icon('shield', 18) ?>
        </span>
        <div>
          <h3 style="margin:0; font-size:15px; font-weight:800; color:#fff;">Penalty &amp; Incident Details</h3>
          <div style="display:flex; align-items:center; gap:8px; margin-top:2px;">
            <span id="pdmRecordCode" style="font-size:12px; color:#F5B82E; font-family:'JetBrains Mono', monospace; font-weight:800;">TXN-0000</span>
            <span id="pdmStatusBadge" class="badge" style="font-size:10px; padding:2px 7px;">Pending Assessment</span>
          </div>
        </div>
      </div>
      <button type="button" onclick="closePenaltyDetailsModal()" style="background:rgba(255,255,255,0.08); border:1px solid rgba(255,255,255,0.15); border-radius:8px; width:30px; height:30px; color:#fff; cursor:pointer; display:inline-flex; align-items:center; justify-content:center;"><?= icon('x', 16) ?></button>
    </div>

    <!-- Scrollable Body (Hidden Scrollbar) -->
    <div class="no-visible-scrollbar" style="padding:16px 18px; overflow-y:auto; flex:1 1 auto; display:flex; flex-direction:column; gap:12px;">
      <!-- Borrower & Equipment Summary -->
      <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px 14px;">
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px 14px; font-size:12.5px;">
          <div>
            <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase;">Borrower</div>
            <div id="pdmUserName" style="font-weight:800; color:#080C16; margin-top:1px;">—</div>
            <div id="pdmSchoolId" class="font-mono text-muted" style="font-size:11.5px;">—</div>
            <div id="pdmUserRole" style="display:none;"></div>
            <div id="pdmDepartment" style="font-size:11px; color:#64748b;">—</div>
          </div>
          <div>
            <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase;">Contact Details</div>
            <div id="pdmUserPhone" style="margin-top:1px; font-size:12px;">—</div>
            <div id="pdmUserEmail" style="margin-top:1px; font-size:11.5px; word-break:break-all;">—</div>
          </div>
          <div style="padding-top:8px; border-top:1px solid #e2e8f0;">
            <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase;">Equipment &amp; Serial</div>
            <div id="pdmEquipmentName" style="font-weight:800; color:#080C16; margin-top:1px;">—</div>
            <div style="font-size:11.5px; color:#64748b;">
              <span id="pdmEqCode" class="font-mono">—</span> &bull; <span id="pdmSerial" class="font-mono" style="color:#B45309; font-weight:700;">—</span>
            </div>
          </div>
          <div style="padding-top:8px; border-top:1px solid #e2e8f0;">
            <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase;">Transaction &amp; Room</div>
            <div id="pdmRequestCode" class="font-mono" style="font-size:12px; font-weight:800; color:#080C16; margin-top:1px;">—</div>
            <div id="pdmRoom" style="font-size:11.5px; color:#B45309; font-weight:700;">—</div>
          </div>
        </div>
      </div>

      <!-- Violation & Incident Description -->
      <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px 14px;">
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; font-size:12.5px; margin-bottom:8px;">
          <div>
            <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase;">Violation Classification</div>
            <div id="pdmViolationType" style="font-weight:800; color:#B45309; margin-top:1px;">—</div>
          </div>
          <div>
            <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase;">Recorded On</div>
            <div id="pdmTimestamp" class="font-mono text-muted" style="font-size:11.5px; margin-top:1px;">—</div>
            <div id="pdmRecordedBy" style="font-size:11px; color:#64748b;">—</div>
          </div>
        </div>
        <div>
          <div style="color:#64748b; font-size:10.5px; font-weight:700; text-transform:uppercase; margin-bottom:3px;">Incident Remarks / Findings</div>
          <div id="pdmDescription" style="background:#fff; border:1px solid #e2e8f0; border-radius:8px; padding:9px 12px; font-size:12.5px; color:#0f172a; line-height:1.45; white-space:pre-wrap;">—</div>
        </div>
      </div>

      <!-- Sanction & Accountability Status -->
      <div style="background:#FFF8EB; border:1px solid #FDE68A; border-radius:10px; padding:12px 14px;">
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; font-size:12.5px;">
          <div>
            <div style="color:#92400E; font-size:10.5px; font-weight:700; text-transform:uppercase;">Assigned Sanction</div>
            <div id="pdmSanctionAction" style="font-weight:800; color:#080C16; margin-top:1px;">—</div>
          </div>
          <div>
            <div style="color:#92400E; font-size:10.5px; font-weight:700; text-transform:uppercase;">Accountability Status</div>
            <div id="pdmPenaltyStatusText" style="font-weight:800; color:#B45309; margin-top:1px;">—</div>
          </div>
        </div>
        <div id="pdmResolutionWrap" style="display:none; margin-top:10px; padding-top:8px; border-top:1px dashed #F5B82E;">
          <div style="color:#166534; font-size:10.5px; font-weight:800; text-transform:uppercase; margin-bottom:2px;">Resolution / Clearance Notes</div>
          <div id="pdmResolutionNotes" style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:6px; padding:8px 10px; font-size:12px; color:#166534; line-height:1.4;">—</div>
          <div id="pdmClearedAt" class="font-mono text-muted" style="font-size:11px; margin-top:3px;"></div>
        </div>
      </div>
    </div>

    <!-- Modal Footer -->
    <div style="background:#f8fafc; border-top:1px solid #e2e8f0; padding:12px 18px; display:flex; justify-content:space-between; align-items:center; flex-shrink:0;">
      <button type="button" class="btn btn-secondary btn-sm" onclick="closePenaltyDetailsModal()">Close</button>
      <button type="button" class="btn btn-primary btn-sm" id="pdmManageBtn" style="display:inline-flex; align-items:center; gap:6px; font-weight:800; background:linear-gradient(135deg, #080C16 0%, #152B52 100%); border-color:#080C16; color:#FFFFFF; padding:7px 14px;">
        <span style="color:#F5B82E; display:inline-flex;"><?= icon('edit', 14) ?></span> Manage / Update Sanction
      </button>
    </div>
  </div>
</div>

<!-- =========================================================================
     MODAL 1: ADD PENALTY / VIOLATION (LOGEQ Midnight Navy & Academic Gold)
     ========================================================================= -->
<div id="addPenaltyModal" class="modal-overlay" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(8,12,22,0.72); backdrop-filter:blur(4px); z-index:9999; align-items:center; justify-content:center; padding:16px;">
  <div class="card" style="width:100%; max-width:540px; max-height:calc(100vh - 32px); display:flex; flex-direction:column; border-radius:14px; overflow:hidden; border:1px solid #1E3A6D; box-shadow:0 24px 48px rgba(8,12,22,0.38);">
    <div style="background:linear-gradient(135deg, #080C16 0%, #152B52 100%); border-bottom:2px solid #F5B82E; color:#fff; padding:14px 18px; display:flex; justify-content:space-between; align-items:center; flex-shrink:0;">
      <div style="display:flex; align-items:center; gap:10px;">
        <span style="width:34px; height:34px; border-radius:9px; background:rgba(245,184,46,0.16); border:1px solid rgba(245,184,46,0.4); color:#F5B82E; display:inline-flex; align-items:center; justify-content:center;">
          <?= icon('shield', 18) ?>
        </span>
        <div>
          <h3 style="margin:0; font-size:15px; font-weight:800; color:#fff;">Record Violation / Penalty</h3>
          <div style="font-size:11.5px; color:#cbd5e1;">Log an overdue sanction, equipment damage, or loss accountability</div>
        </div>
      </div>
      <button type="button" onclick="closeAddPenaltyModal()" style="background:rgba(255,255,255,0.08); border:1px solid rgba(255,255,255,0.15); border-radius:8px; width:30px; height:30px; color:#fff; cursor:pointer; display:inline-flex; align-items:center; justify-content:center;"><?= icon('x', 16) ?></button>
    </div>

    <form method="post" class="no-visible-scrollbar" style="padding:16px 18px; overflow-y:auto; flex:1 1 auto;">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="add_penalty">

      <div class="form-group" style="margin-bottom:12px;">
        <label class="form-label" style="font-weight:700; font-size:12px; color:#1e293b;">Select Borrowing Transaction &amp; Student <span style="color:#dc2626;">*</span></label>
        <select name="borrowing_request_id" id="addPenReqSelect" class="form-control" required style="background:#fff; font-size:12.5px;">
          <option value="">-- Choose Transaction --</option>
          <?php foreach ($eligibleRequests as $er): ?>
            <option value="<?= (int)$er['id'] ?>">
              [<?= e($er['status']) ?>] <?= e($er['request_code']) ?> — <?= e($er['user_name']) ?> (<?= e($er['school_id']) ?>) • <?= e($er['equipment_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
        <div class="form-group" style="margin-bottom:12px;">
          <label class="form-label" style="font-weight:700; font-size:12px; color:#1e293b;">Violation Type <span style="color:#dc2626;">*</span></label>
          <select name="violation_type" id="addPenViolationType" class="form-control" required style="background:#fff; font-size:12.5px;">
            <option value="Late Return / Overdue Violation">Late Return / Overdue Violation</option>
            <option value="Minor Damage">Minor Damage</option>
            <option value="Major Damage">Major Damage</option>
            <option value="Lost Equipment / Missing Accessories">Lost Equipment / Missing Accessories</option>
            <option value="Unapproved Room Transfer / Policy Violation">Unapproved Room Transfer / Policy Violation</option>
          </select>
        </div>

        <div class="form-group" style="margin-bottom:12px;">
          <label class="form-label" style="font-weight:700; font-size:12px; color:#1e293b;">Penalty Action / Sanction <span style="color:#dc2626;">*</span></label>
          <select name="penalty_action" id="addPenAction" class="form-control" required style="background:#fff; font-size:12.5px;" onchange="toggleAddPenOther()">
            <option value="Warning / First Offense Notice">Warning / First Offense Notice</option>
            <option value="Temporary Borrowing Suspension (3–7 Days)">Temporary Borrowing Suspension (3–7 Days)</option>
            <option value="Laboratory Community Service / Duty">Laboratory Community Service / Duty</option>
            <option value="Repair / Exact Item Replacement Required">Repair / Exact Item Replacement Required</option>
            <option value="Withholding of Semester Clearance">Withholding of Semester Clearance</option>
            <option value="Others">Others (Specify Custom Sanction)</option>
          </select>
          <input type="text" name="penalty_action_other" id="addPenActionOther" class="form-control" placeholder="Specify custom penalty..." style="display:none; margin-top:6px; font-size:12.5px; border-color:#F5B82E; background:#FFF8EB;">
        </div>
      </div>

      <div class="form-group" style="margin-bottom:12px;">
        <label class="form-label" style="font-weight:700; font-size:12px; color:#1e293b;">Penalty Status <span style="color:#dc2626;">*</span></label>
        <select name="penalty_status" id="addPenStatus" class="form-control" required style="background:#fff; font-size:12.5px;">
          <option value="Pending Assessment">Pending Assessment (Awaiting Review)</option>
          <option value="Assessed">Assessed (Active Penalty / Sanction Issued)</option>
          <option value="Settled">Settled (Resolved / Cleared)</option>
          <option value="No Penalty">No Penalty (Excused / Normal Wear &amp; Tear)</option>
        </select>
      </div>

      <div class="form-group" style="margin-bottom:12px;">
        <label class="form-label" style="font-weight:700; font-size:12px; color:#1e293b;">Violation Description &amp; Findings <span style="color:#dc2626;">*</span></label>
        <textarea name="description" id="addPenDescription" class="form-control" rows="2" required placeholder="Describe the violation, overdue reason, damaged part, or missing accessory..." style="font-size:12.5px;"></textarea>
      </div>

      <div class="form-group" style="margin-bottom:0;">
        <label class="form-label" style="font-weight:700; font-size:12px; color:#1e293b;">Initial Resolution / Custodian Notes (Optional)</label>
        <input type="text" name="resolution_notes" class="form-control" placeholder="e.g., Student notified via phone; promised to replace cable by Friday" style="font-size:12.5px;">
      </div>

      <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:16px; padding-top:12px; border-top:1px solid #e2e8f0;">
        <button type="button" class="btn btn-secondary btn-sm" onclick="closeAddPenaltyModal()">Cancel</button>
        <button type="submit" class="btn btn-primary btn-sm" style="background:linear-gradient(135deg, #080C16 0%, #152B52 100%); border-color:#080C16; color:#F5B82E; font-weight:800; padding:8px 16px;">Save Penalty Record</button>
      </div>
    </form>
  </div>
</div>

<!-- =========================================================================
     MODAL 2: MANAGE / UPDATE PENALTY RECORD (LOGEQ Midnight Navy & Academic Gold)
     ========================================================================= -->
<div id="managePenaltyModal" class="modal-overlay" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(8,12,22,0.72); backdrop-filter:blur(4px); z-index:9999; align-items:center; justify-content:center; padding:16px;">
  <div class="card" style="width:100%; max-width:550px; max-height:calc(100vh - 32px); display:flex; flex-direction:column; border-radius:14px; overflow:hidden; border:1px solid #1E3A6D; box-shadow:0 24px 48px rgba(8,12,22,0.38);">
    <div style="background:linear-gradient(135deg, #080C16 0%, #152B52 100%); border-bottom:2px solid #F5B82E; color:#fff; padding:14px 18px; display:flex; justify-content:space-between; align-items:center; flex-shrink:0;">
      <div style="display:flex; align-items:center; gap:10px;">
        <span style="width:34px; height:34px; border-radius:9px; background:rgba(245,184,46,0.16); border:1px solid rgba(245,184,46,0.4); color:#F5B82E; display:inline-flex; align-items:center; justify-content:center;">
          <?= icon('edit', 18) ?>
        </span>
        <div>
          <h3 style="margin:0; font-size:15px; font-weight:800; color:#fff;">Manage Penalty &amp; Accountability</h3>
          <div id="mpRecordSub" style="font-size:11.5px; color:#F5B82E; font-family:'JetBrains Mono', monospace; font-weight:700;">TXN-0000</div>
        </div>
      </div>
      <button type="button" onclick="closeManagePenaltyModal()" style="background:rgba(255,255,255,0.08); border:1px solid rgba(255,255,255,0.15); border-radius:8px; width:30px; height:30px; color:#fff; cursor:pointer; display:inline-flex; align-items:center; justify-content:center;"><?= icon('x', 16) ?></button>
    </div>

    <form method="post" class="no-visible-scrollbar" style="padding:16px 18px; overflow-y:auto; flex:1 1 auto;">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="update_penalty">
      <input type="hidden" name="record_id" id="mpRecordId" value="">

      <!-- Summary Banner -->
      <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:10px 12px; margin-bottom:12px; display:grid; grid-template-columns:1fr 1fr; gap:10px; font-size:12px;">
        <div>
          <div style="font-size:10px; text-transform:uppercase; color:#64748b; font-weight:700;">Borrower &amp; Contact</div>
          <div id="mpBorrowerName" style="font-weight:800; color:#080C16; margin-top:1px;">—</div>
          <div id="mpBorrowerContact" class="font-mono" style="font-size:11px; color:#475569; margin-top:1px;">—</div>
        </div>
        <div>
          <div style="font-size:10px; text-transform:uppercase; color:#64748b; font-weight:700;">Equipment &amp; Location</div>
          <div id="mpEquipmentName" style="font-weight:800; color:#080C16; margin-top:1px;">—</div>
          <div id="mpRoomLocation" style="font-size:11px; color:#B45309; font-weight:700; margin-top:1px;">—</div>
        </div>
      </div>

      <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
        <div class="form-group" style="margin-bottom:12px;">
          <label class="form-label" style="font-weight:700; font-size:12px; color:#1e293b;">Violation Type</label>
          <select name="violation_type" id="mpViolationType" class="form-control" required style="background:#fff; font-size:12.5px;">
            <option value="Damage / Loss Incident">Damage / Loss Incident</option>
            <option value="Late Return / Overdue Violation">Late Return / Overdue Violation</option>
            <option value="Minor Damage">Minor Damage</option>
            <option value="Major Damage">Major Damage</option>
            <option value="Lost Equipment / Missing Accessories">Lost Equipment / Missing Accessories</option>
            <option value="Unapproved Room Transfer / Policy Violation">Unapproved Room Transfer / Policy Violation</option>
          </select>
        </div>

        <div class="form-group" style="margin-bottom:12px;">
          <label class="form-label" style="font-weight:700; font-size:12px; color:#1e293b;">Penalty Action / Sanction</label>
          <select name="penalty_action" id="mpPenaltyAction" class="form-control" required style="background:#fff; font-size:12.5px;" onchange="toggleMpPenOther()">
            <option value="Warning / First Offense Notice">Warning / First Offense Notice</option>
            <option value="Temporary Borrowing Suspension (3–7 Days)">Temporary Borrowing Suspension (3–7 Days)</option>
            <option value="Laboratory Community Service / Duty">Laboratory Community Service / Duty</option>
            <option value="Repair / Exact Item Replacement Required">Repair / Exact Item Replacement Required</option>
            <option value="Withholding of Semester Clearance">Withholding of Semester Clearance</option>
            <option value="Others">Others (Specify Custom Sanction)</option>
          </select>
          <input type="text" name="penalty_action_other" id="mpPenaltyActionOther" class="form-control" placeholder="Specify custom penalty..." style="display:none; margin-top:6px; font-size:12.5px; border-color:#F5B82E; background:#FFF8EB;">
        </div>
      </div>

      <div class="form-group" style="margin-bottom:12px;">
        <label class="form-label" style="font-weight:700; font-size:12px; color:#1e293b;">Update Penalty Status <span style="color:#dc2626;">*</span></label>
        <select name="penalty_status" id="mpPenaltyStatus" class="form-control" required style="background:#fff; font-size:12.5px; font-weight:700;">
          <option value="Pending Assessment">Pending Assessment (Under Review)</option>
          <option value="Assessed">Assessed (Unsettled — Sanction Active)</option>
          <option value="Settled">Settled (Cleared — Item Replaced / Resolved)</option>
          <option value="No Penalty">No Penalty (Cleared — Excused)</option>
        </select>
      </div>

      <div class="form-group" style="margin-bottom:12px;">
        <label class="form-label" style="font-weight:700; font-size:12px; color:#1e293b;">Violation / Incident Description <span style="color:#dc2626;">*</span></label>
        <textarea name="description" id="mpDescription" class="form-control" rows="2" required style="font-size:12.5px;"></textarea>
      </div>

      <div class="form-group" style="margin-bottom:0;">
        <label class="form-label" style="font-weight:700; font-size:12px; color:#166534;">Resolution / Clearance Notes</label>
        <textarea name="resolution_notes" id="mpResolutionNotes" class="form-control" rows="2" placeholder="Record how the penalty was settled (e.g., Student replaced damaged item, settled at Property Office, or warning served)..." style="font-size:12.5px;"></textarea>
      </div>

      <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-top:16px; padding-top:12px; border-top:1px solid #e2e8f0;">
        <button type="button" class="btn btn-success btn-sm" onclick="quickMarkSettled()" style="background:#10b981; border-color:#10b981; color:#fff; font-weight:700; padding:7px 12px;">
          &#10003; Quick Mark as Settled
        </button>
        <div style="display:flex; gap:8px;">
          <button type="button" class="btn btn-secondary btn-sm" onclick="closeManagePenaltyModal()">Cancel</button>
          <button type="submit" class="btn btn-primary btn-sm" style="background:linear-gradient(135deg, #080C16 0%, #152B52 100%); border-color:#080C16; color:#F5B82E; font-weight:800; padding:7px 16px;">Save Changes</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- =========================================================================
     MODAL 4: ADMIN LIGHTWEIGHT OVERDUE RETURN MODAL
     ========================================================================= -->
<div id="quickOverdueReturnModal" class="modal-overlay" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(8,12,22,0.72); backdrop-filter:blur(4px); z-index:9999; align-items:center; justify-content:center; padding:16px;">
  <div class="card" style="width:100%; max-width:480px; max-height:calc(100vh - 32px); display:flex; flex-direction:column; border-radius:14px; overflow:hidden; border:1px solid #1E3A6D; box-shadow:0 24px 48px rgba(8,12,22,0.38);">
    <div style="background:linear-gradient(135deg, #080C16 0%, #152B52 100%); border-bottom:2px solid #F5B82E; color:#fff; padding:14px 18px; display:flex; justify-content:space-between; align-items:center; flex-shrink:0;">
      <div style="display:flex; align-items:center; gap:10px;">
        <span style="width:32px; height:32px; border-radius:8px; background:rgba(245,184,46,0.16); border:1px solid rgba(245,184,46,0.4); color:#F5B82E; display:inline-flex; align-items:center; justify-content:center;">
          <?= icon('check', 16) ?>
        </span>
        <div>
          <h3 style="margin:0; font-size:15px; font-weight:800; color:#fff;">Confirm Overdue Return</h3>
          <div id="qorSubTitle" style="font-size:11.5px; color:#F5B82E; font-family:'JetBrains Mono', monospace; font-weight:700;">TXN-0000</div>
        </div>
      </div>
      <button type="button" onclick="closeQuickOverdueReturnModal()" style="background:rgba(255,255,255,0.08); border:1px solid rgba(255,255,255,0.15); border-radius:8px; width:30px; height:30px; color:#fff; cursor:pointer; display:inline-flex; align-items:center; justify-content:center;"><?= icon('x', 16) ?></button>
    </div>

    <form id="quickOverdueReturnForm" method="post" action="overdue.php?view=overdue" data-no-loading onsubmit="return submitOverdueReturnAjax(event, this)" class="no-visible-scrollbar" style="padding:16px 18px; overflow-y:auto; flex:1 1 auto;">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="process_return">
      <input type="hidden" name="ajax" value="1">
      <input type="hidden" name="request_id" id="qorRequestId" value="">

      <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:10px 12px; margin-bottom:14px; font-size:12px;">
        <div style="display:flex; justify-content:space-between; gap:8px;">
          <div>
            <div style="font-size:10px; text-transform:uppercase; color:#64748b; font-weight:700;">Borrower</div>
            <div id="qorBorrowerName" style="font-weight:700; color:#080C16;">—</div>
          </div>
          <div style="text-align:right;">
            <div style="font-size:10px; text-transform:uppercase; color:#64748b; font-weight:700;">Equipment</div>
            <div id="qorEquipmentName" style="font-weight:700; color:#080C16;">—</div>
          </div>
        </div>
      </div>

      <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
        <div class="form-group" style="margin-bottom:12px;">
          <label class="form-label" style="font-weight:700; font-size:12px; color:#1e293b;">Returned Condition</label>
          <select name="condition_after" id="qorCondition" class="form-control" style="background:#fff; font-size:12.5px;" onchange="toggleQuickReturnFields()">
            <option value="Good">Good (Restore Stock)</option>
            <option value="Minor Damage">Minor Damage (Restore Stock)</option>
            <option value="Major Damage">Major Damage (Hold Stock)</option>
            <option value="Lost">Lost / Missing</option>
          </select>
        </div>

        <div class="form-group" style="margin-bottom:12px;">
          <label class="form-label" style="font-weight:700; font-size:12px; color:#1e293b;">Sanction Status</label>
          <select name="penalty_status" id="qorPenaltyStatus" class="form-control" style="background:#fff; font-size:12.5px;" onchange="toggleQuickReturnFields()">
            <option value="No Penalty">No Penalty</option>
            <option value="Pending Assessment">Pending Assessment</option>
            <option value="Assessed">Assessed</option>
            <option value="Settled">Settled</option>
          </select>
        </div>
      </div>

      <div id="qorSanctionWrap" style="display:none;">
        <div class="form-group" style="margin-bottom:12px;">
          <label class="form-label" style="font-weight:700; font-size:12px; color:#1e293b;">Sanction / Penalty Action</label>
          <select name="penalty_action" id="qorPenaltyAction" class="form-control" style="background:#fff; font-size:12.5px;">
            <option value="Warning / First Offense Notice">Warning / First Offense Notice</option>
            <option value="Temporary Borrowing Suspension (3–7 Days)">Temporary Borrowing Suspension (3–7 Days)</option>
            <option value="Laboratory Community Service / Duty">Laboratory Community Service / Duty</option>
            <option value="Repair / Exact Item Replacement Required">Repair / Exact Item Replacement Required</option>
            <option value="Withholding of Semester Clearance">Withholding of Semester Clearance</option>
          </select>
        </div>
      </div>

      <div class="form-group" style="margin-bottom:0;">
        <label class="form-label" style="font-weight:700; font-size:12px; color:#1e293b;">Return / Inspection Notes</label>
        <textarea name="damage_remarks" id="qorRemarks" class="form-control" rows="2" placeholder="Optional remarks on returned item condition or overdue clearance..." style="font-size:12.5px;"></textarea>
      </div>

      <div style="display:flex; justify-content:flex-end; align-items:center; gap:8px; margin-top:16px; padding-top:12px; border-top:1px solid #e2e8f0;">
        <button type="button" class="btn btn-secondary btn-sm" onclick="closeQuickOverdueReturnModal()">Cancel</button>
        <button type="submit" id="qorSubmitBtn" class="btn btn-primary btn-sm" style="background:linear-gradient(135deg, #080C16 0%, #152B52 100%); border-color:#080C16; color:#F5B82E; font-weight:800; padding:7px 16px;">Confirm Return</button>
      </div>
    </form>
  </div>
</div>
