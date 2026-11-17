function openAddUserModal() {
    const modal = document.getElementById('addUserModal');
    modal.style.display = 'flex';
}
function closeAddUserModal() {
    const modal = document.getElementById('addUserModal');
    modal.style.display = 'none';
}
function toggleModalFields(role) {
    const fields = document.getElementById('modal-academic-fields');
    const yearSec = document.getElementById('modal-year-section-wrap');
    if (role === 'student') {
        fields.style.display = 'block';
        if (yearSec) yearSec.style.display = 'flex';
    } else if (role === 'faculty') {
        fields.style.display = 'block';
        if (yearSec) yearSec.style.display = 'none';
        document.getElementById('year_level').value = '';
        document.getElementById('section').value = '';
    } else {
        fields.style.display = 'none';
        document.getElementById('department').value = '';
        document.getElementById('year_level').value = '';
        document.getElementById('section').value = '';
    }
}
// Ensure we hide fields if not student/faculty initially
toggleModalFields(document.getElementById('role').value);
function sanitizeLocalPhoneInput(el) {
    if (!el) return;
    let digits = (el.value || '').replace(/\D+/g, '');
    if (digits.startsWith('639') && digits.length >= 12) {
        digits = digits.substring(2);
    } else if (digits.startsWith('09') && digits.length >= 11) {
        digits = digits.substring(1);
    } else if (digits.startsWith('0')) {
        digits = digits.replace(/^0+/, '');
    }
    el.value = digits.substring(0, 10);
}
function openEditUserModal(user) {
    let year = user.year_level || '';
    let sec = user.section || '';
    if (sec && sec.includes(' - ')) {
        const parts = sec.split(' - ');
        if (!year) year = parts[0].trim();
        sec = parts[1].trim();
    }
    document.getElementById('edit_user_id').value = user.id;
    document.getElementById('edit_school_id').value = user.school_id;
    document.getElementById('edit_name').value = user.full_name || user.name;
    document.getElementById('edit_email').value = user.email;
    let rawPhone = (user.phone && user.phone !== 'N/A') ? user.phone : '';
    let digits = rawPhone.replace(/\D+/g, '');
    if (digits.startsWith('639') && digits.length >= 12) {
        digits = digits.substring(2);
    } else if (digits.startsWith('09') && digits.length >= 11) {
        digits = digits.substring(1);
    }
    document.getElementById('edit_phone').value = digits.substring(0, 10);
    document.getElementById('edit_role').value = user.role;
    document.getElementById('edit_department').value = user.department || '';
    document.getElementById('edit_year_level').value = year;
    document.getElementById('edit_section').value = sec;
    toggleEditModalFields(user.role);
    document.getElementById('editUserModal').style.display = 'flex';
}
function closeEditUserModal() {
    document.getElementById('editUserModal').style.display = 'none';
}
function toggleEditModalFields(role) {
    const fields = document.getElementById('edit-modal-academic-fields');
    const yearSec = document.getElementById('edit-modal-year-section-wrap');
    if (role === 'student') {
        fields.style.display = 'block';
        if (yearSec) yearSec.style.display = 'flex';
    } else if (role === 'faculty') {
        fields.style.display = 'block';
        if (yearSec) yearSec.style.display = 'none';
        document.getElementById('edit_year_level').value = '';
        document.getElementById('edit_section').value = '';
    } else {
        fields.style.display = 'none';
        document.getElementById('edit_department').value = '';
        document.getElementById('edit_year_level').value = '';
        document.getElementById('edit_section').value = '';
    }
}

var userCurrentPage = 1;
var userPageSize = 10;

function filterUsersList(resetPage) {
    if (resetPage !== false) {
        userCurrentPage = 1;
    }
    var query = (document.getElementById('userSearchInput') ? document.getElementById('userSearchInput').value : '').toLowerCase().trim();
    var role = (document.getElementById('userRoleSelect') ? document.getElementById('userRoleSelect').value : '').toLowerCase().trim();
    var rows = Array.from(document.querySelectorAll('.user-row'));

    var matchedRows = rows.filter(function(row) {
        var rowSearch = row.getAttribute('data-search') || '';
        var rowRole = row.getAttribute('data-role') || '';
        var matchesQuery = !query || rowSearch.indexOf(query) !== -1;
        var matchesRole = !role || rowRole === role;
        return matchesQuery && matchesRole;
    });

    var totalMatched = matchedRows.length;
    var totalPages = Math.ceil(totalMatched / userPageSize) || 1;
    if (userCurrentPage > totalPages) {
        userCurrentPage = 1;
    }

    var startIndex = (userCurrentPage - 1) * userPageSize;
    var endIndex = Math.min(startIndex + userPageSize, totalMatched);

    rows.forEach(function(row) {
        row.style.display = 'none';
    });

    for (var i = startIndex; i < endIndex; i++) {
        matchedRows[i].style.display = '';
    }

    var noMatches = document.getElementById('userNoMatches');
    if (noMatches) {
        noMatches.style.display = (totalMatched === 0 && rows.length > 0) ? '' : 'none';
    }

    renderUserPagination(totalMatched, totalPages);
}

function renderUserPagination(totalMatched, totalPages) {
    var pagContainer = document.getElementById('userPagination');
    var infoEl = document.getElementById('userPaginationInfo');
    var btnContainer = document.getElementById('userPaginationButtons');
    if (!pagContainer || !infoEl || !btnContainer) return;

    if (totalMatched === 0) {
        pagContainer.style.display = 'none';
        return;
    }

    pagContainer.style.display = 'flex';
    infoEl.innerText = 'Page ' + userCurrentPage + ' of ' + totalPages;

    var prevDisabled = (userCurrentPage <= 1) ? 'disabled aria-disabled="true"' : '';
    var nextDisabled = (userCurrentPage >= totalPages) ? 'disabled aria-disabled="true"' : '';

    btnContainer.innerHTML =
        '<button type="button" class="um-pag-arrow" title="Previous page" ' + prevDisabled + ' onclick="goUserPage(' + (userCurrentPage - 1) + ')">' +
            '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>' +
        '</button>' +
        '<button type="button" class="um-pag-arrow" title="Next page" ' + nextDisabled + ' onclick="goUserPage(' + (userCurrentPage + 1) + ')">' +
            '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>' +
        '</button>';
}

function goUserPage(p) {
    userCurrentPage = p;
    filterUsersList(false);
}

document.addEventListener('keydown', function(e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        var s = document.getElementById('userSearchInput');
        if (s) { s.focus(); s.select(); }
    }
});

document.addEventListener('DOMContentLoaded', function() { filterUsersList(true); });
