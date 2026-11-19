<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/functions.php';

$user = currentUser();
$pdoHeader = getDBConnection();
if ($pdoHeader && !empty($user['id'])) {
    try {
        ensureUserProfileSchema($pdoHeader);
        $liveUStmt = $pdoHeader->prepare("SELECT id, school_id, full_name, email, phone, role, department, year_level, section, status, profile_photo FROM users WHERE id = ? LIMIT 1");
        $liveUStmt->execute([(int)$user['id']]);
        $liveUser = $liveUStmt->fetch();
        if ($liveUser) {
            $_SESSION['user']['name']          = $liveUser['full_name'];
            $_SESSION['user']['full_name']     = $liveUser['full_name'];
            $_SESSION['user']['school_id']     = $liveUser['school_id'];
            $_SESSION['user']['email']         = $liveUser['email'];
            $_SESSION['user']['phone']         = $liveUser['phone'] ?? '';
            $_SESSION['user']['role']          = $liveUser['role'];
            $_SESSION['user']['department']    = $liveUser['department'] ?? '';
            $_SESSION['user']['year_level']    = $liveUser['year_level'] ?? '';
            $_SESSION['user']['section']       = $liveUser['section'] ?? '';
            $_SESSION['user']['status']        = $liveUser['status'];
            $_SESSION['user']['profile_photo'] = $liveUser['profile_photo'] ?? '';
            $user = $_SESSION['user'];
        }
    } catch (Exception $e) {}
}
$role = $user['role'];

if ($pdoHeader) {
    $lastGlobalSyncFile = __DIR__ . '/../logs/last_overdue_sync.txt';
    $lastGlobalSync = is_file($lastGlobalSyncFile) ? (int)@file_get_contents($lastGlobalSyncFile) : 0;
    $lastSessionSync = (int)($_SESSION['last_overdue_sync'] ?? 0);
    if (time() - max($lastGlobalSync, $lastSessionSync) > 60) {
        syncOverdueStatuses($pdoHeader);
        syncDueNotifications($pdoHeader);
        $nowSync = time();
        $_SESSION['last_overdue_sync'] = $nowSync;
        if (!is_dir(__DIR__ . '/../logs')) {
            @mkdir(__DIR__ . '/../logs', 0755, true);
        }
        @file_put_contents($lastGlobalSyncFile, (string)$nowSync, LOCK_EX);
    }
}

$activeTab = isset($activeTab) ? $activeTab : 'dashboard';
$nav = navItems($role);
$isEditorial = !empty($useEditorialShell);

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(getCsrfToken()) ?>">
  <title><?= e(APP_NAME) ?> | <?= e(CAMPUS_NAME) ?></title>
  <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/img/favicon.png?v=<?= filemtime(__DIR__ . '/../assets/img/favicon.png') ?>">
  <link rel="apple-touch-icon" href="<?= BASE_URL ?>assets/img/favicon.png?v=<?= filemtime(__DIR__ . '/../assets/img/favicon.png') ?>">
  <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
  <script>
    window.LOGEQ_CSRF_TOKEN = <?= json_encode(getCsrfToken()) ?>;
    (function() {
      try {
        var collapsed = localStorage.getItem('logeq_sidebar_collapsed');
        if (collapsed === null) {
          collapsed = localStorage.getItem('equora_sidebar_collapsed');
        }
        if (collapsed === '1') {
          document.documentElement.classList.add('sidebar-collapsed');
        }
      } catch (e) {}
    })();
  </script>
<?php if ($isEditorial): ?>
  <style>
    /* Scoped Ovalent-layout editorial shell preserving LOGEQ Navy & Gold palette */
    body.logeq-editorial {
      --sidebar-w: 226px;
      --topbar-h: 50px;
      font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
      background: #F4F6F9;
      overflow-x: clip;
    }
    body.logeq-editorial button,
    body.logeq-editorial input,
    body.logeq-editorial select,
    body.logeq-editorial textarea {
      font-family: inherit;
    }
    body.logeq-editorial .sidebar {
      width: var(--sidebar-w);
      background: linear-gradient(180deg, #080C16 0%, #0F1E36 100%);
      border-right: 1px solid rgba(255, 255, 255, 0.08);
      padding: 10px 10px 10px;
      display: flex;
      flex-direction: column;
    }
    body.logeq-editorial .sidebar-brand {
      min-height: 44px;
      padding: 2px 4px 10px;
      margin-bottom: 4px;
      background: transparent;
      border-bottom: 1px solid rgba(255, 255, 255, 0.07);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 6px;
    }
    body.logeq-editorial .sidebar-brand .cems-logo {
      gap: 8px;
    }
    body.logeq-editorial .sidebar-brand .cems-logo .emblem {
      width: 26px !important;
      height: 26px !important;
      min-width: 26px !important;
      border-radius: 7px !important;
      padding: 2.5px !important;
    }
    body.logeq-editorial .sidebar-brand .cems-logo .wordmark .title {
      font-size: 14px !important;
      letter-spacing: 0.02em;
      line-height: 1.1;
    }
    body.logeq-editorial .ed-collapse-btn {
      width: 26px;
      height: 26px;
      border-radius: 6px;
      border: 1px solid transparent;
      background: transparent;
      color: rgba(226, 232, 240, 0.7);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      flex-shrink: 0;
      transition: background 0.15s ease, color 0.15s ease;
    }
    body.logeq-editorial .ed-collapse-btn:hover {
      background: rgba(255, 255, 255, 0.08);
      color: #ffffff;
    }
    body.logeq-editorial .sidebar-nav {
      margin-top: 4px !important;
      padding: 0;
      gap: 2px;
      flex: 1;
      overflow-y: auto;
      scrollbar-width: none;
    }
    body.logeq-editorial .sidebar-nav::-webkit-scrollbar { display: none; }
    body.logeq-editorial .ed-nav-divider {
      height: 1px;
      background: rgba(255, 255, 255, 0.08);
      margin: 7px 6px;
    }
    body.logeq-editorial .sidebar-nav .nav-link,
    body.logeq-editorial .ed-footer-links .nav-link {
      padding: 7px 10px;
      margin-bottom: 0;
      border-radius: 8px;
      font-size: 12.5px;
      font-weight: 500;
      color: rgba(226, 232, 240, 0.78);
      border: 1px solid transparent;
      display: flex;
      align-items: center;
      justify-content: space-between;
      text-decoration: none;
      transition: background 0.15s ease, color 0.15s ease, border-color 0.15s ease;
    }
    body.logeq-editorial .sidebar-nav .nav-link:hover,
    body.logeq-editorial .ed-footer-links .nav-link:hover {
      background: rgba(255, 255, 255, 0.06);
      color: #ffffff;
    }
    body.logeq-editorial .sidebar-nav .nav-link.active,
    body.logeq-editorial .ed-footer-links .nav-link.active {
      background: rgba(245, 184, 46, 0.14);
      border-color: rgba(245, 184, 46, 0.28);
      color: #ffffff;
      font-weight: 600;
    }
    body.logeq-editorial .sidebar-nav .nav-link.active .nav-icon,
    body.logeq-editorial .ed-footer-links .nav-link.active .nav-icon {
      color: #F5B82E;
    }
    body.logeq-editorial .nav-icon svg {
      width: 15px;
      height: 15px;
    }
    body.logeq-editorial .nav-badge {
      font-size: 10px;
      padding: 1px 6px;
      min-width: 18px;
      height: 17px;
      line-height: 15px;
    }
    body.logeq-editorial .ed-footer-links {
      margin-top: auto;
      padding-top: 8px;
      border-top: 1px solid rgba(255, 255, 255, 0.08);
      display: flex;
      flex-direction: column;
      gap: 2px;
    }
    body.logeq-editorial .ed-footer-links .nav-link.ed-signout:hover {
      background: rgba(220, 38, 38, 0.16);
      color: #FCA5A5;
    }
    body.logeq-editorial .main-area {
      margin-left: var(--sidebar-w);
      min-height: 100vh;
    }
    html.sidebar-collapsed body.logeq-editorial .sidebar {
      width: var(--sidebar-collapsed-w);
      padding: 10px 8px;
    }
    html.sidebar-collapsed body.logeq-editorial .sidebar-brand {
      flex-direction: row;
      justify-content: center;
      padding: 6px 0 10px;
    }
    html.sidebar-collapsed body.logeq-editorial .ed-collapse-btn {
      display: none !important;
    }
    html.sidebar-collapsed body.logeq-editorial .sidebar-brand .cems-logo .emblem {
      cursor: pointer;
    }
    html.sidebar-collapsed body.logeq-editorial .main-area {
      margin-left: var(--sidebar-collapsed-w);
    }
    html.sidebar-collapsed body.logeq-editorial .ed-footer-links .nav-label {
      display: none;
    }
    html.sidebar-collapsed body.logeq-editorial .ed-footer-links .nav-link {
      justify-content: center;
      padding: 8px;
    }
    body.logeq-editorial .topbar {
      position: sticky;
      top: 0;
      z-index: 300;
      height: var(--topbar-h);
      padding: 0 18px;
      background: #ffffff;
      border-bottom: 1px solid #E2E8F0;
      box-shadow: none;
    }
    body.logeq-editorial .ed-topbar-title {
      font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
      font-size: 16px;
      font-weight: 700;
      color: #080C16;
      letter-spacing: -0.015em;
    }
    body.logeq-editorial .topbar-right {
      gap: 8px;
    }
    body.logeq-editorial .ed-icon-btn {
      width: 32px;
      height: 32px;
      border-radius: 50%;
      border: 1px solid #E2E8F0;
      background: #ffffff;
      color: #475569;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      transition: all 0.15s ease;
    }
    body.logeq-editorial .ed-icon-btn:hover {
      background: #F8FAFC;
      border-color: #CBD5E1;
      color: #080C16;
    }
    body.logeq-editorial .ed-help-wrap {
      position: relative;
    }
    body.logeq-editorial .ed-help-popover {
      position: absolute;
      top: calc(100% + 8px);
      right: 0;
      width: 268px;
      background: #ffffff;
      border: 1px solid #E2E8F0;
      border-radius: 12px;
      box-shadow: 0 14px 34px rgba(8, 12, 22, 0.14);
      padding: 12px 14px;
      z-index: 600;
      display: none;
    }
    body.logeq-editorial .ed-help-popover.open {
      display: block;
    }
    body.logeq-editorial .notif-bell-btn {
      width: 32px;
      height: 32px;
      border-radius: 50%;
      border: 1px solid #E2E8F0;
      background: #ffffff;
    }
    body.logeq-editorial .user-chip {
      padding: 3px 6px 3px 4px;
      border-radius: 999px;
      border: 1px solid transparent;
      gap: 8px;
      background: transparent;
      flex-direction: row-reverse;
      text-decoration: none;
    }
    body.logeq-editorial .user-chip:hover {
      background: #F8FAFC;
      border-color: #E2E8F0;
    }
    body.logeq-editorial .user-chip .meta {
      text-align: left;
    }
    body.logeq-editorial .user-chip .meta .name {
      font-size: 12px;
      font-weight: 600;
      color: #080C16;
      line-height: 1.2;
    }
    body.logeq-editorial .user-chip .meta .sub {
      font-size: 10.5px;
      color: #64748B;
      font-weight: 500;
      text-transform: none;
      line-height: 1.2;
    }
    body.logeq-editorial .user-chip .avatar {
      width: 30px;
      height: 30px;
      font-size: 12px;
    }
    body.logeq-editorial .page-content {
      padding: 12px 18px 14px;
      background: #F8FAFC;
      min-height: calc(100vh - var(--topbar-h));
    }
    body.logeq-editorial .page-skeleton-overlay {
      top: var(--topbar-h);
      left: var(--sidebar-w);
      background: rgba(248, 250, 252, 0.94);
      z-index: 250;
    }
    html.sidebar-collapsed body.logeq-editorial .page-skeleton-overlay {
      left: var(--sidebar-collapsed-w);
    }
    @media (max-width: 900px) {
      body.logeq-editorial .main-area { margin-left: 0; }
      body.logeq-editorial .page-skeleton-overlay { left: 0; }
    }
    @media (max-width: 640px) {
      body.logeq-editorial .topbar {
        padding: 0 12px;
      }
      body.logeq-editorial .ed-topbar-title {
        font-size: 14.5px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
      }
      body.logeq-editorial .ed-help-popover {
        position: fixed !important;
        top: calc(var(--topbar-h, 54px) + 6px) !important;
        left: 12px !important;
        right: 12px !important;
        width: auto !important;
        max-width: none !important;
      }
    }
  </style>
<?php endif; ?>
</head>
<body<?= $isEditorial ? ' class="logeq-editorial"' : '' ?>>
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleMobileSidebar()"></div>

<div class="app-shell">
  <!-- Sidebar -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
      <a href="<?= BASE_URL . e($role) ?>/dashboard.php"
         <?php if ($isEditorial): ?>
           onclick="if (document.documentElement.classList.contains('sidebar-collapsed')) { event.preventDefault(); toggleDesktopSidebar(); }"
           title="LOGEQ (Click to expand when collapsed)"
         <?php endif; ?>
         style="text-decoration:none;display:flex;align-items:center;min-width:0;">
        <?= cemsLogo($isEditorial ? 'md' : 'lg', false, true) ?>
      </a>
      <?php if ($isEditorial): ?>
        <button type="button" class="ed-collapse-btn" onclick="toggleDesktopSidebar()" aria-label="Toggle Sidebar" title="Collapse Side Menu">
          <?= icon('panel-left', 14) ?>
        </button>
      <?php endif; ?>
    </div>

    <?php if ($isEditorial): ?>
      <?php
        $navById = [];
        foreach ($nav as $nItem) { $navById[$nItem['id']] = $nItem; }
        if ($role === 'custodian') {
          $primaryIds = ['inventory', 'custodian-requests', 'overdue', 'penalties', 'reports'];
        } elseif ($role === 'faculty') {
          $primaryIds = ['equipment', 'requests', 'faculty-approvals'];
        } elseif ($role === 'student') {
          $primaryIds = ['equipment', 'requests'];
        } else {
          $primaryIds = ['users', 'equipment-admin', 'overdue', 'penalties', 'reports'];
        }
      ?>
      <nav class="sidebar-nav" style="margin-top: 8px;">
        <a href="<?= BASE_URL . e($role) ?>/dashboard.php"
           class="nav-link <?= ($activeTab === 'dashboard') ? 'active' : '' ?>"
           data-tooltip="Overview">
          <span class="nav-left">
            <span class="nav-icon"><?= icon('dashboard', 16) ?></span>
            <span class="nav-label">Overview</span>
          </span>
        </a>
        <?php foreach ($primaryIds as $pid): if (!isset($navById[$pid])) continue; $item = $navById[$pid]; ?>
          <a href="<?= e($item['href']) ?>"
             class="nav-link <?= ($activeTab === $item['id']) ? 'active' : '' ?>"
             data-tooltip="<?= e($item['label']) ?>">
            <span class="nav-left">
              <span class="nav-icon"><?= icon($item['icon'], 16) ?></span>
              <span class="nav-label"><?= e($item['label']) ?></span>
            </span>
            <?php if (!empty($item['badge'])): ?>
              <span class="nav-badge <?= e(isset($item['badge_class']) ? $item['badge_class'] : '') ?>"><?= (int)$item['badge'] ?></span>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>

        <?php if (in_array($role, ['admin', 'custodian'], true)): ?>
          <div class="ed-nav-divider" role="separator"></div>

          <a href="<?= BASE_URL ?>common/history.php"
             class="nav-link <?= ($activeTab === 'history') ? 'active' : '' ?>"
             data-tooltip="Transaction History">
            <span class="nav-left">
              <span class="nav-icon"><?= icon('history', 16) ?></span>
              <span class="nav-label">Transaction History</span>
            </span>
          </a>
        <?php endif; ?>
      </nav>

      <div class="ed-footer-links">
        <?php if ($role === 'admin'): ?>
          <a href="<?= BASE_URL ?>admin/settings.php"
             class="nav-link <?= ($activeTab === 'settings') ? 'active' : '' ?>"
             data-tooltip="System Settings">
            <span class="nav-left">
              <span class="nav-icon"><?= icon('settings', 16) ?></span>
              <span class="nav-label">System Settings</span>
            </span>
          </a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>common/profile.php"
           class="nav-link <?= ($activeTab === 'profile') ? 'active' : '' ?>"
           data-tooltip="My Profile">
          <span class="nav-left">
            <span class="nav-icon"><?= icon('user', 16) ?></span>
            <span class="nav-label">My Profile</span>
          </span>
        </a>
        <a href="<?= BASE_URL ?>auth/logout.php"
           class="nav-link ed-signout"
           data-tooltip="Sign Out"
           data-no-loader
           onclick="openLogoutConfirmModal(event)">
          <span class="nav-left">
            <span class="nav-icon"><?= icon('logout', 16) ?></span>
            <span class="nav-label">Sign Out</span>
          </span>
        </a>
      </div>
    <?php else: ?>
      <nav class="sidebar-nav" style="margin-top: 8px;">
        <?php foreach ($nav as $item): ?>
          <a href="<?= e($item['href']) ?>"
             class="nav-link <?= ($activeTab === $item['id']) ? 'active' : '' ?>"
             data-tooltip="<?= e($item['label']) ?>">
            <span class="nav-left">
              <span class="nav-icon"><?= icon($item['icon'], 18) ?></span>
              <span class="nav-label"><?= e($item['label']) ?></span>
            </span>
            <?php if (!empty($item['badge'])): ?>
              <span class="nav-badge <?= e(isset($item['badge_class']) ? $item['badge_class'] : '') ?>"><?= (int)$item['badge'] ?></span>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>
      </nav>

      <div class="sidebar-footer">
        <div class="campus">
          <strong>USTP Jasaan Campus</strong>
          Property &amp; Supply Management Unit
        </div>
        <a href="<?= BASE_URL ?>auth/logout.php" class="btn-signout" data-tooltip="Sign Out" data-no-loader onclick="openLogoutConfirmModal(event)">
          <?= icon('logout', 16) ?>
          <span>Sign Out</span>
        </a>
      </div>
    <?php endif; ?>
  </aside>

  <!-- Global Sign Out Confirmation Modal (Minimal Editorial) -->
  <div id="logoutConfirmModal" class="logeq-modal-backdrop" style="z-index:99999;" onclick="if(event.target===this) closeLogoutConfirmModal();">
    <div class="logeq-modal logeq-modal-sm">
      <div class="logeq-modal-head">
        <div>
          <h3 class="logeq-modal-title">Confirm Sign Out</h3>
          <div class="logeq-modal-sub">End your current LOGEQ session</div>
        </div>
        <button type="button" class="logeq-modal-close" onclick="closeLogoutConfirmModal()" aria-label="Close">
          <?= icon('x', 16) ?>
        </button>
      </div>
      <div class="logeq-modal-body" style="padding:18px 22px;">
        <p style="font-size:13.5px; color:#475569; line-height:1.5; margin:0;">
          Are you sure you want to sign out of your <strong>LOGEQ</strong> account?
        </p>
      </div>
      <div class="logeq-modal-foot">
        <button type="button" class="logeq-mbtn" onclick="closeLogoutConfirmModal()">Cancel</button>
        <a href="<?= BASE_URL ?>auth/logout.php" class="logeq-mbtn logeq-mbtn-danger" style="text-decoration:none;">
          Sign Out
        </a>
      </div>
    </div>
  </div>
  <script>
  function openLogoutConfirmModal(e) {
    if (e) e.preventDefault();
    var m = document.getElementById('logoutConfirmModal');
    if (m) m.style.display = 'flex';
  }
  function closeLogoutConfirmModal() {
    var m = document.getElementById('logoutConfirmModal');
    if (m) m.style.display = 'none';
    var skel = document.getElementById('pageSkeletonOverlay');
    if (skel) {
      skel.style.opacity = '0';
      skel.classList.add('hidden');
    }
    if (window.CEMS && typeof window.CEMS.completeProgress === 'function') {
      window.CEMS.completeProgress();
    }
  }
  </script>

  <!-- Main -->
  <div class="main-area">
    <header class="topbar">
      <div class="topbar-left">
        <button type="button" class="mobile-toggle" onclick="toggleMobileSidebar()" aria-label="Open Menu" title="Open Navigation Menu">
          <?= icon('menu', 20) ?>
        </button>
        <?php if ($isEditorial): ?>
          <span class="ed-topbar-title"><?= e(isset($editorialTopbarTitle) ? $editorialTopbarTitle : 'Overview') ?></span>
        <?php else: ?>
          <button type="button" class="desktop-collapse-toggle" onclick="toggleDesktopSidebar()" aria-label="Toggle Sidebar" title="Collapse / Expand Side Menu">
            <?= icon('panel-left', 18) ?>
          </button>
          <div style="display:flex;align-items:center;gap:8px;">
            <span style="font-weight:900;font-size:15px;letter-spacing:0.04em;"><span style="color:#080C16;">LOG</span><span style="color:#D97706;">EQ</span></span>
            <span style="color:#cbd5e1;">|</span>
            <span style="font-size:12px;color:#64748b;font-weight:600;">USTP Jasaan Campus</span>
          </div>
        <?php endif; ?>
      </div>

      <div class="topbar-right">
        <?php if ($isEditorial): ?>
          <div class="ed-help-wrap" id="edHelpWrap">
            <button type="button" class="ed-icon-btn" id="edHelpBtn" onclick="toggleEdHelpPopover(event)" aria-label="Campus Info" title="Campus &amp; System Info">
              <?= icon('help-circle', 16) ?>
            </button>
            <div class="ed-help-popover" id="edHelpPopover" role="dialog" aria-label="Campus Information">
              <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:#D97706;margin-bottom:4px;">LOGEQ · v<?= e(APP_VERSION) ?></div>
              <div style="font-size:13px;font-weight:700;color:#080C16;margin-bottom:2px;"><?= e(CAMPUS_NAME) ?></div>
              <div style="font-size:11.5px;color:#64748B;line-height:1.45;">Property &amp; Supply Management Unit · ICT Equipment Borrowing &amp; Accountability</div>
              <div style="margin-top:8px;padding-top:8px;border-top:1px solid #E2E8F0;display:flex;justify-content:space-between;font-size:11px;color:#475569;">
                <span>Role: <strong><?= e(ucfirst($role)) ?></strong></span>
                <span>ID: <strong><?= e($user['school_id'] ?? '—') ?></strong></span>
              </div>
            </div>
          </div>
        <?php endif; ?>
        <?php
          $unread = 0;
          $headerNotifs = [];
          if ($pdoHeader && isset($user['id'])) {
              $uidHeader = (int)$user['id'];
              $unread = unreadNotificationCount($pdoHeader, $uidHeader);
              try {
                  $hStmt = $pdoHeader->prepare("
                      SELECT n.*, br.request_code 
                      FROM notifications n
                      LEFT JOIN borrowing_requests br ON n.request_id = br.id
                      WHERE n.user_id = ?
                      ORDER BY n.created_at DESC
                      LIMIT 20
                  ");
                  $hStmt->execute([$uidHeader]);
                  $headerNotifs = $hStmt->fetchAll();
              } catch (Exception $e) {
                  $headerNotifs = [];
              }
          }
        ?>
        <div id="notifDropdownWrap" style="position:relative;">
          <button type="button" id="notifBellBtn" class="icon-btn" title="Notifications" onclick="toggleNotifDropdown(event)" style="position:relative;">
            <?= icon('bell', 18) ?>
            <span id="notifBadgeDot" class="dot" style="position:absolute; top:-2px; right:-2px; min-width:16px; height:16px; border-radius:8px; background:#ef4444; color:#fff; font-size:10px; font-weight:bold; display:<?= $unread > 0 ? 'inline-flex' : 'none' ?>; align-items:center; justify-content:center; padding:0 3px; line-height:1; box-shadow:0 0 0 2px #fff;">
              <?= $unread > 9 ? '9+' : $unread ?>
            </span>
          </button>

          <!-- Topbar Interactive Notification Popover (No Page Reload) -->
          <div id="notifDropdownPanel" class="notif-dropdown-panel" style="display:none; position:absolute; top:calc(100% + 10px); right:0; width:380px; max-width:calc(100vw - 24px); background:#ffffff; border:1px solid #e2e8f0; border-radius:14px; box-shadow:0 20px 45px -10px rgba(8,12,22,0.25), 0 8px 18px -6px rgba(8,12,22,0.12); z-index:999; overflow:hidden; overscroll-behavior:contain;">
            <div style="background:linear-gradient(135deg, #080C16 0%, #152B52 100%); padding:14px 16px; border-bottom:2.5px solid #F5B82E; display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
              <div style="display:flex; align-items:center; gap:8px; min-width:0;">
                <span style="color:#F5B82E; display:flex; align-items:center;"><?= icon('bell', 16) ?></span>
                <span style="color:#ffffff; font-weight:800; font-size:14px; letter-spacing:0.01em;">Notifications</span>
                <span id="notifHeaderCount" style="background:rgba(245,184,46,0.2); color:#F5B82E; border:1px solid rgba(245,184,46,0.4); font-size:10.5px; font-weight:800; padding:1px 7px; border-radius:999px; display:<?= $unread > 0 ? 'inline-block' : 'none' ?>;"><?= $unread ?> new</span>
              </div>
              <button type="button" id="notifMarkAllBtn" onclick="markAllNotifsRead(event)" style="background:rgba(255,255,255,0.12); border:1px solid rgba(255,255,255,0.22); color:#ffffff; font-size:11px; font-weight:700; padding:4px 9px; border-radius:6px; cursor:pointer; display:<?= $unread > 0 ? 'inline-flex' : 'none' ?>; align-items:center; gap:4px; transition:all 0.15s;">
                <?= icon('check', 12) ?> Mark all read
              </button>
            </div>

            <div style="display:flex; gap:6px; padding:8px 14px; background:#f8fafc; border-bottom:1px solid #e2e8f0;">
              <button type="button" id="notifTabAll" onclick="filterDropdownNotifs('all', event)" style="padding:4px 12px; border-radius:6px; font-size:12px; font-weight:700; background:#152B52; color:#F5B82E; border:none; cursor:pointer;">All (<?= count($headerNotifs) ?>)</button>
              <button type="button" id="notifTabUnread" onclick="filterDropdownNotifs('unread', event)" style="padding:4px 12px; border-radius:6px; font-size:12px; font-weight:700; background:transparent; color:#64748b; border:none; cursor:pointer;">Unread (<span id="notifTabUnreadNum"><?= $unread ?></span>)</button>
            </div>

            <div id="notifDropdownList" class="notif-dropdown-list" style="max-height:350px; max-height:min(350px, calc(100dvh - 200px)); overflow-y:auto; overscroll-behavior:contain;">
              <?php if (!empty($headerNotifs)): ?>
                <?php foreach ($headerNotifs as $hn):
                  $isUnread = (int)$hn['is_read'] === 0;
                  $hnIcon = 'bell';
                  $hnBg = '#eff6ff';
                  $hnColor = '#152B52';
                  if (in_array($hn['type'], ['overdue', 'custodian_overdue', 'admin_overdue', 'faculty_rejected', 'custodian_rejected'], true)) {
                      $hnIcon = 'alert';
                      $hnBg = '#fef2f2';
                      $hnColor = '#dc2626';
                  } elseif (in_array($hn['type'], ['faculty_approved', 'custodian_approved', 'returned'], true)) {
                      $hnIcon = 'check';
                      $hnBg = '#ecfdf5';
                      $hnColor = '#059669';
                  } elseif (in_array($hn['type'], ['due_soon', 'faculty_pending', 'custodian_pending', 'damage_recorded'], true)) {
                      $hnIcon = 'alert';
                      $hnBg = '#fffbeb';
                      $hnColor = '#d97706';
                  }
                ?>
                  <div class="notif-drop-item" data-notif-id="<?= (int)$hn['id'] ?>" data-unread="<?= $isUnread ? '1' : '0' ?>" onclick="markSingleNotifRead(<?= (int)$hn['id'] ?>, this, event)" style="padding:12px 15px; border-bottom:1px solid #f1f5f9; display:flex; align-items:flex-start; gap:11px; background:<?= $isUnread ? '#fffdf5' : '#ffffff' ?>; cursor:pointer; transition:background 0.15s;">
                    <div style="width:32px; height:32px; border-radius:8px; background:<?= $hnBg ?>; color:<?= $hnColor ?>; display:flex; align-items:center; justify-content:center; flex-shrink:0; margin-top:2px;">
                      <?= icon($hnIcon, 15) ?>
                    </div>
                    <div style="flex:1; min-width:0;">
                      <div style="display:flex; align-items:center; justify-content:space-between; gap:6px; margin-bottom:2px;">
                        <span class="notif-item-title" style="font-size:12.5px; font-weight:<?= $isUnread ? '800' : '600' ?>; color:#080C16; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?= e($hn['title']) ?></span>
                        <span class="notif-unread-indicator" style="width:7px; height:7px; border-radius:50%; background:#F5B82E; flex-shrink:0; display:<?= $isUnread ? 'inline-block' : 'none' ?>;"></span>
                      </div>
                      <div style="font-size:12px; color:#475569; line-height:1.45; margin-bottom:5px;"><?= e($hn['message']) ?></div>
                      <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; font-size:10.5px; color:#94a3b8;">
                        <span><?= date('M j, g:i A', strtotime($hn['created_at'])) ?></span>
                        <?php if (!empty($hn['request_code'])): ?>
                          <span class="font-mono" style="background:#f1f5f9; color:#152B52; font-weight:700; padding:1px 6px; border-radius:4px;"><?= e($hn['request_code']) ?></span>
                        <?php endif; ?>
                      </div>
                    </div>
                  </div>
                <?php endforeach; ?>
              <?php else: ?>
                <div style="padding:32px 20px; text-align:center; color:#94a3b8; font-size:13px;">
                  No notifications yet.
                </div>
              <?php endif; ?>
              <div id="notifEmptyUnreadMsg" style="display:none; padding:28px 20px; text-align:center; color:#94a3b8; font-size:12.5px;">
                All caught up! No unread notifications.
              </div>
            </div>
          </div>
        </div>
        <script>
        function toggleNotifDropdown(e) {
          if (e) e.stopPropagation();
          var panel = document.getElementById('notifDropdownPanel');
          if (!panel) return;
          panel.style.display = (panel.style.display === 'block') ? 'none' : 'block';
        }
        document.addEventListener('click', function(e) {
          var wrap = document.getElementById('notifDropdownWrap');
          var panel = document.getElementById('notifDropdownPanel');
          if (panel && panel.style.display === 'block' && wrap && !wrap.contains(e.target)) {
            panel.style.display = 'none';
          }
        });
        function updateNotifBadgesUI(unreadCount) {
          var dot = document.getElementById('notifBadgeDot');
          var hCount = document.getElementById('notifHeaderCount');
          var markAllBtn = document.getElementById('notifMarkAllBtn');
          var tabUnreadNum = document.getElementById('notifTabUnreadNum');
          if (tabUnreadNum) tabUnreadNum.innerText = unreadCount;
          if (unreadCount > 0) {
            if (dot) { dot.style.display = 'inline-flex'; dot.innerText = unreadCount > 9 ? '9+' : unreadCount; }
            if (hCount) { hCount.style.display = 'inline-block'; hCount.innerText = unreadCount + ' new'; }
            if (markAllBtn) markAllBtn.style.display = 'inline-flex';
          } else {
            if (dot) dot.style.display = 'none';
            if (hCount) hCount.style.display = 'none';
            if (markAllBtn) markAllBtn.style.display = 'none';
          }
        }
        function markSingleNotifRead(notifId, el, e) {
          if (e) e.stopPropagation();
          if (!el || el.getAttribute('data-unread') !== '1') return;
          el.setAttribute('data-unread', '0');
          el.style.background = '#ffffff';
          var titleEl = el.querySelector('.notif-item-title');
          if (titleEl) titleEl.style.fontWeight = '600';
          var ind = el.querySelector('.notif-unread-indicator');
          if (ind) ind.style.display = 'none';

          var fd = new FormData();
          fd.append('action', 'mark_read');
          fd.append('notification_id', notifId);
          fd.append('ajax', '1');
          fetch('<?= BASE_URL ?>common/notifications.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
              if (data && typeof data.unread !== 'undefined') {
                updateNotifBadgesUI(data.unread);
              }
            }).catch(function() {});
        }
        function markAllNotifsRead(e) {
          if (e) e.stopPropagation();
          var items = document.querySelectorAll('.notif-drop-item');
          items.forEach(function(el) {
            el.setAttribute('data-unread', '0');
            el.style.background = '#ffffff';
            var titleEl = el.querySelector('.notif-item-title');
            if (titleEl) titleEl.style.fontWeight = '600';
            var ind = el.querySelector('.notif-unread-indicator');
            if (ind) ind.style.display = 'none';
          });
          updateNotifBadgesUI(0);

          var fd = new FormData();
          fd.append('action', 'mark_all_read');
          fd.append('ajax', '1');
          fetch('<?= BASE_URL ?>common/notifications.php', { method: 'POST', body: fd }).catch(function() {});
        }
        function filterDropdownNotifs(mode, e) {
          if (e) e.stopPropagation();
          var tabAll = document.getElementById('notifTabAll');
          var tabUnread = document.getElementById('notifTabUnread');
          if (mode === 'unread') {
            if (tabUnread) { tabUnread.style.background = '#152B52'; tabUnread.style.color = '#F5B82E'; }
            if (tabAll) { tabAll.style.background = 'transparent'; tabAll.style.color = '#64748b'; }
          } else {
            if (tabAll) { tabAll.style.background = '#152B52'; tabAll.style.color = '#F5B82E'; }
            if (tabUnread) { tabUnread.style.background = 'transparent'; tabUnread.style.color = '#64748b'; }
          }
          var items = document.querySelectorAll('.notif-drop-item');
          var visible = 0;
          items.forEach(function(el) {
            if (mode === 'unread' && el.getAttribute('data-unread') !== '1') {
              el.style.display = 'none';
            } else {
              el.style.display = 'flex';
              visible++;
            }
          });
          var emptyMsg = document.getElementById('notifEmptyUnreadMsg');
          if (emptyMsg) {
            emptyMsg.style.display = (mode === 'unread' && visible === 0 && items.length > 0) ? 'block' : 'none';
          }
        }
        </script>
        <?php
          $displayName = $user['full_name'] ?? $user['name'] ?? 'User';
          $rawUserPhoto = trim((string)($user['profile_photo'] ?? ''));
          $userPhotoUrl = ($rawUserPhoto !== '' && is_file(__DIR__ . '/../' . $rawUserPhoto)) ? (BASE_URL . $rawUserPhoto . '?v=' . @filemtime(__DIR__ . '/../' . $rawUserPhoto)) : '';
        ?>
        <?php if ($isEditorial): ?>
          <script>
            function toggleEdHelpPopover(e) {
              if (e) e.stopPropagation();
              var pop = document.getElementById('edHelpPopover');
              if (pop) pop.classList.toggle('open');
            }
            document.addEventListener('click', function(e) {
              var wrap = document.getElementById('edHelpWrap');
              var pop = document.getElementById('edHelpPopover');
              if (wrap && pop && !wrap.contains(e.target)) {
                pop.classList.remove('open');
              }
            });
          </script>
          <a href="<?= BASE_URL ?>common/profile.php" class="user-chip" title="Open My Profile">
            <div class="meta">
              <div class="name"><?= e($displayName) ?></div>
              <div class="sub"><?= e(!empty($user['email']) ? $user['email'] : ($role . ' · ' . ($user['school_id'] ?? ''))) ?></div>
            </div>
            <div class="avatar" style="background:#152B52 !important; color:#F5B82E !important; font-weight:800 !important; border:1.5px solid rgba(245, 184, 46, 0.4) !important; overflow:hidden !important; padding:0 !important;">
              <?php if ($userPhotoUrl !== ''): ?>
                <img src="<?= e($userPhotoUrl) ?>" alt="<?= e($displayName) ?>" style="width:100%; height:100%; object-fit:cover; display:block;">
              <?php else: ?>
                <?= strtoupper(substr($displayName, 0, 1)) ?>
              <?php endif; ?>
            </div>
          </a>
        <?php else: ?>
          <div class="user-chip">
            <div class="meta">
              <div class="name"><?= e($displayName) ?></div>
              <div class="sub"><?= e($role) ?> · <?= e($user['school_id'] ?? '') ?></div>
            </div>
            <div class="avatar" style="background:#152B52 !important; color:#F5B82E !important; font-weight:800 !important; border:1.5px solid rgba(245, 184, 46, 0.4) !important; overflow:hidden !important; padding:0 !important;">
              <?php if ($userPhotoUrl !== ''): ?>
                <img src="<?= e($userPhotoUrl) ?>" alt="<?= e($displayName) ?>" style="width:100%; height:100%; object-fit:cover; display:block;">
              <?php else: ?>
                <?= strtoupper(substr($displayName, 0, 1)) ?>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </header>

    <main class="page-content" style="position:relative;">
      <!-- LOGEQ Universal Page Spinner Loader -->
      <div id="pageSkeletonOverlay" class="page-skeleton-overlay">
        <div class="logeq-page-spinner-wrap">
          <div class="logeq-page-spinner"></div>
        </div>
        <div class="logeq-page-spinner-text">Loading...</div>
      </div>

      <!-- Real Page Content Container -->
      <div id="pageActualContent" class="page-actual-content">
<?php if (ob_get_level() > 0) { @ob_flush(); } @flush(); ?>



