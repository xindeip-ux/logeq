      </div><!-- /#pageActualContent -->
    </main>
  </div><!-- /.main-area -->
</div><!-- /.app-shell -->

<div id="globalProgressBar"></div>

<script>
// ========================================================
// PAGE INITIALIZATION & SPINNER LOADER + TOP PROGRESS BAR
// ========================================================
(function() {
  var revealed = false;

  // Start top progress bar immediately when page renders
  var bar = document.getElementById('globalProgressBar');
  if (bar) {
    bar.classList.remove('done');
    bar.classList.add('active');
    bar.style.width = '45%';
  }

  function doReveal(force) {
    if (revealed && !force) return;
    revealed = true;
    var skel = document.getElementById('pageSkeletonOverlay');
    var real = document.getElementById('pageActualContent');
    if (skel) {
      skel.style.opacity = '0';
      skel.style.transition = 'opacity 0.16s ease-out';
      setTimeout(function() {
        if (skel) skel.classList.add('hidden');
        if (real) real.classList.add('ready');
      }, force ? 0 : 150);
    } else if (real) {
      real.classList.add('ready');
    }
    if (window.CEMS && typeof window.CEMS.completeProgress === 'function') {
      window.CEMS.completeProgress();
    } else if (bar) {
      bar.style.width = '100%';
      setTimeout(function() {
        bar.classList.remove('active');
        bar.classList.add('done');
      }, 220);
    }
  }

  function scheduleReveal() {
    // Hold spinner briefly (~200ms) so it is smoothly visible even on fast local XAMPP loads
    setTimeout(function() { doReveal(false); }, 200);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', scheduleReveal);
  } else {
    scheduleReveal();
  }

  // Safety fallback & bfcache Back-button restore
  setTimeout(function() { doReveal(false); }, 500);
  window.addEventListener('pageshow', function() { doReveal(true); });
})();

// Intercept all navigation link clicks for instant top progress bar + spinner feedback
document.addEventListener('click', function(e) {
  if (e.defaultPrevented) return;
  var a = e.target.closest('a');
  if (!a || !a.href) return;
  var href = a.getAttribute('href');
  if (!href || href.startsWith('#') || href.startsWith('javascript:') || href.startsWith('mailto:') || href.startsWith('tel:') || a.target === '_blank' || a.hasAttribute('download') || a.hasAttribute('data-no-loader')) return;
  if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
  
  var targetUrl = a.href.split('#')[0];
  var currentUrl = window.location.href.split('#')[0];
  if (targetUrl === currentUrl) return;

  // Immediately trigger top loading bar & spinner overlay
  if (window.CEMS && typeof window.CEMS.startProgress === 'function') {
    window.CEMS.startProgress();
  }
  var skel = document.getElementById('pageSkeletonOverlay');
  if (skel) {
    skel.classList.remove('hidden');
    skel.style.opacity = '1';
  }
});

// Auto-inject CSRF token into all POST forms and fetch() requests
(function() {
  function getCsrfTokenValue() {
    if (window.LOGEQ_CSRF_TOKEN) return window.LOGEQ_CSRF_TOKEN;
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
  }

  function injectCsrfIntoForm(form) {
    if (!form || String(form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
    var tok = getCsrfTokenValue();
    if (!tok) return;
    var existing = form.querySelector('input[name="csrf_token"]');
    if (!existing) {
      existing = document.createElement('input');
      existing.type = 'hidden';
      existing.name = 'csrf_token';
      form.appendChild(existing);
    }
    if (!existing.value) {
      existing.value = tok;
    }
  }

  function injectAllForms() {
    document.querySelectorAll('form').forEach(injectCsrfIntoForm);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', injectAllForms);
  } else {
    injectAllForms();
  }

  document.addEventListener('submit', function(e) {
    injectCsrfIntoForm(e.target);
  }, true);

  if (typeof window.fetch === 'function') {
    var origFetch = window.fetch.bind(window);
    window.fetch = function(resource, init) {
      init = init ? Object.assign({}, init) : {};
      var method = String(init.method || 'GET').toUpperCase();
      var tok = getCsrfTokenValue();
      if (method === 'POST' && tok) {
        var hdrs = new Headers(init.headers || {});
        if (!hdrs.has('X-CSRF-Token')) {
          hdrs.set('X-CSRF-Token', tok);
        }
        init.headers = hdrs;
        if (typeof FormData !== 'undefined' && init.body instanceof FormData && !init.body.has('csrf_token')) {
          init.body.append('csrf_token', tok);
        }
      }
      return origFetch(resource, init);
    };
  }
})();

// Intercept form submissions to show top progress bar & spinner during POST/SMTP processing
document.addEventListener('submit', function(e) {
  if (e.defaultPrevented) return;
  var form = e.target;
  if (!form || form.target === '_blank') return;
  if (typeof form.checkValidity === 'function' && !form.checkValidity()) return;
  if (window.CEMS && typeof window.CEMS.startProgress === 'function') {
    window.CEMS.startProgress();
  }
  var skel = document.getElementById('pageSkeletonOverlay');
  if (skel) {
    skel.classList.remove('hidden');
    skel.style.opacity = '1';
  }
});
function toggleMobileSidebar() {
  var sb = document.getElementById('sidebar');
  var ov = document.getElementById('sidebarOverlay');
  if (sb) sb.classList.toggle('open');
  if (ov) ov.classList.toggle('show');
}
function toggleDesktopSidebar() {
  var htmlEl = document.documentElement;
  htmlEl.classList.toggle('sidebar-collapsed');
  try {
    localStorage.setItem('logeq_sidebar_collapsed', htmlEl.classList.contains('sidebar-collapsed') ? '1' : '0');
  } catch (e) {}
}
function toggleSidebar() {
  if (window.innerWidth <= 900) {
    toggleMobileSidebar();
  } else {
    toggleDesktopSidebar();
  }
}

// ========================================================
// CEMS UI STATE & INTERACTION KIT (Skeletons & Spinners)
// ========================================================
window.CEMS = window.CEMS || {};

// 1. Button Loading Micro-Interaction (Prevents double submit & gives immediate visual feedback)
CEMS.setBtnLoading = function(button, stateOrText, loadingText) {
  if (!button) return;
  if (stateOrText === false) {
    CEMS.resetBtnLoading(button);
    return;
  }
  if (button.classList.contains('btn-loading')) return;
  button.classList.add('btn-loading');
  button.disabled = true;
  
  var originalHTML = button.innerHTML;
  button.setAttribute('data-original-html', originalHTML);
  
  var text = (typeof stateOrText === 'string') ? stateOrText : (loadingText || 'Processing...');
  var isDarkBtn = (
    button.classList.contains('btn-primary') ||
    button.classList.contains('btn-danger') ||
    button.classList.contains('btn-dark') ||
    button.classList.contains('prof-ed-btn-primary') ||
    button.classList.contains('set-ed-btn-primary') ||
    button.classList.contains('ov-btn-primary') ||
    button.classList.contains('rep-ed-btn-primary')
  );
  var spinnerClass = isDarkBtn ? 'spinner-light' : '';
  
  button.innerHTML = '<span class="btn-text-content">' + originalHTML + '</span>' +
                     '<span class="btn-spinner-overlay">' +
                       '<span class="spinner spinner-sm ' + spinnerClass + '"></span> ' +
                       '<span>' + text + '</span>' +
                     '</span>';
};

CEMS.resetBtnLoading = function(button) {
  if (!button) return;
  button.classList.remove('btn-loading');
  button.disabled = false;
  var originalHTML = button.getAttribute('data-original-html');
  if (originalHTML) {
    button.innerHTML = originalHTML;
  }
};

// Auto-wire all form submits with standard buttons so user never experiences frozen clicks
document.addEventListener('submit', function(e) {
  if (e.defaultPrevented) return;
  var form = e.target;
  if (!form || form.getAttribute('data-no-loading') !== null) return;
  
  var submitBtn = form.querySelector('button[type="submit"]:not([data-no-loading])');
  if (submitBtn) {
    var customText = submitBtn.getAttribute('data-loading-text') || 'Saving...';
    CEMS.setBtnLoading(submitBtn, customText);
  }
  
  // Show global top progress bar
  CEMS.startProgress();
});

// 2. Global Top Progress Bar
CEMS.startProgress = function() {
  var bar = document.getElementById('globalProgressBar');
  if (!bar) return;
  bar.classList.add('active');
  bar.style.width = '30%';
  if (window._cemsProgT1) clearTimeout(window._cemsProgT1);
  if (window._cemsProgT2) clearTimeout(window._cemsProgT2);
  window._cemsProgT1 = setTimeout(function() { if (bar.classList.contains('active')) bar.style.width = '68%'; }, 120);
  window._cemsProgT2 = setTimeout(function() { if (bar.classList.contains('active')) bar.style.width = '88%'; }, 350);
};

CEMS.completeProgress = function() {
  var bar = document.getElementById('globalProgressBar');
  if (!bar) return;
  bar.style.width = '100%';
  setTimeout(function() {
    bar.classList.remove('active');
    setTimeout(function() {
      bar.style.width = '0%';
    }, 200);
  }, 220);
};

// 3. Reusable Skeleton Screen Generators (Ready for AJAX / Table dynamic renders)
CEMS.getSkeletonTable = function(rows, cols) {
  rows = rows || 4;
  cols = cols || 5;
  var html = '<div class="skeleton-table-wrapper" style="width:100%;">';
  for (var r = 0; r < rows; r++) {
    html += '<div class="skeleton-table-row">';
    for (var c = 0; c < cols; c++) {
      var colClass = (c === 0) ? 'col-lg' : ((c === cols - 1) ? 'col-sm' : 'col');
      html += '<span class="skeleton ' + colClass + '"></span>';
    }
    html += '</div>';
  }
  html += '</div>';
  return html;
};

CEMS.getSkeletonCards = function(count) {
  count = count || 3;
  var html = '<div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(240px, 1fr)); gap:16px; width:100%;">';
  for (var i = 0; i < count; i++) {
    html += '<div class="skeleton-card">' +
              '<div class="skeleton skeleton-img"></div>' +
              '<div class="skeleton skeleton-title" style="width:70%;"></div>' +
              '<div class="skeleton skeleton-text" style="width:90%;"></div>' +
              '<div class="skeleton skeleton-text" style="width:50%;"></div>' +
              '<div style="display:flex; justify-content:space-between; margin-top:8px;">' +
                '<div class="skeleton skeleton-btn" style="width:70px; height:28px;"></div>' +
                '<div class="skeleton skeleton-btn" style="width:90px; height:28px;"></div>' +
              '</div>' +
            '</div>';
  }
  html += '</div>';
  return html;
};

// 4. LOGEQ Side Toast Notifications (Auto-dismiss in 6.5s)
CEMS.toast = function(message, type, durationMs, customTitle) {
  if (!message) return;
  type = type || 'success';
  durationMs = (typeof durationMs === 'number' && durationMs > 0) ? durationMs : 6500;

  var wrap = document.getElementById('logeqToastContainer');
  if (!wrap) {
    wrap = document.createElement('div');
    wrap.id = 'logeqToastContainer';
    wrap.className = 'logeq-toast-container';
    document.body.appendChild(wrap);
  }

  var isErr = (type === 'error' || type === 'danger');
  var isWarn = (type === 'warning');
  var iconSvg = isErr
    ? '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>'
    : (isWarn
      ? '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>'
      : '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>');

  var toast = document.createElement('div');
  toast.className = 'logeq-toast logeq-toast-' + (isErr ? 'error' : (isWarn ? 'warning' : 'success'));
  toast.setAttribute('role', 'status');

  var iconBox = document.createElement('span');
  iconBox.className = 'logeq-toast-icon';
  iconBox.innerHTML = iconSvg;

  var bodyBox = document.createElement('div');
  bodyBox.className = 'logeq-toast-body';
  var titleEl = document.createElement('div');
  titleEl.className = 'logeq-toast-title';
  titleEl.textContent = customTitle ? String(customTitle) : (isErr ? 'Action Failed' : (isWarn ? 'Notice' : 'Success'));
  var msgEl = document.createElement('div');
  msgEl.className = 'logeq-toast-msg';
  msgEl.textContent = String(message);
  bodyBox.appendChild(titleEl);
  bodyBox.appendChild(msgEl);

  var closeBtn = document.createElement('button');
  closeBtn.type = 'button';
  closeBtn.className = 'logeq-toast-close';
  closeBtn.setAttribute('aria-label', 'Dismiss notification');
  closeBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';

  var removed = false;
  function dismissToast() {
    if (removed) return;
    removed = true;
    toast.classList.remove('show');
    setTimeout(function() {
      if (toast.parentNode) toast.parentNode.removeChild(toast);
    }, 220);
  }
  closeBtn.onclick = dismissToast;

  toast.appendChild(iconBox);
  toast.appendChild(bodyBox);
  toast.appendChild(closeBtn);
  wrap.appendChild(toast);

  requestAnimationFrame(function() {
    toast.classList.add('show');
  });

  var timer = setTimeout(dismissToast, durationMs);
  toast.addEventListener('mouseenter', function() { clearTimeout(timer); });
  toast.addEventListener('mouseleave', function() { timer = setTimeout(dismissToast, 2500); });
};
</script>
<style>
  .logeq-toast-container {
    position: fixed;
    right: 20px;
    bottom: 20px;
    z-index: 99999;
    display: flex;
    flex-direction: column;
    gap: 8px;
    max-width: 360px;
    width: calc(100vw - 32px);
    pointer-events: none;
  }
  .logeq-toast {
    pointer-events: auto;
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px 13px;
    border-radius: 11px;
    background: #ffffff;
    border: 1px solid #E2E8F0;
    box-shadow: 0 14px 32px rgba(8, 12, 22, 0.14);
    transform: translateX(24px);
    opacity: 0;
    transition: transform 0.22s cubic-bezier(0.16, 1, 0.3, 1), opacity 0.22s ease;
  }
  .logeq-toast.show {
    transform: translateX(0);
    opacity: 1;
  }
  .logeq-toast-icon {
    width: 28px;
    height: 28px;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
  }
  .logeq-toast-success .logeq-toast-icon { background: #DCFCE7; color: #15803D; }
  .logeq-toast-error .logeq-toast-icon   { background: #FEE2E2; color: #B91C1C; }
  .logeq-toast-warning .logeq-toast-icon { background: #FEF3C7; color: #B45309; }
  .logeq-toast-body { flex: 1; min-width: 0; }
  .logeq-toast-title {
    font-size: 12px;
    font-weight: 700;
    color: #080C16;
    line-height: 1.2;
  }
  .logeq-toast-msg {
    font-size: 12px;
    color: #475569;
    line-height: 1.4;
    margin-top: 2px;
    word-break: break-word;
  }
  .logeq-toast-close {
    border: none;
    background: transparent;
    color: #94A3B8;
    width: 24px;
    height: 24px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
  }
  .logeq-toast-close:hover { background: #F1F5F9; color: #080C16; }
</style>
</body>
</html>
