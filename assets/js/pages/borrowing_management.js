var currentDetailModalReq = null;

function escCustHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function openCustodianDetailModal(req) {
    currentDetailModalReq = req;
    var codeHtml = escCustHtml(req.request_code || '');
    if (req.borrow_type === 'temporary') {
        codeHtml += ' <span class="badge" style="background:rgba(245,184,46,0.2); color:#F5B82E; border:1px solid rgba(245,184,46,0.45); font-size:10px; font-weight:700; margin-left:6px;">WALK-IN</span>';
    }
    document.getElementById('cdmReqCode').innerHTML = codeHtml;
    document.getElementById('cdmStatusBadge').innerHTML = req.status_badge_html || escCustHtml(req.status);

    document.getElementById('cdmEqName').textContent = req.equipment_name || '';
    document.getElementById('cdmEqCode').textContent = req.equipment_code || '';
    document.getElementById('cdmEqCat').textContent = req.equipment_category || 'Equipment';

    var imgEl = document.getElementById('cdmEqImg');
    if (req.equipment_image) {
        imgEl.innerHTML = '<img src="' + (window.LOGEQ_BASE_URL || '/') + escCustHtml(req.equipment_image) + '" style="width:100%; height:100%; object-fit:contain; padding:3px; background:#fff; border-radius:8px; border:1px solid #e2e8f0;" alt="Eq">';
    } else {
        imgEl.innerHTML = '<div style="width:100%; height:100%; background:#f1f5f9; display:flex; align-items:center; justify-content:center; color:#94a3b8; border-radius:8px; border:1px solid #e2e8f0;">' + (window.LOGEQ_PKG_ICON || '') + '</div>';
    }

    var serialWrap = document.getElementById('cdmSerialWrap');
    if (req.released_serial && req.released_serial.trim() !== '') {
        serialWrap.innerHTML = '<div style="font-size:10px; font-weight:700; text-transform:uppercase; color:#64748b; margin-bottom:2px;">Serial / Tag</div>' +
            '<span class="font-mono" style="font-size:12.5px; font-weight:800; color:#080C16; background:#FEF3C7; padding:3px 9px; border-radius:6px; border:1px solid #FDE68A; display:inline-block;">' + escCustHtml(req.released_serial) + '</span>';
    } else {
        serialWrap.innerHTML = '<div style="font-size:10px; font-weight:700; text-transform:uppercase; color:#94a3b8; margin-bottom:2px;">Serial / Tag</div>' +
            '<span style="font-size:11px; color:#64748b; font-weight:600; background:#f1f5f9; padding:3px 8px; border-radius:6px; display:inline-block;">Not Assigned</span>';
    }

    document.getElementById('cdmUserName').textContent = req.user_name || '—';
    document.getElementById('cdmUserRole').textContent = (req.school_id || '') + ' \u2022 ' + String(req.user_role || '').toUpperCase();
    document.getElementById('cdmUserPhone').textContent = req.user_phone || 'No phone recorded';
    document.getElementById('cdmUserEmail').textContent = req.user_email || 'No email recorded';

    var deptStr = req.user_dept || 'N/A';
    if (req.user_year || req.user_section) {
        deptStr += ' \u2022 ' + [req.user_year, req.user_section].filter(Boolean).join(' - ');
    }
    document.getElementById('cdmUserDept').textContent = deptStr;

    document.getElementById('cdmQty').textContent = req.quantity || '1';
    document.getElementById('cdmRoom').textContent = req.room_destination || 'Campus Use';
    document.getElementById('cdmPurpose').textContent = req.purpose || '—';

    var bAt = document.getElementById('cdmBorrowedAt');
    var rAt = document.getElementById('cdmReturnedAt');
    var reqAt = document.getElementById('cdmRequestedAt');
    var dAt = document.getElementById('cdmDueAt');
    if (bAt) bAt.textContent = req.fmt_released_at || '—';
    if (rAt) rAt.textContent = req.fmt_actual_return || '—';
    if (reqAt) reqAt.textContent = req.fmt_created_at || '—';
    if (dAt) dAt.textContent = req.fmt_expected_return || '—';

    var facInfo = document.getElementById('cdmFacInfo');
    var facBadge = document.getElementById('cdmFacBadge');
    var facRem = document.getElementById('cdmFacRemarks');
    if (req.faculty_name) {
        facInfo.textContent = req.faculty_name + (req.faculty_code ? ' (' + req.faculty_code + ')' : '');
        facBadge.innerHTML = '<span class="badge badge-available" style="font-size:10px; padding:2px 7px;">' + escCustHtml(req.faculty_approval_status || 'Approved') + '</span>';
        if (req.faculty_remarks && req.faculty_remarks.trim() !== '') {
            facRem.style.display = 'block';
            facRem.textContent = '"' + req.faculty_remarks + '"';
        } else {
            facRem.style.display = 'none';
        }
    } else if (req.borrow_type === 'temporary') {
        facInfo.textContent = 'Counter Walk-in Release';
        facBadge.innerHTML = '<span class="badge" style="background:#FEF3C7; color:#B45309; font-size:10px; padding:2px 7px;">Walk-in</span>';
        facRem.style.display = 'none';
    } else {
        facInfo.textContent = 'Not Required (N/A)';
        facBadge.innerHTML = '';
        facRem.style.display = 'none';
    }

    var condBefore = req.condition_before || 'Good';
    var condAfter = req.condition_after || (req.status === 'Returned' ? 'Good' : '—');
    document.getElementById('cdmConditions').textContent = condBefore + ' / ' + condAfter;
    document.getElementById('cdmCustRemarks').textContent = req.custodian_remarks ? '"' + req.custodian_remarks + '"' : '';

    var dmgBox = document.getElementById('cdmDamageBox');
    var hasCondIssue = (req.condition_after && req.condition_after !== 'Good' && req.condition_after !== '');
    var hasDmgDesc = (req.damage_description && req.damage_description.trim() !== '');
    if (hasCondIssue || hasDmgDesc) {
        dmgBox.style.display = 'block';
        document.getElementById('cdmPenaltyBadge').textContent = (req.penalty_status && req.penalty_status !== 'No Penalty') ? req.penalty_status : '';
        var dParts = [];
        if (hasCondIssue) dParts.push('Condition: <strong>' + escCustHtml(req.condition_after) + '</strong>');
        if (hasDmgDesc) dParts.push(escCustHtml(req.damage_description));
        document.getElementById('cdmDamageText').innerHTML = dParts.join(' &bull; ');
    } else {
        dmgBox.style.display = 'none';
    }

    // Contextual footer buttons
    var footerActions = document.getElementById('cdmFooterActions');
    var actHtml = '';
    if (req.status === 'Pending') {
        actHtml += '<button type="button" class="btn btn-secondary btn-sm" onclick="closeCustodianDetailModal();openRejectModal(currentDetailModalReq.id, currentDetailModalReq.user_name, currentDetailModalReq.equipment_name)">Reject</button>';
        actHtml += '<button type="button" class="btn btn-primary btn-sm" onclick="closeCustodianDetailModal();openApproveModal(currentDetailModalReq.id, currentDetailModalReq.user_name, currentDetailModalReq.equipment_name)">Approve</button>';
    } else if (req.status === 'Approved') {
        actHtml += '<button type="button" class="btn btn-primary btn-sm" onclick="var r=currentDetailModalReq;closeCustodianDetailModal();openReleaseModal(r)">Verify &amp; Release</button>';
    } else if (req.status === 'Borrowed' || req.status === 'Overdue') {
        if (req.borrow_type === 'temporary') {
            actHtml += '<button type="button" class="btn btn-primary btn-sm" onclick="var r=currentDetailModalReq;closeCustodianDetailModal();openQuickReturnModal(r)">&#10003; Quick Return</button>';
        }
        actHtml += '<button type="button" class="btn btn-secondary btn-sm" onclick="var r=currentDetailModalReq;closeCustodianDetailModal();openReturnModal(r)">Process Return</button>';
        actHtml += '<a href="overdue.php?view=penalties&add_for=' + encodeURIComponent(req.id) + '" class="btn btn-secondary btn-sm" style="color:#b45309; border-color:#fde68a; background:#fffbeb;">+ Penalty</a>';
    } else if (req.status === 'Returned') {
        actHtml += '<a href="overdue.php?view=penalties&add_for=' + encodeURIComponent(req.id) + '" class="btn btn-secondary btn-sm" style="color:#b45309; border-color:#fde68a; background:#fffbeb;">+ Penalty</a>';
    }
    footerActions.innerHTML = actHtml;

    document.getElementById('custodianDetailModal').style.display = 'flex';
}

function closeCustodianDetailModal() {
    document.getElementById('custodianDetailModal').style.display = 'none';
    currentDetailModalReq = null;
}

function openQuickReturnModal(req) {
    document.getElementById('qrReqId').value = req.id;
    document.getElementById('qrEqName').innerText = req.equipment_name + (req.quantity > 1 ? ' (x' + req.quantity + ')' : '');
    document.getElementById('qrBorrowerName').innerText = req.user_name + ' (' + req.school_id + ')';
    document.getElementById('qrRoomDest').innerText = req.room_destination || 'N/A';
    document.getElementById('quickReturnModal').style.display = 'flex';
}

function closeQuickReturnModal() {
    document.getElementById('quickReturnModal').style.display = 'none';
}

function openApproveModal(id, userName, eqName) {
    document.getElementById('approveReqId').value = id;
    document.getElementById('apprUserName').innerText = userName;
    document.getElementById('apprEqName').innerText = eqName;
    document.getElementById('approveModal').style.display = 'flex';
}

function openRejectModal(id, userName, eqName) {
    document.getElementById('rejectReqId').value = id;
    document.getElementById('rejUserName').innerText = userName;
    document.getElementById('rejEqName').innerText = eqName;
    document.getElementById('rejectModal').style.display = 'flex';
}

function openReleaseModal(req) {
    document.getElementById('relReqId').value = req.id;
    document.getElementById('relUserName').innerText = req.user_name;
    document.getElementById('relUserRole').innerText = req.school_id + ' \u2022 ' + req.user_role.toUpperCase();
    
    let acad = req.user_dept || '';
    if (req.user_year || req.user_section) {
        acad += ' (' + (req.user_year ? req.user_year + ' ' : '') + (req.user_section ? req.user_section : '') + ')';
    }
    document.getElementById('relUserAcad').innerText = acad || 'N/A';

    document.getElementById('relEqName').innerText = req.equipment_name;
    document.getElementById('relEqCode').innerText = req.equipment_code;
    document.getElementById('relEqQty').innerText = req.quantity + ' unit(s)';
    document.getElementById('relEqReturn').innerText = req.expected_return_date;
    document.getElementById('relEqPurpose').innerText = req.purpose || 'N/A';
    document.getElementById('relUserPhone').innerText = req.user_phone || 'No phone recorded';
    document.getElementById('relRoomDest').innerText = req.room_destination || 'Standard Campus / Lab Use';

    // Faculty Endorsement
    if (req.faculty_name || req.faculty_approval_status === 'Approved') {
        document.getElementById('relFacContent').style.display = 'block';
        document.getElementById('relFacNone').style.display = 'none';
        document.getElementById('relFacName').innerText = req.faculty_name || 'Assigned Faculty';
        document.getElementById('relFacDept').innerText = (req.faculty_code ? req.faculty_code + ' \u2022 ' : '') + (req.faculty_dept || 'USTP Faculty');
        document.getElementById('relFacRemarks').innerText = req.faculty_remarks || 'Endorsed & Approved';
        
        let badge = document.getElementById('relFacBadge');
        badge.innerText = 'Approved';
        badge.className = 'badge badge-available';
    } else if (req.faculty_approval_status === 'Pending') {
        document.getElementById('relFacContent').style.display = 'block';
        document.getElementById('relFacNone').style.display = 'none';
        document.getElementById('relFacName').innerText = req.faculty_name || 'Pending Assignment';
        document.getElementById('relFacDept').innerText = 'Awaiting review';
        document.getElementById('relFacRemarks').innerText = 'Pending faculty authorization';
        
        let badge = document.getElementById('relFacBadge');
        badge.innerText = 'Pending';
        badge.className = 'badge badge-warning';
    } else {
        document.getElementById('relFacContent').style.display = 'none';
        document.getElementById('relFacNone').style.display = 'block';
        
        let badge = document.getElementById('relFacBadge');
        badge.innerText = 'Not Required';
        badge.className = 'badge';
        badge.style.background = '#f1f5f9';
        badge.style.color = '#64748b';
    }
    
    document.getElementById('releaseForm').reset();
    document.getElementById('releaseModal').style.display = 'flex';
}

function openReturnModal(req) {
    document.getElementById('retReqId').value = req.id;
    document.getElementById('retUserName').innerText = req.user_name;
    document.getElementById('retUserRole').innerText = req.school_id + ' \u2022 ' + req.user_role.toUpperCase();
    document.getElementById('retUserPhone').innerText = req.user_phone || 'No phone recorded';
    document.getElementById('retTransCode').innerText = req.request_code;
    
    document.getElementById('retEqName').innerText = req.equipment_name;
    document.getElementById('retEqSerial').innerText = req.released_serial || req.equipment_code;
    document.getElementById('retEqQty').innerText = req.quantity + ' unit(s)';
    document.getElementById('retRoomLoc').innerText = req.room_destination || 'N/A';
    document.getElementById('retBorrowType').innerText = (req.borrow_type === 'temporary') ? 'Temporary Walk-in' : 'Standard Request';
    document.getElementById('retRelBy').innerText = req.released_by_name ? (req.released_by_name + (req.released_at ? ' (' + req.released_at + ')' : '')) : '—';
    
    document.getElementById('returnForm').reset();
    toggleDamageForm(); 
    document.getElementById('returnModal').style.display = 'flex';
}

function toggleDamageForm() {
    let radios = document.getElementsByName('condition_after');
    let condition = 'Good';
    for (let i = 0; i < radios.length; i++) {
        if (radios[i].checked) { condition = radios[i].value; break; }
    }
    
    let damageForm = document.getElementById('damageForm');
    let damageDesc = document.getElementById('damage_description');
    let damageStar = document.getElementById('damageReqStar');
    let penStatus = document.getElementById('retPenaltyStatus');
    let penAction = document.getElementById('retPenaltyAction');

    if (condition === 'Good') {
        damageForm.style.background = '#fffbeb';
        damageForm.style.borderColor = '#fde68a';
        damageDesc.removeAttribute('required');
        if (damageStar) damageStar.style.display = 'none';
        if (penStatus) penStatus.value = 'No Penalty';
    } else {
        damageForm.style.background = '#fef2f2';
        damageForm.style.borderColor = '#fecaca';
        damageDesc.setAttribute('required', 'required');
        if (damageStar) damageStar.style.display = 'inline';
        if (penStatus && penStatus.value === 'No Penalty') {
            penStatus.value = 'Assessed';
        }
        if (penAction && (condition === 'Major Damage' || condition === 'Lost')) {
            penAction.value = 'Repair / Exact Item Replacement Required';
        }
    }
    toggleRetPenOther();
}

function toggleRetPenOther() {
    var sel = document.getElementById('retPenaltyAction');
    var other = document.getElementById('retPenaltyActionOther');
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

function openWalkinModal() {
    document.getElementById('walkinForm').reset();
    ['walkinBorrowerSearchInput', 'walkinEquipmentSearchInput', 'walkinFacultySearchInput'].forEach(function(id) {
        var el = document.getElementById(id);
        if (el) {
            el.value = '';
            el.classList.remove('has-selection');
        }
    });
    ['walkinBorrowerSelect', 'walkinEquipmentSelect', 'walkinFacultySelect'].forEach(function(id) {
        var sel = document.getElementById(id);
        if (sel) sel.value = '';
    });
    ['walkinBorrowerComboMenu', 'walkinEquipmentComboMenu', 'walkinFacultyComboMenu'].forEach(function(id) {
        var m = document.getElementById(id);
        if (m) m.classList.remove('open');
    });
    document.getElementById('walkinBorrowerPreview').style.display = 'none';
    document.getElementById('walkinEquipmentPreview').style.display = 'none';
    var facWrap = document.getElementById('walkinFacultyWrap');
    if (facWrap) facWrap.style.display = 'none';
    syncWalkinRoomButtons();
    document.getElementById('walkinModal').style.display = 'flex';
}

function closeWalkinModal() {
    document.getElementById('walkinModal').style.display = 'none';
}

function getWalkinComboElements(type) {
    if (type === 'borrower') {
        return {
            wrap: document.getElementById('walkinBorrowerComboWrap'),
            inp: document.getElementById('walkinBorrowerSearchInput'),
            sel: document.getElementById('walkinBorrowerSelect'),
            menu: document.getElementById('walkinBorrowerComboMenu'),
            optClass: '.walkin-borrower-opt',
            noMatch: document.getElementById('walkinBorrowerNoMatch')
        };
    } else if (type === 'equipment') {
        return {
            wrap: document.getElementById('walkinEquipmentComboWrap'),
            inp: document.getElementById('walkinEquipmentSearchInput'),
            sel: document.getElementById('walkinEquipmentSelect'),
            menu: document.getElementById('walkinEquipmentComboMenu'),
            optClass: '.walkin-equipment-opt',
            noMatch: document.getElementById('walkinEquipmentNoMatch')
        };
    } else {
        return {
            wrap: document.getElementById('walkinFacultyComboWrap'),
            inp: document.getElementById('walkinFacultySearchInput'),
            sel: document.getElementById('walkinFacultySelect'),
            menu: document.getElementById('walkinFacultyComboMenu'),
            optClass: '.walkin-faculty-opt',
            noMatch: document.getElementById('walkinFacultyNoMatch')
        };
    }
}

function filterWalkinComboOptions(type, query) {
    var cfg = getWalkinComboElements(type);
    if (!cfg.menu) return;
    var q = (query || '').toLowerCase().trim();
    var items = cfg.menu.querySelectorAll(cfg.optClass);
    var matchCount = 0;
    items.forEach(function(item) {
        var searchBlob = item.getAttribute('data-search') || '';
        var label = (item.getAttribute('data-label') || '').toLowerCase();
        var visible = (!q || searchBlob.indexOf(q) !== -1 || label.indexOf(q) !== -1);
        item.style.display = visible ? 'flex' : 'none';
        if (visible) matchCount++;
    });
    if (cfg.noMatch) {
        cfg.noMatch.style.display = (items.length > 0 && matchCount === 0) ? 'block' : 'none';
    }
}

function onWalkinComboType(type) {
    var cfg = getWalkinComboElements(type);
    if (!cfg.inp || !cfg.menu) return;
    if (cfg.sel) {
        cfg.sel.value = '';
        if (type === 'borrower') updateBorrowerPreview();
        else if (type === 'equipment') updateEquipmentPreview();
    }
    cfg.inp.classList.remove('has-selection');
    cfg.inp.setCustomValidity('');
    filterWalkinComboOptions(type, cfg.inp.value);
    ['borrower', 'equipment', 'faculty'].forEach(function(other) {
        if (other !== type) {
            var oCfg = getWalkinComboElements(other);
            if (oCfg.menu) oCfg.menu.classList.remove('open');
        }
    });
    cfg.menu.classList.add('open');
}

function openWalkinComboMenu(type) {
    var cfg = getWalkinComboElements(type);
    if (!cfg.inp || !cfg.menu) return;
    var queryToFilter = (cfg.sel && cfg.sel.value) ? '' : cfg.inp.value;
    filterWalkinComboOptions(type, queryToFilter);
    ['borrower', 'equipment', 'faculty'].forEach(function(other) {
        if (other !== type) {
            var oCfg = getWalkinComboElements(other);
            if (oCfg.menu) oCfg.menu.classList.remove('open');
        }
    });
    cfg.menu.classList.add('open');
}

function toggleWalkinComboMenu(type, e) {
    if (e) e.stopPropagation();
    var cfg = getWalkinComboElements(type);
    if (!cfg.menu) return;
    if (cfg.menu.classList.contains('open')) {
        cfg.menu.classList.remove('open');
    } else {
        filterWalkinComboOptions(type, '');
        ['borrower', 'equipment', 'faculty'].forEach(function(other) {
            if (other !== type) {
                var oCfg = getWalkinComboElements(other);
                if (oCfg.menu) oCfg.menu.classList.remove('open');
            }
        });
        cfg.menu.classList.add('open');
        if (cfg.inp) cfg.inp.focus();
    }
}

function selectWalkinCombo(type, id, label) {
    var cfg = getWalkinComboElements(type);
    if (cfg.sel) cfg.sel.value = String(id);
    if (cfg.inp) {
        cfg.inp.value = label;
        cfg.inp.classList.add('has-selection');
        cfg.inp.setCustomValidity('');
    }
    if (cfg.menu) cfg.menu.classList.remove('open');
    if (type === 'borrower') updateBorrowerPreview();
    else if (type === 'equipment') updateEquipmentPreview();
}

document.addEventListener('click', function(e) {
    ['borrower', 'equipment', 'faculty'].forEach(function(type) {
        var cfg = getWalkinComboElements(type);
        if (cfg.wrap && cfg.menu && !cfg.wrap.contains(e.target)) {
            cfg.menu.classList.remove('open');
        }
    });
});

(function() {
    var wf = document.getElementById('walkinForm');
    if (!wf) return;
    wf.addEventListener('submit', function(e) {
        var bSel = document.getElementById('walkinBorrowerSelect');
        var bInp = document.getElementById('walkinBorrowerSearchInput');
        var eSel = document.getElementById('walkinEquipmentSelect');
        var eInp = document.getElementById('walkinEquipmentSearchInput');
        var fSel = document.getElementById('walkinFacultySelect');
        var fInp = document.getElementById('walkinFacultySearchInput');

        if (!bSel || !bSel.value) {
            e.preventDefault();
            if (bInp) {
                bInp.setCustomValidity('Please select an active borrower from the dropdown list.');
                bInp.reportValidity();
                openWalkinComboMenu('borrower');
            }
            return;
        }
        if (!eSel || !eSel.value) {
            e.preventDefault();
            if (eInp) {
                eInp.setCustomValidity('Please select an equipment item from the dropdown list.');
                eInp.reportValidity();
                openWalkinComboMenu('equipment');
            }
            return;
        }
        if (fSel && fSel.required && !fSel.value) {
            e.preventDefault();
            if (fInp) {
                fInp.setCustomValidity('Please select the instructing / authorizing faculty member.');
                fInp.reportValidity();
                openWalkinComboMenu('faculty');
            }
            return;
        }
    });
})();

function setQuickRoom(room, btnEl) {
    var inp = document.getElementById('walkinRoomInput');
    if (inp) inp.value = room;
    syncWalkinRoomButtons();
}

function syncWalkinRoomButtons() {
    var inp = document.getElementById('walkinRoomInput');
    var cur = inp ? inp.value.trim() : '';
    var pills = document.querySelectorAll('.walkin-room-pill');
    pills.forEach(function(p) {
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

function updateBorrowerPreview() {
    var select = document.getElementById('walkinBorrowerSelect');
    var opt = select.options[select.selectedIndex];
    var prev = document.getElementById('walkinBorrowerPreview');
    if (!opt || !opt.value) {
        prev.style.display = 'none';
        syncWalkinFacultyAuth();
        return;
    }
    document.getElementById('wbName').innerText = opt.getAttribute('data-name') || '';
    document.getElementById('wbMeta').innerText = (opt.getAttribute('data-school-id') || '') + ' \u2022 ' + (opt.getAttribute('data-role') || '') + ' (' + (opt.getAttribute('data-dept') || '') + ')';
    document.getElementById('wbPhone').innerText = opt.getAttribute('data-phone') || 'No phone recorded';
    prev.style.display = 'block';
    syncWalkinFacultyAuth();
}

function updateEquipmentPreview() {
    var select = document.getElementById('walkinEquipmentSelect');
    var opt = select.options[select.selectedIndex];
    var prev = document.getElementById('walkinEquipmentPreview');
    if (!opt || !opt.value) {
        prev.style.display = 'none';
        syncWalkinFacultyAuth();
        return;
    }
    document.getElementById('weCode').innerText = opt.getAttribute('data-code') || '';
    document.getElementById('weAvail').innerText = 'Available: ' + (opt.getAttribute('data-avail') || '0');
    document.getElementById('weLoc').innerText = opt.getAttribute('data-loc') || 'Custodian Office';
    var restrict = opt.getAttribute('data-restriction') || 'None';
    var rBadge = document.getElementById('weRestrictBadge');
    if (rBadge) {
        rBadge.style.display = (restrict.toLowerCase().indexOf('faculty') !== -1) ? 'inline-block' : 'none';
    }
    prev.style.display = 'block';

    var serialInput = document.getElementById('walkinSerialInput');
    if (serialInput) {
        serialInput.value = opt.getAttribute('data-code') || '';
    }
    syncWalkinFacultyAuth();
}

function syncWalkinFacultyAuth() {
    var bSelect = document.getElementById('walkinBorrowerSelect');
    var eSelect = document.getElementById('walkinEquipmentSelect');
    var facWrap = document.getElementById('walkinFacultyWrap');
    var facSelect = document.getElementById('walkinFacultySelect');
    var reqStar = document.getElementById('walkinFacReqStar');
    var hintBadge = document.getElementById('walkinFacHintBadge');
    if (!bSelect || !eSelect || !facWrap || !facSelect) return;

    var bOpt = bSelect.options[bSelect.selectedIndex];
    var eOpt = eSelect.options[eSelect.selectedIndex];
    var role = (bOpt && bOpt.value) ? (bOpt.getAttribute('data-role') || '').toUpperCase() : '';
    var restrict = (eOpt && eOpt.value) ? (eOpt.getAttribute('data-restriction') || 'None') : 'None';
    var eqName = (eOpt && eOpt.value) ? (eOpt.getAttribute('data-name') || 'this item') : 'this item';
    var isRestricted = restrict.toLowerCase().indexOf('faculty') !== -1;

    if (role === 'STUDENT') {
        facWrap.style.display = 'block';
        if (isRestricted) {
            facSelect.required = true;
            if (reqStar) reqStar.style.display = 'inline';
            facWrap.style.background = '#fffbeb';
            facWrap.style.borderColor = '#F5B82E';
            if (hintBadge) {
                hintBadge.textContent = 'Required for ' + eqName;
                hintBadge.style.background = '#FEF3C7';
                hintBadge.style.color = '#B45309';
                hintBadge.style.borderColor = '#F5B82E';
            }
        } else {
            facSelect.required = false;
            if (reqStar) reqStar.style.display = 'none';
            facWrap.style.background = '#f8fafc';
            facWrap.style.borderColor = '#cbd5e1';
            if (hintBadge) {
                hintBadge.textContent = 'Optional';
                hintBadge.style.background = '#f1f5f9';
                hintBadge.style.color = '#475569';
                hintBadge.style.borderColor = '#cbd5e1';
            }
        }
    } else {
        facWrap.style.display = 'none';
        facSelect.required = false;
        facSelect.value = '';
        var facInp = document.getElementById('walkinFacultySearchInput');
        if (facInp) {
            facInp.value = '';
            facInp.classList.remove('has-selection');
            facInp.setCustomValidity('');
        }
        var facMenu = document.getElementById('walkinFacultyComboMenu');
        if (facMenu) facMenu.classList.remove('open');
    }
}

var borrowCurrentPage = 1;
var borrowPageSize = 10;

function filterBorrowingList(resetPage) {
    if (resetPage !== false) {
        borrowCurrentPage = 1;
    }
    var query = (document.getElementById('borrowSearchInput') ? document.getElementById('borrowSearchInput').value : '').toLowerCase().trim();
    var status = (document.getElementById('borrowStatusSelect') ? document.getElementById('borrowStatusSelect').value : '').trim();
    var rows = Array.from(document.querySelectorAll('.borrow-row'));

    var matchedRows = rows.filter(function(row) {
        var rowSearch = row.getAttribute('data-search') || '';
        var rowStatus = row.getAttribute('data-status') || '';
        var rowType = row.getAttribute('data-type') || '';
        var matchesQuery = !query || rowSearch.indexOf(query) !== -1;
        var matchesStatus = !status || (status === 'temporary' ? rowType === 'temporary' : rowStatus === status);
        return matchesQuery && matchesStatus;
    });

    var totalMatched = matchedRows.length;
    var totalPages = Math.ceil(totalMatched / borrowPageSize) || 1;
    if (borrowCurrentPage > totalPages) {
        borrowCurrentPage = 1;
    }

    var startIndex = (borrowCurrentPage - 1) * borrowPageSize;
    var endIndex = Math.min(startIndex + borrowPageSize, totalMatched);

    rows.forEach(function(row) {
        row.style.display = 'none';
    });

    for (var i = startIndex; i < endIndex; i++) {
        matchedRows[i].style.display = '';
    }

    var noMatches = document.getElementById('borrowNoMatches');
    if (noMatches) {
        noMatches.style.display = (totalMatched === 0 && rows.length > 0) ? '' : 'none';
    }

    renderBorrowPagination(totalMatched, totalPages);
}

function renderBorrowPagination(totalMatched, totalPages) {
    var pagContainer = document.getElementById('borrowPagination');
    var infoEl = document.getElementById('borrowPaginationInfo');
    var btnContainer = document.getElementById('borrowPaginationButtons');
    if (!pagContainer || !infoEl || !btnContainer) return;

    if (totalMatched === 0) {
        pagContainer.style.display = 'none';
        return;
    }

    pagContainer.style.display = 'flex';
    infoEl.innerText = 'Page ' + borrowCurrentPage + ' of ' + totalPages;

    var prevDisabled = (borrowCurrentPage <= 1) ? 'disabled' : '';
    var nextDisabled = (borrowCurrentPage >= totalPages) ? 'disabled' : '';
    btnContainer.innerHTML =
        '<button type="button" class="bm-chev-btn" ' + prevDisabled + ' onclick="goBorrowPage(' + (borrowCurrentPage - 1) + ')" aria-label="Previous page">&lsaquo;</button>' +
        '<button type="button" class="bm-chev-btn" ' + nextDisabled + ' onclick="goBorrowPage(' + (borrowCurrentPage + 1) + ')" aria-label="Next page">&rsaquo;</button>';
}

function goBorrowPage(p) {
    borrowCurrentPage = p;
    filterBorrowingList(false);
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
            window.CEMS.toast('Failed to send reminder.', 'error', 6500);
        }
    });
    return false;
}

document.addEventListener('DOMContentLoaded', function() {
    filterBorrowingList(true);
    var inp = document.getElementById('borrowSearchInput');
    document.addEventListener('keydown', function(e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k' && inp) {
            e.preventDefault();
            inp.focus();
            inp.select();
        }
    });
});
