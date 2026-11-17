function togglePasswordVisibility() {
  const pwdInput = document.getElementById('password');
  const eyeOpen = document.getElementById('eyeIconOpen');
  const eyeClosed = document.getElementById('eyeIconClosed');
  if (pwdInput.type === 'password') {
    pwdInput.type = 'text';
    if (eyeOpen) eyeOpen.style.display = 'none';
    if (eyeClosed) eyeClosed.style.display = 'inline-flex';
  } else {
    pwdInput.type = 'password';
    if (eyeOpen) eyeOpen.style.display = 'inline-flex';
    if (eyeClosed) eyeClosed.style.display = 'none';
  }
}

// Page-open splash animation dismissal
(function() {
  var splash = document.getElementById('loginSplashOverlay');
  if (!splash) return;
  var hideSplash = function() {
    setTimeout(function() {
      splash.classList.add('is-hidden');
      setTimeout(function() {
        if (splash && splash.parentNode) splash.parentNode.removeChild(splash);
      }, 450);
    }, 650);
  };
  if (document.readyState === 'complete') {
    hideSplash();
  } else {
    window.addEventListener('load', hideSplash);
  }
})();

// Micro-interaction spinner on login submit (anti-double-click)
document.addEventListener('DOMContentLoaded', function() {
  const form = document.querySelector('form');
  if (form) {
    form.addEventListener('submit', function() {
      const btn = document.querySelector('.btn-continue');
      if (btn) {
        btn.disabled = true;
        btn.style.opacity = '0.9';
        btn.innerHTML = '<span class="spinner spinner-sm spinner-dark" style="margin-right:8px; border-color: rgba(8,12,22,0.3); border-top-color: #080C16;"></span> Signing In...';
      }
    });
  }
});
