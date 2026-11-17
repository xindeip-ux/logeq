function renderAvatarHtml(photoUrl, initial, altText) {
  if (photoUrl) {
    var img = document.createElement('img');
    img.src = photoUrl;
    img.alt = altText || 'Profile Photo';
    img.style.width = '100%';
    img.style.height = '100%';
    img.style.objectFit = 'cover';
    img.style.display = 'block';
    return img;
  }
  var sp = document.createElement('span');
  sp.textContent = initial || 'U';
  return sp;
}

function updateAvatarDom(photoUrl, initial, name) {
  var cardAv = document.getElementById('profEdAvatarDisplay');
  if (cardAv) {
    cardAv.innerHTML = '';
    cardAv.appendChild(renderAvatarHtml(photoUrl, initial, name));
  }
  var modalAv = document.getElementById('photoModalPreview');
  if (modalAv) {
    modalAv.innerHTML = '';
    modalAv.appendChild(renderAvatarHtml(photoUrl, initial, name));
  }
  var chipAv = document.querySelector('.topbar .user-chip .avatar');
  if (chipAv) {
    chipAv.innerHTML = '';
    if (photoUrl) {
      chipAv.appendChild(renderAvatarHtml(photoUrl, initial, name));
    } else {
      chipAv.textContent = initial || 'U';
    }
  }
}

function togglePhotoEdit(forceState) {
  var modal = document.getElementById('photoUploadModal');
  var btn = document.getElementById('togglePhotoEditBtn');
  if (!modal) return;
  var isOpen = (typeof forceState === 'boolean') ? forceState : (modal.style.display === 'none' || modal.style.display === '');
  modal.style.display = isOpen ? 'flex' : 'none';
  if (btn) btn.classList.toggle('active', isOpen);
}

function cancelPhotoEdit() {
  var form = document.getElementById('profilePhotoForm');
  if (form) form.reset();
  updateAvatarDom(initialPhotoUrl, initialUserInitial, initialUserName);
  togglePhotoEdit(false);
}

function previewSelectedPhoto(input) {
  if (!input || !input.files || !input.files[0]) return;
  var file = input.files[0];
  if (!/^image\/(jpeg|png|webp|gif)$/i.test(file.type)) {
    if (window.CEMS && typeof CEMS.toast === 'function') {
      CEMS.toast('Please choose a valid JPG, PNG, WEBP, or GIF image.', 'error');
    }
    input.value = '';
    return;
  }
  var reader = new FileReader();
  reader.onload = function(ev) {
    if (ev.target && ev.target.result) {
      var cardAv = document.getElementById('profEdAvatarDisplay');
      if (cardAv) {
        cardAv.innerHTML = '';
        cardAv.appendChild(renderAvatarHtml(ev.target.result, initialUserInitial, initialUserName));
      }
      var modalAv = document.getElementById('photoModalPreview');
      if (modalAv) {
        modalAv.innerHTML = '';
        modalAv.appendChild(renderAvatarHtml(ev.target.result, initialUserInitial, initialUserName));
      }
    }
  };
  reader.readAsDataURL(file);
}

function compressProfileImageFile(file, callback) {
  if (!file || file.type === 'image/gif' || typeof HTMLCanvasElement === 'undefined') {
    callback(file, file ? file.name : 'profile.jpg');
    return;
  }

  var reader = new FileReader();
  reader.onerror = function() { callback(file, file.name); };
  reader.onload = function(ev) {
    var img = new Image();
    img.onerror = function() { callback(file, file.name); };
    img.onload = function() {
      var maxDim = 600;
      var w = img.naturalWidth || img.width;
      var h = img.naturalHeight || img.height;
      if (!w || !h) {
        callback(file, file.name);
        return;
      }
      if (w > maxDim || h > maxDim) {
        var scale = Math.min(maxDim / w, maxDim / h);
        w = Math.max(1, Math.round(w * scale));
        h = Math.max(1, Math.round(h * scale));
      }
      var canvas = document.createElement('canvas');
      canvas.width = w;
      canvas.height = h;
      var ctx = canvas.getContext('2d');
      if (!ctx) {
        callback(file, file.name);
        return;
      }
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, w, h);
      ctx.drawImage(img, 0, 0, w, h);
      canvas.toBlob(function(blob) {
        if (!blob) {
          callback(file, file.name);
          return;
        }
        callback(blob, 'profile.jpg');
      }, 'image/jpeg', 0.9);
    };
    img.src = ev.target.result;
  };
  reader.readAsDataURL(file);
}

function submitPhotoAjax(e) {
  if (e) e.preventDefault();
  var fileInput = document.getElementById('prof_photo_file');
  var btn = document.getElementById('savePhotoBtn');
  if (!fileInput || !fileInput.files || !fileInput.files[0]) {
    if (window.CEMS && typeof CEMS.toast === 'function') {
      CEMS.toast('Please select an image file first.', 'warning');
    }
    return false;
  }

  if (window.CEMS && typeof CEMS.setBtnLoading === 'function') {
    CEMS.setBtnLoading(btn, true, 'Uploading...');
  } else if (btn) {
    btn.disabled = true;
  }

  compressProfileImageFile(fileInput.files[0], function(uploadBlob, uploadName) {
    var fd = new FormData();
    fd.set('action', 'upload_photo');
    fd.set('ajax', '1');
    fd.append('profile_photo', uploadBlob, uploadName || 'profile.jpg');

    fetch('profile.php', {
      method: 'POST',
      body: fd,
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function(res) { return res.json(); })
    .then(function(json) {
      if (json && json.success) {
        initialPhotoUrl = json.photo_url || '';
        initialUserInitial = json.initial || initialUserInitial;
        updateAvatarDom(initialPhotoUrl, initialUserInitial, initialUserName);
        var rmBtn = document.getElementById('removePhotoBtn');
        if (rmBtn) rmBtn.style.display = initialPhotoUrl ? 'inline-flex' : 'none';
        var form = document.getElementById('profilePhotoForm');
        if (form) form.reset();
        togglePhotoEdit(false);
        if (window.CEMS && typeof CEMS.toast === 'function') {
          CEMS.toast(json.message || 'Profile photo updated.', 'success');
        }
      } else {
        updateAvatarDom(initialPhotoUrl, initialUserInitial, initialUserName);
        if (window.CEMS && typeof CEMS.toast === 'function') {
          CEMS.toast((json && json.message) || 'Failed to upload profile photo.', 'error');
        }
      }
    })
    .catch(function() {
      updateAvatarDom(initialPhotoUrl, initialUserInitial, initialUserName);
      if (window.CEMS && typeof CEMS.toast === 'function') {
        CEMS.toast('Network error while uploading photo.', 'error');
      }
    })
    .finally(function() {
      if (window.CEMS && typeof CEMS.setBtnLoading === 'function') {
        CEMS.setBtnLoading(btn, false);
      } else if (btn) {
        btn.disabled = false;
      }
    });
  });

  return false;
}

function removePhotoAjax() {
  var rmBtn = document.getElementById('removePhotoBtn');
  if (rmBtn) rmBtn.disabled = true;

  var fd = new FormData();
  fd.set('action', 'remove_photo');
  fd.set('ajax', '1');

  fetch('profile.php', {
    method: 'POST',
    body: fd,
    headers: { 'X-Requested-With': 'XMLHttpRequest' }
  })
  .then(function(res) { return res.json(); })
  .then(function(json) {
    if (json && json.success) {
      initialPhotoUrl = '';
      initialUserInitial = json.initial || initialUserInitial;
      updateAvatarDom('', initialUserInitial, initialUserName);
      if (rmBtn) rmBtn.style.display = 'none';
      var form = document.getElementById('profilePhotoForm');
      if (form) form.reset();
      togglePhotoEdit(false);
      if (window.CEMS && typeof CEMS.toast === 'function') {
        CEMS.toast(json.message || 'Profile photo removed.', 'success');
      }
    } else {
      if (window.CEMS && typeof CEMS.toast === 'function') {
        CEMS.toast((json && json.message) || 'Failed to remove photo.', 'error');
      }
    }
  })
  .catch(function() {
    if (window.CEMS && typeof CEMS.toast === 'function') {
      CEMS.toast('Network error while removing photo.', 'error');
    }
  })
  .finally(function() {
    if (rmBtn) rmBtn.disabled = false;
  });
}

function togglePersonalEdit(forceState) {
  var viewGrid = document.getElementById('personalViewGrid');
  var form = document.getElementById('profileContactForm');
  var btn = document.getElementById('togglePersonalEditBtn');
  if (!viewGrid || !form) return;

  var isEditing = (typeof forceState === 'boolean') ? forceState : (form.style.display === 'none');
  viewGrid.style.display = isEditing ? 'none' : 'grid';
  form.style.display = isEditing ? 'block' : 'none';
  if (btn) btn.classList.toggle('active', isEditing);
  if (isEditing) {
    var nameInp = document.getElementById('prof_full_name');
    if (nameInp) nameInp.focus();
  }
}

function toggleSecurityEdit(forceState) {
  var viewGrid = document.getElementById('securityViewGrid');
  var form = document.getElementById('profilePasswordForm');
  var btn = document.getElementById('toggleSecurityEditBtn');
  if (!viewGrid || !form) return;

  var isEditing = (typeof forceState === 'boolean') ? forceState : (form.style.display === 'none');
  viewGrid.style.display = isEditing ? 'none' : 'grid';
  form.style.display = isEditing ? 'block' : 'none';
  if (btn) btn.classList.toggle('active', isEditing);
  if (isEditing) {
    var curInp = document.getElementById('pw_current');
    if (curInp) curInp.focus();
  }
}

function toggleProfPw(inputId, btn) {
  var inp = document.getElementById(inputId);
  if (!inp || !btn) return;
  var isPw = (inp.type === 'password');
  inp.type = isPw ? 'text' : 'password';
  var eyeOpen = btn.querySelector('.pw-eye-open');
  var eyeClosed = btn.querySelector('.pw-eye-closed');
  if (eyeOpen) eyeOpen.style.display = isPw ? 'none' : 'inline-flex';
  if (eyeClosed) eyeClosed.style.display = isPw ? 'inline-flex' : 'none';
}

function submitProfileAjax(e) {
  if (e) e.preventDefault();
  var form = document.getElementById('profileContactForm');
  var btn = document.getElementById('saveProfileBtn');
  if (!form || !btn) return true;

  if (window.CEMS && typeof CEMS.setBtnLoading === 'function') {
    CEMS.setBtnLoading(btn, true, 'Saving...');
  } else {
    btn.disabled = true;
  }

  var fd = new FormData(form);
  fd.set('action', 'update_profile');
  fd.set('ajax', '1');

  fetch('profile.php', {
    method: 'POST',
    body: fd,
    headers: { 'X-Requested-With': 'XMLHttpRequest' }
  })
  .then(function(res) { return res.json(); })
  .then(function(json) {
    if (json && json.success) {
      if (json.profile) {
        initialUserName = json.profile.full_name || initialUserName;
        initialUserInitial = json.profile.initial || initialUserInitial;
        if (!initialPhotoUrl) {
          updateAvatarDom('', initialUserInitial, initialUserName);
        }

        var sumName = document.getElementById('profEdSumName');
        var sumLoc = document.getElementById('profEdSumLoc');
        var vName = document.getElementById('view_full_name');
        var vEmail = document.getElementById('view_email');
        var vPhone = document.getElementById('view_phone');
        var vDept = document.getElementById('view_department');

        if (sumName && json.profile.full_name) sumName.textContent = json.profile.full_name;
        if (sumLoc) {
          var dText = (json.profile.department && json.profile.department !== '—') ? json.profile.department : fallbackOfficeUnit;
          sumLoc.textContent = dText + ' \u2022 ' + campusDisplayName;
        }
        if (vName && json.profile.full_name) vName.textContent = json.profile.full_name;
        if (vEmail && json.profile.email) vEmail.textContent = json.profile.email;
        if (vPhone && json.profile.phone) vPhone.textContent = json.profile.phone;
        if (vDept && json.profile.department) vDept.textContent = json.profile.department;

        var chipName = document.querySelector('.topbar .user-chip .meta .name');
        var chipSub = document.querySelector('.topbar .user-chip .meta .sub');
        if (chipName && json.profile.full_name) chipName.textContent = json.profile.full_name;
        if (chipSub && json.profile.email) chipSub.textContent = json.profile.email;
      }
      togglePersonalEdit(false);
      if (window.CEMS && typeof CEMS.toast === 'function') {
        CEMS.toast(json.message || 'Profile updated successfully.', 'success');
      }
    } else {
      if (window.CEMS && typeof CEMS.toast === 'function') {
        CEMS.toast((json && json.message) || 'Failed to update profile.', 'error');
      }
    }
  })
  .catch(function() {
    if (window.CEMS && typeof CEMS.toast === 'function') {
      CEMS.toast('Network error while saving profile.', 'error');
    }
  })
  .finally(function() {
    if (window.CEMS && typeof CEMS.setBtnLoading === 'function') {
      CEMS.setBtnLoading(btn, false);
    } else {
      btn.disabled = false;
    }
  });

  return false;
}

function submitPasswordAjax(e) {
  if (e) e.preventDefault();
  var form = document.getElementById('profilePasswordForm');
  var btn = document.getElementById('savePasswordBtn');
  if (!form || !btn) return true;

  var p1 = document.getElementById('pw_new') ? document.getElementById('pw_new').value : '';
  var p2 = document.getElementById('pw_confirm') ? document.getElementById('pw_confirm').value : '';
  if (p1 !== p2) {
    if (window.CEMS && typeof CEMS.toast === 'function') {
      CEMS.toast('New password and confirmation do not match.', 'error');
    }
    return false;
  }

  if (window.CEMS && typeof CEMS.setBtnLoading === 'function') {
    CEMS.setBtnLoading(btn, true, 'Updating...');
  } else {
    btn.disabled = true;
  }

  var fd = new FormData(form);
  fd.set('action', 'change_password');
  fd.set('ajax', '1');

  fetch('profile.php', {
    method: 'POST',
    body: fd,
    headers: { 'X-Requested-With': 'XMLHttpRequest' }
  })
  .then(function(res) { return res.json(); })
  .then(function(json) {
    if (json && json.success) {
      form.reset();
      toggleSecurityEdit(false);
      if (window.CEMS && typeof CEMS.toast === 'function') {
        CEMS.toast(json.message || 'Password changed successfully.', 'success');
      }
    } else {
      if (window.CEMS && typeof CEMS.toast === 'function') {
        CEMS.toast((json && json.message) || 'Failed to update password.', 'error');
      }
    }
  })
  .catch(function() {
    if (window.CEMS && typeof CEMS.toast === 'function') {
      CEMS.toast('Network error while updating password.', 'error');
    }
  })
  .finally(function() {
    if (window.CEMS && typeof CEMS.setBtnLoading === 'function') {
      CEMS.setBtnLoading(btn, false);
    } else {
      btn.disabled = false;
    }
  });

  return false;
}
