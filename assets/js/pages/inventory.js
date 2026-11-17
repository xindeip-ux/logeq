let currentSelectedEq = null;

function openStockModal(eq) {
  currentSelectedEq = eq;
  document.getElementById('stockEqId').value = eq.id;
  document.getElementById('stockItemName').innerText = eq.name + ' (' + eq.code + ')';
  document.getElementById('adjustQty').value = 1;
  document.getElementById('stockNotes').value = '';
  var rIn = document.querySelector('input[name="adjustment_type"][value="stock_in"]');
  if (rIn) rIn.checked = true;
  toggleStockNotice('in');
  document.getElementById('stockModal').style.display = 'flex';
}

function closeStockModal() {
  document.getElementById('stockModal').style.display = 'none';
}

function toggleStockNotice(type) {
  if (!currentSelectedEq) return;
  var info = document.getElementById('stockCurrentInfo');
  var cardIn = document.getElementById('stockInCard');
  var cardOut = document.getElementById('stockOutCard');
  if (type === 'out') {
    info.innerHTML = '<span style="color:#b91c1c; font-weight:600;">Maximum stock out: ' + currentSelectedEq.available_quantity + ' available units</span>';
    if (cardOut) { cardOut.style.borderColor = '#dc2626'; cardOut.style.background = '#fef2f2'; }
    if (cardIn) { cardIn.style.borderColor = '#cbd5e1'; cardIn.style.background = '#f8fafc'; }
  } else {
    info.innerText = 'Current Inventory: Total ' + currentSelectedEq.total_quantity + ' units | Available: ' + currentSelectedEq.available_quantity + ' units';
    if (cardIn) { cardIn.style.borderColor = '#16a34a'; cardIn.style.background = '#f0fdf4'; }
    if (cardOut) { cardOut.style.borderColor = '#cbd5e1'; cardOut.style.background = '#f8fafc'; }
  }
}

function resetInvFilters() {
  var s = document.getElementById('invSearchInput');
  var c = document.getElementById('invCatSelect');
  var st = document.getElementById('invStockSelect');
  if (s) s.value = '';
  if (c) c.value = '';
  if (st) st.value = '';
  filterInventoryList(true);
}

function openConditionModal(eq) {
  document.getElementById('condEqId').value = eq.id;
  document.getElementById('conditionItemName').innerText = eq.name + ' (' + eq.code + ')';
  document.getElementById('condStatus').value = eq.condition_status || 'Good';
  document.getElementById('opStatus').value = eq.status || 'Available';
  document.getElementById('condLocation').value = eq.location || '';
  document.getElementById('condNotes').value = '';
  document.getElementById('conditionModal').style.display = 'flex';
}

function closeConditionModal() {
  document.getElementById('conditionModal').style.display = 'none';
}

function openLogsModal() {
  document.getElementById('logsModal').style.display = 'flex';
}

function closeLogsModal() {
  document.getElementById('logsModal').style.display = 'none';
}

var invCurrentPage = 1;
var invPageSize = 10;

function filterInventoryList(resetPage) {
  if (resetPage !== false) invCurrentPage = 1;
  var query = (document.getElementById('invSearchInput') ? document.getElementById('invSearchInput').value : '').toLowerCase().trim();
  var cat = (document.getElementById('invCatSelect') ? document.getElementById('invCatSelect').value : '').toLowerCase().trim();
  var stock = (document.getElementById('invStockSelect') ? document.getElementById('invStockSelect').value : '').trim();
  var rows = Array.from(document.querySelectorAll('.inv-row'));

  var matchedRows = rows.filter(function(row) {
    var rowSearch = row.getAttribute('data-search') || '';
    var rowCat = row.getAttribute('data-cat') || '';
    var rowStock = row.getAttribute('data-stock') || '';
    var rowMaint = row.getAttribute('data-maint') || '0';

    var matchesQuery = !query || rowSearch.indexOf(query) !== -1;
    var matchesCat = !cat || rowCat === cat;
    var matchesStock = true;
    if (stock === 'in_stock') matchesStock = (rowStock === 'in_stock' && rowMaint !== '1');
    else if (stock === 'low_stock') matchesStock = (rowStock === 'low_stock');
    else if (stock === 'out_of_stock') matchesStock = (rowStock === 'out_of_stock');
    else if (stock === 'maintenance') matchesStock = (rowMaint === '1');

    return matchesQuery && matchesCat && matchesStock;
  });

  var totalMatched = matchedRows.length;
  var totalPages = Math.ceil(totalMatched / invPageSize) || 1;
  if (invCurrentPage > totalPages) invCurrentPage = 1;

  var startIndex = (invCurrentPage - 1) * invPageSize;
  var endIndex = Math.min(startIndex + invPageSize, totalMatched);

  rows.forEach(function(row) { row.style.display = 'none'; });
  for (var i = startIndex; i < endIndex; i++) matchedRows[i].style.display = '';

  var noMatchesRow = document.getElementById('invNoMatches');
  if (noMatchesRow) noMatchesRow.style.display = (totalMatched === 0 && rows.length > 0) ? '' : 'none';

  renderInvPagination(totalMatched, totalPages);
}

function renderInvPagination(totalMatched, totalPages) {
  var pagContainer = document.getElementById('invPagination');
  var infoEl = document.getElementById('invPaginationInfo');
  var btnContainer = document.getElementById('invPaginationButtons');
  if (!pagContainer || !infoEl || !btnContainer) return;

  if (totalMatched === 0) {
    pagContainer.style.display = 'none';
    return;
  }

  pagContainer.style.display = 'flex';
  var startNum = (invCurrentPage - 1) * invPageSize + 1;
  var endNum = Math.min(invCurrentPage * invPageSize, totalMatched);
  infoEl.innerText = 'Showing ' + startNum + ' to ' + endNum + ' of ' + totalMatched + ' equipment items';

  if (totalPages <= 1) {
    btnContainer.innerHTML = '';
    return;
  }

  var html = '<button type="button" class="cems-page-btn" ' + (invCurrentPage === 1 ? 'disabled' : '') + ' onclick="goInvPage(' + (invCurrentPage - 1) + ')">&laquo; Prev</button>';
  for (var p = 1; p <= totalPages; p++) {
    if (p === 1 || p === totalPages || (p >= invCurrentPage - 2 && p <= invCurrentPage + 2)) {
      html += '<button type="button" class="cems-page-btn' + (p === invCurrentPage ? ' active' : '') + '" onclick="goInvPage(' + p + ')">' + p + '</button>';
    } else if (p === invCurrentPage - 3 || p === invCurrentPage + 3) {
      html += '<span class="cems-page-ellipsis">...</span>';
    }
  }
  html += '<button type="button" class="cems-page-btn" ' + (invCurrentPage === totalPages ? 'disabled' : '') + ' onclick="goInvPage(' + (invCurrentPage + 1) + ')">Next &raquo;</button>';
  btnContainer.innerHTML = html;
}

function goInvPage(p) {
  invCurrentPage = p;
  filterInventoryList(false);
}

document.addEventListener('DOMContentLoaded', function() {
  filterInventoryList(true);
  var inp = document.getElementById('invSearchInput');
  document.addEventListener('keydown', function(e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k' && inp) {
      e.preventDefault();
      inp.focus();
      inp.select();
    }
  });
});
