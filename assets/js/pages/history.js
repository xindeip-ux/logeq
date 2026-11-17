  var isHistEditorial = Boolean(window.isHistEditorial);
  var histCurrentPage = 1;
  var histPerPage = isHistEditorial ? 8 : 10;

  function openHistoryDetailModal(d) {
    if (!d) return;
    var modal = document.getElementById('historyDetailModal');
    if (!modal) return;

    document.getElementById('hdmCode').textContent = d.request_code || '—';
    var walkinEl = document.getElementById('hdmWalkinBadge');
    if (walkinEl) {
      walkinEl.style.display = (d.borrow_type === 'temporary') ? 'inline-block' : 'none';
    }

    var stBadge = document.getElementById('hdmStatusBadge');
    if (stBadge) {
      var st = d.status || 'Pending';
      stBadge.textContent = st;
      if (st === 'Returned') {
        stBadge.style.background = '#dcfce7';
        stBadge.style.color = '#15803d';
      } else if (st === 'Overdue' || st === 'Rejected') {
        stBadge.style.background = '#fee2e2';
        stBadge.style.color = '#b91c1c';
      } else if (st === 'Borrowed' || st === 'Approved') {
        stBadge.style.background = '#dbeafe';
        stBadge.style.color = '#1d4ed8';
      } else {
        stBadge.style.background = '#fef3c7';
        stBadge.style.color = '#b45309';
      }
    }

    document.getElementById('hdmUserName').textContent = d.user_name || '—';
    document.getElementById('hdmUserSub').textContent = (d.school_id || '—') + ' • ' + (d.user_role || 'Student');
    document.getElementById('hdmUserPhone').textContent = d.user_phone || 'No phone provided';
    document.getElementById('hdmUserEmail').textContent = d.user_email || 'No email provided';

    document.getElementById('hdmEquipmentName').textContent = (d.equipment_name || '—') + ' (x' + (d.quantity || 1) + ')';
    document.getElementById('hdmEquipmentSub').textContent = (d.eq_code || '—') + (d.released_serial ? (' • SN: ' + d.released_serial) : '');
    document.getElementById('hdmRoom').textContent = d.room_destination || '—';
    document.getElementById('hdmPurpose').textContent = d.purpose || '—';

    document.getElementById('hdmBorrowedAt').textContent = d.borrowed_at || '—';
    var retEl = document.getElementById('hdmReturnedAt');
    retEl.textContent = d.returned_at || '—';
    retEl.style.color = (d.returned_at && d.returned_at !== '—') ? '#15803d' : '#64748b';
    document.getElementById('hdmRequestedAt').textContent = d.requested_at || '—';
    document.getElementById('hdmDueAt').textContent = d.due_at || '—';

    document.getElementById('hdmCondBefore').textContent = d.condition_before || 'Good';
    var condAfterEl = document.getElementById('hdmCondAfter');
    condAfterEl.textContent = d.condition_after || '—';
    condAfterEl.style.color = (d.condition_after && d.condition_after !== 'Good') ? '#dc2626' : '#0f172a';

    var notesWrap = document.getElementById('hdmNotesWrap');
    var notesText = document.getElementById('hdmNotesText');
    var combinedNotes = [];
    if (d.damage_description) combinedNotes.push('Incident: ' + d.damage_description);
    if (d.custodian_remarks) combinedNotes.push('Remarks: ' + d.custodian_remarks);
    if (d.rejection_reason) combinedNotes.push('Reason: ' + d.rejection_reason);

    if (combinedNotes.length > 0) {
      notesWrap.style.display = 'block';
      notesText.textContent = combinedNotes.join(' | ');
    } else {
      notesWrap.style.display = 'none';
      notesText.textContent = '';
    }

    modal.style.display = 'flex';
  }

  function closeHistoryDetailModal() {
    var modal = document.getElementById('historyDetailModal');
    if (modal) modal.style.display = 'none';
  }

  window.addEventListener('click', function(e) {
    var modal = document.getElementById('historyDetailModal');
    if (e.target === modal) closeHistoryDetailModal();
  });

  window.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeHistoryDetailModal();
    if (isHistEditorial && (e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
      var s = document.getElementById('histSearchInput');
      if (s) {
        e.preventDefault();
        s.focus();
        s.select();
      }
    }
  });

  function filterHistoryTable(resetPage) {
    if (resetPage !== false) histCurrentPage = 1;
    var q = (document.getElementById('histSearchInput')?.value || '').toLowerCase().trim();
    var st = document.getElementById('histStatusSelect')?.value || '';
    var tp = document.getElementById('histTypeSelect')?.value || '';

    var rows = document.querySelectorAll('.hist-row');
    if (!rows.length) return;

    var matched = [];
    rows.forEach(function(row) {
      var rSearch = row.getAttribute('data-search') || '';
      var rStatus = row.getAttribute('data-status') || '';
      var rType = row.getAttribute('data-type') || 'standard';

      var okQ = !q || rSearch.indexOf(q) !== -1;
      var okS = !st || rStatus === st;
      var okT = !tp || rType === tp;

      if (okQ && okS && okT) {
        matched.push(row);
      } else {
        row.style.display = 'none';
      }
    });

    var noM = document.getElementById('histNoMatches');
    if (noM) noM.style.display = matched.length === 0 ? '' : 'none';

    var total = matched.length;
    var totalPages = Math.max(1, Math.ceil(total / histPerPage));
    if (histCurrentPage > totalPages) histCurrentPage = totalPages;

    var startIdx = (histCurrentPage - 1) * histPerPage;
    var endIdx = Math.min(startIdx + histPerPage, total);

    matched.forEach(function(row, idx) {
      row.style.display = (idx >= startIdx && idx < endIdx) ? '' : 'none';
    });

    if (isHistEditorial) {
      var edWrap = document.getElementById('histEdPagination');
      var edInfo = document.getElementById('histEdPaginationInfo');
      var prevB = document.getElementById('histEdPrevBtn');
      var nextB = document.getElementById('histEdNextBtn');
      if (!edWrap || !edInfo || !prevB || !nextB) return;

      if (total === 0) {
        edWrap.style.display = 'none';
        return;
      }
      edWrap.style.display = 'flex';
      edInfo.textContent = 'Page ' + histCurrentPage + ' of ' + totalPages;
      prevB.disabled = histCurrentPage <= 1;
      nextB.disabled = histCurrentPage >= totalPages;
      prevB.onclick = function() { if (histCurrentPage > 1) { histCurrentPage--; filterHistoryTable(false); } };
      nextB.onclick = function() { if (histCurrentPage < totalPages) { histCurrentPage++; filterHistoryTable(false); } };
      return;
    }

    var wrap = document.getElementById('histPagination');
    var info = document.getElementById('histPaginationInfo');
    var btns = document.getElementById('histPaginationButtons');
    if (!wrap || !info || !btns) return;

    if (total === 0) {
      wrap.style.display = 'none';
      return;
    }

    wrap.style.display = 'flex';
    info.textContent = 'Showing ' + (startIdx + 1) + ' to ' + endIdx + ' of ' + total + ' transactions';
    btns.innerHTML = '';

    var prevBtn = document.createElement('button');
    prevBtn.type = 'button';
    prevBtn.className = 'cems-page-btn';
    prevBtn.textContent = '« Prev';
    prevBtn.disabled = histCurrentPage <= 1;
    prevBtn.onclick = function() { histCurrentPage--; filterHistoryTable(false); };
    btns.appendChild(prevBtn);

    for (var p = 1; p <= totalPages; p++) {
      (function(pageNum) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'cems-page-btn' + (pageNum === histCurrentPage ? ' active' : '');
        b.textContent = pageNum;
        b.onclick = function() { histCurrentPage = pageNum; filterHistoryTable(false); };
        btns.appendChild(b);
      })(p);
    }

    var nextBtn = document.createElement('button');
    nextBtn.type = 'button';
    nextBtn.className = 'cems-page-btn';
    nextBtn.textContent = 'Next »';
    nextBtn.disabled = histCurrentPage >= totalPages;
    nextBtn.onclick = function() { histCurrentPage++; filterHistoryTable(false); };
    btns.appendChild(nextBtn);
  }

  function resetHistoryFilters() {
    document.getElementById('histSearchInput').value = '';
    document.getElementById('histStatusSelect').value = '';
    document.getElementById('histTypeSelect').value = '';
    filterHistoryTable(true);
  }

  document.addEventListener('DOMContentLoaded', function() {
    filterHistoryTable(true);
  });
