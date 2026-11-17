  var overdueCurrentPage = 1;
  var penaltyCurrentPage = 1;
  var opRowsPerPage = 8;

  function switchOpTab(tab) {
    var pOverdue = document.getElementById('panelOverdue');
    var pPenalties = document.getElementById('panelPenalties');
    var bOverdue = document.getElementById('tabBtnOverdue');
    var bPenalties = document.getElementById('tabBtnPenalties');

    if (tab === 'penalties') {
      if (pOverdue) pOverdue.style.display = 'none';
      if (pPenalties) pPenalties.style.display = 'block';
      if (bOverdue) bOverdue.classList.remove('active');
      if (bPenalties) bPenalties.classList.add('active');
      filterPenaltyTable(false);
    } else {
      if (pOverdue) pOverdue.style.display = 'block';
      if (pPenalties) pPenalties.style.display = 'none';
      if (bOverdue) bOverdue.classList.add('active');
      if (bPenalties) bPenalties.classList.remove('active');
      filterOverdueTable(false);
    }
  }

  function filterPenaltiesByStatus(statusVal) {
    var sel = document.getElementById('penaltyStatusSelect');
    if (sel) {
      sel.value = statusVal;
      filterPenaltyTable(true);
    }
  }

  /* =========================================================
     OVERDUE TABLE FILTER & PAGINATION
     ========================================================= */
  function filterOverdueTable(resetPage) {
    if (resetPage !== false) overdueCurrentPage = 1;
    var qEl = document.getElementById('overdueSearchInput');
    var tEl = document.getElementById('overdueTypeSelect');
    var q = qEl ? qEl.value.toLowerCase().trim() : '';
    var bType = tEl ? tEl.value : '';

    var rows = document.querySelectorAll('.overdue-row');
    if (!rows.length) return;

    var matched = [];
    rows.forEach(function(row) {
      var rSearch = row.getAttribute('data-search') || '';
      var rType = row.getAttribute('data-type') || 'standard';
      var okQ = !q || rSearch.indexOf(q) !== -1;
      var okT = !bType || rType === bType;
      if (okQ && okT) {
        matched.push(row);
      } else {
        row.style.display = 'none';
      }
    });

    var noMatches = document.getElementById('overdueNoMatches');
    if (noMatches) {
      noMatches.style.display = matched.length === 0 ? '' : 'none';
    }

    renderClientPagination(matched, overdueCurrentPage, opRowsPerPage, 'overduePagination', 'overduePaginationInfo', 'overduePaginationButtons', function(newPage) {
      overdueCurrentPage = newPage;
      filterOverdueTable(false);
    });
  }

  function resetOverdueFilters() {
    var qEl = document.getElementById('overdueSearchInput');
    var tEl = document.getElementById('overdueTypeSelect');
    if (qEl) qEl.value = '';
    if (tEl) tEl.value = '';
    filterOverdueTable(true);
  }

  /* =========================================================
     PENALTY TABLE FILTER & PAGINATION
     ========================================================= */
  function filterPenaltyTable(resetPage) {
    if (resetPage !== false) penaltyCurrentPage = 1;
    var qEl = document.getElementById('penaltySearchInput');
    var sEl = document.getElementById('penaltyStatusSelect');
    var vEl = document.getElementById('penaltyViolationSelect');

    var q = qEl ? qEl.value.toLowerCase().trim() : '';
    var st = sEl ? sEl.value : '';
    var vl = vEl ? vEl.value.toLowerCase().trim() : '';

    var rows = document.querySelectorAll('.penalty-row');
    if (!rows.length) return;

    var matched = [];
    rows.forEach(function(row) {
      var rSearch = row.getAttribute('data-search') || '';
      var rStatus = row.getAttribute('data-status') || '';
      var rViol = row.getAttribute('data-violation') || '';

      var okQ = !q || rSearch.indexOf(q) !== -1;
      var okS = !st || rStatus === st;
      var okV = !vl || rViol.indexOf(vl) !== -1;

      if (okQ && okS && okV) {
        matched.push(row);
      } else {
        row.style.display = 'none';
      }
    });

    var noMatches = document.getElementById('penaltyNoMatches');
    if (noMatches) {
      noMatches.style.display = matched.length === 0 ? '' : 'none';
    }

    renderClientPagination(matched, penaltyCurrentPage, opRowsPerPage, 'penaltyPagination', 'penaltyPaginationInfo', 'penaltyPaginationButtons', function(newPage) {
      penaltyCurrentPage = newPage;
      filterPenaltyTable(false);
    });
  }

  function resetPenaltyFilters() {
    var qEl = document.getElementById('penaltySearchInput');
    var sEl = document.getElementById('penaltyStatusSelect');
    var vEl = document.getElementById('penaltyViolationSelect');
    if (qEl) qEl.value = '';
    if (sEl) sEl.value = '';
    if (vEl) vEl.value = '';
    filterPenaltyTable(true);
  }

  /* =========================================================
     SHARED PAGINATION RENDERER
     ========================================================= */
  var isAdminEditorial = (typeof window.isAdminEditorial !== 'undefined') ? window.isAdminEditorial : true;

  function renderClientPagination(matchedRows, currentPage, perPage, wrapId, infoId, btnsId, onPageChange) {
    var total = matchedRows.length;
    var totalPages = Math.max(1, Math.ceil(total / perPage));
    if (currentPage > totalPages) currentPage = totalPages;
    if (currentPage < 1) currentPage = 1;

    var startIdx = (currentPage - 1) * perPage;
    var endIdx = Math.min(startIdx + perPage, total);

    matchedRows.forEach(function(row, idx) {
      row.style.display = (idx >= startIdx && idx < endIdx) ? '' : 'none';
    });

    var wrap = document.getElementById(wrapId);
    var info = document.getElementById(infoId);
    var btns = document.getElementById(btnsId);
    if (!wrap || !info || !btns) return;

    if (total === 0) {
      wrap.style.display = 'none';
      return;
    }

    wrap.style.display = 'flex';
    if (isAdminEditorial) {
      info.textContent = 'Page ' + currentPage + ' of ' + totalPages;
      btns.innerHTML = '';

      var pBtn = document.createElement('button');
      pBtn.type = 'button';
      pBtn.className = 'op-ed-pag-arrow';
      pBtn.title = 'Previous page';
      pBtn.disabled = currentPage <= 1;
      pBtn.innerHTML = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>';
      pBtn.onclick = function() { onPageChange(currentPage - 1); };
      btns.appendChild(pBtn);

      var nBtn = document.createElement('button');
      nBtn.type = 'button';
      nBtn.className = 'op-ed-pag-arrow';
      nBtn.title = 'Next page';
      nBtn.disabled = currentPage >= totalPages;
      nBtn.innerHTML = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>';
      nBtn.onclick = function() { onPageChange(currentPage + 1); };
      btns.appendChild(nBtn);
      return;
    }

    info.textContent = 'Showing ' + (startIdx + 1) + ' to ' + endIdx + ' of ' + total + ' records';
    btns.innerHTML = '';

    var prevBtn = document.createElement('button');
    prevBtn.type = 'button';
    prevBtn.className = 'cems-page-btn';
    prevBtn.textContent = '« Prev';
    prevBtn.disabled = currentPage <= 1;
    prevBtn.onclick = function() { onPageChange(currentPage - 1); };
    btns.appendChild(prevBtn);

    for (var p = 1; p <= totalPages; p++) {
      (function(pageNum) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'cems-page-btn' + (pageNum === currentPage ? ' active' : '');
        b.textContent = pageNum;
        b.onclick = function() { onPageChange(pageNum); };
        btns.appendChild(b);
      })(p);
    }

    var nextBtn = document.createElement('button');
    nextBtn.type = 'button';
    nextBtn.className = 'cems-page-btn';
    nextBtn.textContent = 'Next »';
    nextBtn.disabled = currentPage >= totalPages;
    nextBtn.onclick = function() { onPageChange(currentPage + 1); };
    btns.appendChild(nextBtn);
  }

  document.addEventListener('keydown', function(e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
      var targetSearch = document.getElementById('overdueSearchInput') || document.getElementById('penaltySearchInput');
      if (targetSearch) {
        e.preventDefault();
        targetSearch.focus();
        targetSearch.select();
      }
    }
  });

  /* =========================================================
     MODAL 0: OVERDUE TRANSACTION DETAILS
     ========================================================= */
  function escapeHtml(str) {
    if (!str) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function openOverdueDetailsModal(rec) {
    if (!rec) return;

    var modal = document.getElementById('overdueDetailsModal');
    if (!modal) return;

    document.getElementById('odmRequestCode').textContent = rec.request_code || '—';
    var walkinEl = document.getElementById('odmWalkinBadge');
    if (walkinEl) {
      walkinEl.style.display = (rec.borrow_type === 'temporary') ? 'inline-block' : 'none';
    }

    // Borrower
    document.getElementById('odmUserName').textContent = rec.user_name || '—';
    document.getElementById('odmSchoolId').textContent = rec.school_id ? ('ID: ' + rec.school_id) : '—';
    document.getElementById('odmUserRole').textContent = rec.user_role || 'Borrower';
    document.getElementById('odmDepartment').textContent = rec.department || '—';

    var phoneEl = document.getElementById('odmUserPhone');
    if (phoneEl) {
      if (rec.user_phone) {
        phoneEl.innerHTML = '<a href="tel:' + encodeURIComponent(rec.user_phone) + '" style="color:#0284c7; font-weight:600; text-decoration:none;">' + escapeHtml(rec.user_phone) + '</a>';
      } else {
        phoneEl.textContent = 'None provided';
      }
    }

    var emailEl = document.getElementById('odmUserEmail');
    if (emailEl) {
      if (rec.user_email) {
        emailEl.innerHTML = '<a href="mailto:' + encodeURIComponent(rec.user_email) + '" style="color:#0284c7; font-weight:600; text-decoration:none;">' + escapeHtml(rec.user_email) + '</a>';
      } else {
        emailEl.textContent = 'None provided';
      }
    }

    // Equipment
    document.getElementById('odmEquipmentName').textContent = rec.equipment_name || '—';
    document.getElementById('odmEqCode').textContent = rec.eq_code || '—';
    document.getElementById('odmCategory').textContent = rec.eq_category || 'General';
    document.getElementById('odmRestriction').textContent = 'Tier: ' + (rec.eq_restriction || 'Standard');
    document.getElementById('odmQuantitySerial').textContent = 'Qty: ' + (rec.quantity || 1) + (rec.released_serial ? (' • SN: ' + rec.released_serial) : '');
    document.getElementById('odmRoomDestination').textContent = rec.room_destination ? rec.room_destination : 'Standard Custodian Checkout';
    document.getElementById('odmPurpose').textContent = rec.purpose || 'No purpose indicated.';

    // Schedule & sanction
    document.getElementById('odmBorrowDate').textContent = rec.borrow_date_formatted || '—';
    document.getElementById('odmDueDate').textContent = rec.due_date_formatted || '—';
    document.getElementById('odmDuration').textContent = rec.overdue_duration || 'Overdue';
    var sanctionEl = document.getElementById('odmSanctionBadge');
    if (sanctionEl) sanctionEl.textContent = rec.sanction_badge || rec.recommended_action || 'Warning Notice';
    document.getElementById('odmRuleSummary').textContent = rec.rule_summary || 'Standard overdue policy applied.';

    // Actions
    var remReqId = document.getElementById('odmReminderReqId');
    if (remReqId) remReqId.value = rec.id || '';

    var imposeBtn = document.getElementById('odmImposeFineBtn');
    if (imposeBtn) {
      imposeBtn.onclick = function() {
        closeOverdueDetailsModal();
        openAddPenaltyModal(rec.id, "Late Return / Overdue Violation", rec.recommended_action, rec.rule_summary);
      };
    }

    var retLink = document.getElementById('odmReturnLink');
    if (retLink) {
      retLink.href = rec.return_url || '#';
    }
    var retBtn = document.getElementById('odmReturnBtn');
    if (retBtn) {
      retBtn.onclick = function() {
        closeOverdueDetailsModal();
        openQuickOverdueReturnModal(rec);
      };
    }

    modal.style.display = 'flex';
  }

  function closeOverdueDetailsModal() {
    var modal = document.getElementById('overdueDetailsModal');
    if (modal) modal.style.display = 'none';
  }

  function toggleAddPenOther() {
    var sel = document.getElementById('addPenAction');
    var other = document.getElementById('addPenActionOther');
    if (sel && other) {
      if (sel.value === 'Others') {
        other.style.display = 'block';
        other.required = true;
        other.focus();
      } else {
        other.style.display = 'none';
        other.required = false;
        other.value = '';
      }
    }
  }

  function toggleMpPenOther() {
    var sel = document.getElementById('mpPenaltyAction');
    var other = document.getElementById('mpPenaltyActionOther');
    if (sel && other) {
      if (sel.value === 'Others') {
        other.style.display = 'block';
        other.required = true;
        other.focus();
      } else {
        other.style.display = 'none';
        other.required = false;
        other.value = '';
      }
    }
  }

  /* =========================================================
     MODALS: ADD & MANAGE PENALTY
     ========================================================= */
  function openAddPenaltyModal(reqId, defaultViolation, recommendedAction, ruleSummary) {
    var modal = document.getElementById('addPenaltyModal');
    var reqSel = document.getElementById('addPenReqSelect');
    var vSel = document.getElementById('addPenViolationType');
    var aSel = document.getElementById('addPenAction');
    var sSel = document.getElementById('addPenStatus');
    var descEl = document.getElementById('addPenDescription');
    if (reqSel && reqId) {
      reqSel.value = String(reqId);
    }
    if (vSel && defaultViolation) {
      vSel.value = defaultViolation;
    }
    if (aSel && recommendedAction) {
      var found = false;
      for (var i = 0; i < aSel.options.length; i++) {
        if (aSel.options[i].value === recommendedAction) {
          aSel.value = recommendedAction;
          found = true;
          break;
        }
      }
      if (!found) {
        aSel.value = 'Others';
        var otherIn = document.getElementById('addPenActionOther');
        if (otherIn) otherIn.value = recommendedAction;
      }
    }
    toggleAddPenOther();
    if (sSel && recommendedAction) {
      sSel.value = 'Assessed';
    }
    if (descEl) {
      descEl.value = ruleSummary || '';
    }
    if (modal) modal.style.display = 'flex';
  }

  function closeAddPenaltyModal() {
    var modal = document.getElementById('addPenaltyModal');
    if (modal) modal.style.display = 'none';
  }

  function openManagePenaltyModal(rec) {
    var modal = document.getElementById('managePenaltyModal');
    document.getElementById('mpRecordId').value = rec.id || '';
    document.getElementById('mpRecordSub').textContent = rec.request_code || rec.record_code || 'TXN-0000';
    document.getElementById('mpBorrowerName').textContent = (rec.user_name || '') + ' (' + (rec.school_id || '') + ')';
    document.getElementById('mpBorrowerContact').textContent = (rec.user_phone || 'No phone') + (rec.user_email ? ' • ' + rec.user_email : '');
    document.getElementById('mpEquipmentName').textContent = (rec.equipment_name || '') + ' (' + (rec.eq_code || '') + ')';
    document.getElementById('mpRoomLocation').textContent = rec.room_destination ? ('Room: ' + rec.room_destination) : 'Standard Checkout';

    var vSel = document.getElementById('mpViolationType');
    var aSel = document.getElementById('mpPenaltyAction');
    var sSel = document.getElementById('mpPenaltyStatus');

    if (vSel) vSel.value = rec.violation_type || 'Damage / Loss Incident';
    if (sSel) sSel.value = rec.penalty_status || 'Pending Assessment';

    if (aSel) {
      var actionVal = rec.penalty_action || 'Warning / First Offense Notice';
      var found = false;
      for (var j = 0; j < aSel.options.length; j++) {
        if (aSel.options[j].value === actionVal) {
          aSel.value = actionVal;
          found = true;
          break;
        }
      }
      if (!found && actionVal) {
        aSel.value = 'Others';
        var mpOther = document.getElementById('mpPenaltyActionOther');
        if (mpOther) mpOther.value = actionVal;
      }
      toggleMpPenOther();
    }

    document.getElementById('mpDescription').value = rec.description || '';
    document.getElementById('mpResolutionNotes').value = rec.resolution_notes || '';

    if (modal) modal.style.display = 'flex';
  }

  function closeManagePenaltyModal() {
    var modal = document.getElementById('managePenaltyModal');
    if (modal) modal.style.display = 'none';
  }

  function quickMarkSettled() {
    var sSel = document.getElementById('mpPenaltyStatus');
    var notes = document.getElementById('mpResolutionNotes');
    if (sSel) sSel.value = 'Settled';
    if (notes && !notes.value.trim()) {
      notes.value = 'Cleared and settled at the Property Custodian Office.';
    }
  }

  /* =========================================================
     PENALTY & INCIDENT DETAILS MODAL LOGIC
     ========================================================= */
  var currentSelectedPenalty = null;

  function openPenaltyDetailsModal(p) {
    currentSelectedPenalty = p;
    var modal = document.getElementById('penaltyDetailsModal');
    if (!modal) return;

    document.getElementById('pdmRecordCode').textContent = p.request_code || p.record_code || 'TXN-0000';

    var statusEl = document.getElementById('pdmStatusBadge');
    var statusText = p.penalty_status || 'Pending Assessment';
    statusEl.textContent = statusText;
    statusEl.className = 'badge';
    if (statusText === 'Assessed') {
      statusEl.classList.add('penalty-badge-assessed');
    } else if (statusText === 'Settled') {
      statusEl.classList.add('penalty-badge-settled');
    } else if (statusText === 'No Penalty') {
      statusEl.classList.add('penalty-badge-none');
    } else {
      statusEl.classList.add('penalty-badge-pending');
    }

    // Borrower
    document.getElementById('pdmUserName').textContent = p.user_name || '—';
    document.getElementById('pdmSchoolId').textContent = (p.school_id || '—') + ' • ' + (p.user_role || 'Borrower').toUpperCase();
    document.getElementById('pdmUserRole').textContent = p.user_role ? (p.user_role.charAt(0).toUpperCase() + p.user_role.slice(1)) : 'Borrower';
    document.getElementById('pdmDepartment').textContent = p.department || 'General Campus';

    var phoneEl = document.getElementById('pdmUserPhone');
    if (p.user_phone) {
      phoneEl.innerHTML = '<a href="tel:' + escapeHtml(p.user_phone) + '" class="font-mono" style="color:#0284c7; text-decoration:none; font-weight:600;">' + escapeHtml(p.user_phone) + '</a>';
    } else {
      phoneEl.textContent = 'No phone recorded';
    }

    var emailEl = document.getElementById('pdmUserEmail');
    if (p.user_email) {
      emailEl.innerHTML = '<a href="mailto:' + escapeHtml(p.user_email) + '" style="color:#64748b; text-decoration:none;">' + escapeHtml(p.user_email) + '</a>';
    } else {
      emailEl.textContent = 'No email recorded';
    }

    // Equipment & Transaction
    document.getElementById('pdmEquipmentName').textContent = p.equipment_name || '—';
    document.getElementById('pdmEqCode').textContent = p.eq_code || '—';
    document.getElementById('pdmSerial').textContent = p.released_serial || 'Standard (No SN recorded)';
    document.getElementById('pdmRequestCode').textContent = p.request_code || '—';
    document.getElementById('pdmRoom').textContent = p.room_destination || 'Standard Campus / Lab Use';

    // Violation & Incident
    document.getElementById('pdmViolationType').textContent = p.violation_type || 'Damage / Loss Incident';
    document.getElementById('pdmTimestamp').textContent = p.created_at ? p.created_at : '—';
    document.getElementById('pdmRecordedBy').textContent = p.recorded_by ? ('Recorded by: ' + p.recorded_by) : '';
    document.getElementById('pdmDescription').textContent = p.description || 'No specific remarks recorded.';

    // Sanction & Resolution
    document.getElementById('pdmSanctionAction').textContent = p.penalty_action || 'Property Office Assessment';
    document.getElementById('pdmPenaltyStatusText').textContent = statusText;

    var resWrap = document.getElementById('pdmResolutionWrap');
    if (p.resolution_notes || p.resolved_at) {
      resWrap.style.display = 'block';
      document.getElementById('pdmResolutionNotes').textContent = p.resolution_notes || 'Marked as settled / cleared.';
      document.getElementById('pdmClearedAt').textContent = p.resolved_at ? ('Cleared at: ' + p.resolved_at) : '';
    } else {
      resWrap.style.display = 'none';
    }

    // Connect Manage Button
    var manageBtn = document.getElementById('pdmManageBtn');
    if (manageBtn) {
      manageBtn.onclick = function() {
        closePenaltyDetailsModal();
        openManagePenaltyModal(currentSelectedPenalty);
      };
    }

    modal.style.display = 'flex';
  }

  function closePenaltyDetailsModal() {
    var modal = document.getElementById('penaltyDetailsModal');
    if (modal) modal.style.display = 'none';
    currentSelectedPenalty = null;
  }

  function handlePenaltyRowClick(e, p) {
    if (e.target.closest('button') || e.target.closest('a') || e.target.closest('input')) return;
    openPenaltyDetailsModal(p);
  }

  // Close modals on backdrop click or ESC key
  window.addEventListener('click', function(e) {
    var odm = document.getElementById('overdueDetailsModal');
    if (e.target === odm) closeOverdueDetailsModal();
    var pdm = document.getElementById('penaltyDetailsModal');
    if (e.target === pdm) closePenaltyDetailsModal();
    var apm = document.getElementById('addPenaltyModal');
    if (e.target === apm) closeAddPenaltyModal();
    var mpm = document.getElementById('managePenaltyModal');
    if (e.target === mpm) closeManagePenaltyModal();
    var qor = document.getElementById('quickOverdueReturnModal');
    if (e.target === qor) closeQuickOverdueReturnModal();
  });

  window.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      closeOverdueDetailsModal();
      closePenaltyDetailsModal();
      closeAddPenaltyModal();
      closeManagePenaltyModal();
      closeQuickOverdueReturnModal();
    }
  });

  function openQuickOverdueReturnModal(rec) {
    if (!rec) return;
    var modal = document.getElementById('quickOverdueReturnModal');
    if (!modal) return;
    document.getElementById('qorRequestId').value = rec.id || '';
    document.getElementById('qorSubTitle').textContent = (rec.request_code || 'TXN-0000') + (rec.overdue_duration ? (' • ' + rec.overdue_duration) : '');
    document.getElementById('qorBorrowerName').textContent = (rec.user_name || '—') + (rec.school_id ? (' (' + rec.school_id + ')') : '');
    document.getElementById('qorEquipmentName').textContent = (rec.equipment_name || '—') + ' x' + (rec.quantity || 1);

    var condEl = document.getElementById('qorCondition');
    var penEl = document.getElementById('qorPenaltyStatus');
    var actEl = document.getElementById('qorPenaltyAction');
    var remEl = document.getElementById('qorRemarks');
    if (condEl) condEl.value = 'Good';
    if (penEl) penEl.value = 'No Penalty';
    if (remEl) remEl.value = '';
    if (actEl && rec.recommended_action) {
      for (var i = 0; i < actEl.options.length; i++) {
        if (actEl.options[i].value === rec.recommended_action) {
          actEl.value = rec.recommended_action;
          break;
        }
      }
    }
    toggleQuickReturnFields();
    modal.style.display = 'flex';
  }

  function closeQuickOverdueReturnModal() {
    var modal = document.getElementById('quickOverdueReturnModal');
    if (modal) modal.style.display = 'none';
  }

  function toggleQuickReturnFields() {
    var condEl = document.getElementById('qorCondition');
    var penEl = document.getElementById('qorPenaltyStatus');
    var wrap = document.getElementById('qorSanctionWrap');
    if (!condEl || !penEl || !wrap) return;
    if (condEl.value !== 'Good' && penEl.value === 'No Penalty') {
      penEl.value = 'Pending Assessment';
    }
    wrap.style.display = (condEl.value !== 'Good' || penEl.value !== 'No Penalty') ? 'block' : 'none';
  }

  function submitOverdueReturnAjax(e, form) {
    if (e) e.preventDefault();
    if (!form) return false;
    var btn = document.getElementById('qorSubmitBtn');
    if (btn && btn.disabled) return false;
    if (btn) {
      btn.disabled = true;
      btn.style.opacity = '0.6';
    }
    if (window.CEMS && typeof window.CEMS.startProgress === 'function') {
      window.CEMS.startProgress();
    }

    var fd = new FormData(form);
    fd.set('ajax', '1');

    fetch('overdue.php', {
      method: 'POST',
      body: fd,
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
      if (window.CEMS && typeof window.CEMS.completeProgress === 'function') {
        window.CEMS.completeProgress();
      }
      if (btn) {
        btn.disabled = false;
        btn.style.opacity = '';
      }
      if (data && data.ok) {
        closeQuickOverdueReturnModal();
        var reqId = String(data.req_id || '');
        var row = document.querySelector('tr.overdue-row[data-request-id="' + reqId + '"]');
        var rowType = row ? (row.getAttribute('data-type') || 'standard') : (data.borrow_type || 'standard');
        if (row && row.parentNode) {
          row.parentNode.removeChild(row);
        }

        // Update editorial KPI mini-counts without page reload
        var totalEl = document.getElementById('edOvTotalVal');
        var stdEl = document.getElementById('edOvStdVal');
        var wkEl = document.getElementById('edOvWalkinVal');
        if (totalEl) {
          var nextTotal = Math.max(0, (parseInt(totalEl.textContent.replace(/,/g, ''), 10) || 0) - 1);
          totalEl.textContent = nextTotal.toLocaleString();
        }
        if (rowType === 'temporary' && wkEl) {
          var nextWk = Math.max(0, (parseInt(wkEl.textContent.replace(/,/g, ''), 10) || 0) - 1);
          wkEl.textContent = nextWk.toLocaleString();
        } else if (stdEl) {
          var nextStd = Math.max(0, (parseInt(stdEl.textContent.replace(/,/g, ''), 10) || 0) - 1);
          stdEl.textContent = nextStd.toLocaleString();
        }

        // Update active Overdue sidebar pill badge if present
        var ovLink = document.querySelector('.ed-nav-item[href*="view=overdue"] .ed-nav-badge');
        if (ovLink) {
          var nextBadge = Math.max(0, (parseInt(ovLink.textContent.trim(), 10) || 0) - 1);
          if (nextBadge <= 0) {
            ovLink.style.display = 'none';
          } else {
            ovLink.textContent = String(nextBadge);
          }
        }

        var remaining = document.querySelectorAll('tr.overdue-row');
        if (!remaining.length) {
          var tCard = document.getElementById('edOvTableCard');
          if (tCard) {
            tCard.innerHTML = '<div style="padding:38px 20px; text-align:center;">'
              + '<div style="font-size:14px; font-weight:700; color:#080C16;">No Active Overdue Equipment</div>'
              + '<div style="font-size:12px; color:#64748B; margin-top:4px;">All currently borrowed equipment is within the expected return schedule.</div>'
              + '</div>';
          }
        } else {
          filterOverdueTable(false);
        }

        if (window.CEMS && typeof window.CEMS.toast === 'function') {
          window.CEMS.toast(data.message || 'Return confirmed.', 'success', 6500);
        }
      } else {
        if (window.CEMS && typeof window.CEMS.toast === 'function') {
          window.CEMS.toast((data && data.message) ? data.message : 'Failed to process return.', 'error', 7500);
        }
      }
    })
    .catch(function() {
      if (window.CEMS && typeof window.CEMS.completeProgress === 'function') {
        window.CEMS.completeProgress();
      }
      if (btn) {
        btn.disabled = false;
        btn.style.opacity = '';
      }
      if (window.CEMS && typeof window.CEMS.toast === 'function') {
        window.CEMS.toast('Network error while confirming return. Please try again.', 'error', 7500);
      }
    });
    return false;
  }

  function sendReminderAjax(e, form) {
    if (e) e.preventDefault();
    if (!form) return false;
    var btn = form.querySelector('button[type="submit"]');
    if (btn && btn.disabled) return false;

    if (btn) {
      btn.disabled = true;
      btn.style.opacity = '0.6';
    }
    if (window.CEMS && typeof window.CEMS.startProgress === 'function') {
      window.CEMS.startProgress();
    }

    var fd = new FormData(form);
    fd.set('ajax', '1');

    fetch('overdue.php', {
      method: 'POST',
      body: fd,
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
      if (window.CEMS && typeof window.CEMS.completeProgress === 'function') {
        window.CEMS.completeProgress();
      }
      if (btn) {
        btn.disabled = false;
        btn.style.opacity = '';
      }
      if (data && data.ok) {
        if (window.CEMS && typeof window.CEMS.toast === 'function') {
          window.CEMS.toast(data.message || 'Reminder sent.', 'success', 6500);
        }
      } else {
        if (window.CEMS && typeof window.CEMS.toast === 'function') {
          window.CEMS.toast((data && data.message) ? data.message : 'Failed to send reminder.', 'error', 7500);
        }
      }
    })
    .catch(function() {
      if (window.CEMS && typeof window.CEMS.completeProgress === 'function') {
        window.CEMS.completeProgress();
      }
      if (btn) {
        btn.disabled = false;
        btn.style.opacity = '';
      }
      if (window.CEMS && typeof window.CEMS.toast === 'function') {
        window.CEMS.toast('Network error while sending reminder. Please try again.', 'error', 7500);
      }
    });

    return false;
  }

