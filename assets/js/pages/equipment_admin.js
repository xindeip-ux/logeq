function openAddEqModal() {
    document.getElementById('modalTitle').innerText = 'Add New Equipment';
    document.getElementById('action').value = 'add_equipment';
    var del = document.getElementById('deleteBtn'); if (del) del.style.display = 'none';
    document.getElementById('equipment_id').value = '';
    
    // Clear form
    document.getElementById('code').value = '';

    document.getElementById('name').value = '';
    document.getElementById('category').value = '';
    document.getElementById('description').value = '';
    document.getElementById('total_quantity').value = '1';
    document.getElementById('available_quantity').value = '1';
    document.getElementById('location').value = '';
    document.getElementById('condition_status').value = 'Good';
    document.getElementById('status').value = 'Available';
    document.getElementById('restriction').value = 'None';
    document.getElementById('image').value = '';
    
    document.getElementById('saveBtn').innerText = 'Add Equipment';
    document.getElementById('eqModal').style.display = 'flex';
}

function openEditEqModal(eq) {
    document.getElementById('modalTitle').innerText = 'Edit Equipment Details';
    document.getElementById('action').value = 'edit_equipment';
    var del = document.getElementById('deleteBtn'); if (del) del.style.display = 'inline-block';
    document.getElementById('equipment_id').value = eq.id;
    
    // Populate form
    document.getElementById('code').value = eq.code;
    document.getElementById('name').value = eq.name;
    document.getElementById('category').value = eq.category;
    document.getElementById('description').value = eq.description || '';
    document.getElementById('total_quantity').value = eq.total;
    document.getElementById('available_quantity').value = eq.available;
    document.getElementById('location').value = eq.location || '';
    document.getElementById('condition_status').value = eq.condition;
    document.getElementById('status').value = eq.status;
    document.getElementById('restriction').value = eq.restriction;
    document.getElementById('image').value = ''; // Don't prepopulate file inputs
    
    document.getElementById('saveBtn').innerText = 'Update Equipment';
    document.getElementById('eqModal').style.display = 'flex';
}

function closeEqModal() {
    document.getElementById('eqModal').style.display = 'none';
}

var adminEqCurrentPage = 1;
var adminEqPageSize = 10;

function filterAdminEquipment(resetPage) {
    if (resetPage !== false) {
        adminEqCurrentPage = 1;
    }
    var searchInput = document.getElementById('adminEqSearch');
    var catSelect = document.getElementById('adminEqCategory');
    if (!searchInput || !catSelect) return;

    var searchVal = searchInput.value.toLowerCase().trim();
    var catVal = catSelect.value;
    var rows = Array.from(document.querySelectorAll('.admin-eq-row'));

    var matchedRows = rows.filter(function(row) {
        var rowCat = row.getAttribute('data-cat') || '';
        var searchBlob = row.getAttribute('data-search') || '';
        var matchesCat = (catVal === '' || rowCat === catVal);
        var matchesSearch = (searchVal === '' || searchBlob.indexOf(searchVal) !== -1);
        return matchesCat && matchesSearch;
    });

    var totalMatched = matchedRows.length;
    var totalPages = Math.ceil(totalMatched / adminEqPageSize) || 1;
    if (adminEqCurrentPage > totalPages) {
        adminEqCurrentPage = 1;
    }

    var startIndex = (adminEqCurrentPage - 1) * adminEqPageSize;
    var endIndex = Math.min(startIndex + adminEqPageSize, totalMatched);

    rows.forEach(function(row) {
        row.style.display = 'none';
    });

    for (var i = startIndex; i < endIndex; i++) {
        matchedRows[i].style.display = '';
    }

    var emptyRow = document.getElementById('adminEqNoMatches');
    if (emptyRow) {
        emptyRow.style.display = (totalMatched === 0 && rows.length > 0) ? '' : 'none';
    }

    renderAdminEqPagination(totalMatched, totalPages);
}

function renderAdminEqPagination(totalMatched, totalPages) {
    var pagContainer = document.getElementById('adminEqPagination');
    var infoEl = document.getElementById('adminEqPaginationInfo');
    var btnContainer = document.getElementById('adminEqPaginationButtons');
    if (!pagContainer || !infoEl || !btnContainer) return;

    if (totalMatched === 0) {
        pagContainer.style.display = 'none';
        return;
    }

    pagContainer.style.display = 'flex';
    infoEl.innerText = 'Page ' + adminEqCurrentPage + ' of ' + totalPages;

    var prevDisabled = (adminEqCurrentPage <= 1) ? 'disabled aria-disabled="true"' : '';
    var nextDisabled = (adminEqCurrentPage >= totalPages) ? 'disabled aria-disabled="true"' : '';

    btnContainer.innerHTML =
        '<button type="button" class="em-pag-arrow" title="Previous page" ' + prevDisabled + ' onclick="goAdminEqPage(' + (adminEqCurrentPage - 1) + ')">' +
            '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>' +
        '</button>' +
        '<button type="button" class="em-pag-arrow" title="Next page" ' + nextDisabled + ' onclick="goAdminEqPage(' + (adminEqCurrentPage + 1) + ')">' +
            '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>' +
        '</button>';
}

function goAdminEqPage(p) {
    adminEqCurrentPage = p;
    filterAdminEquipment(false);
}

document.addEventListener('keydown', function(e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        var s = document.getElementById('adminEqSearch');
        if (s) { s.focus(); s.select(); }
    }
});

document.addEventListener('DOMContentLoaded', function() { filterAdminEquipment(true); });
