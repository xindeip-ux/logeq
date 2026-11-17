<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
$user = requireLogin();

$pdo = getDBConnection();
$uid = (int)($user['id'] ?? 0);

// Handle POST actions: Mark as read / Mark all as read (supports AJAX without page reload)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $pdo && $uid > 0) {
    requireCsrfToken();
    $action = $_POST['action'];
    if ($action === 'mark_read') {
        $notifId = (int)($_POST['notification_id'] ?? 0);
        if ($notifId > 0) {
            $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
            $stmt->execute([$notifId, $uid]);
        }
    } elseif ($action === 'mark_all_read') {
        $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
        $stmt->execute([$uid]);
    }
    
    if (!empty($_POST['ajax'])) {
        $newUnread = unreadNotificationCount($pdo, $uid, true);
        header('Content-Type: application/json');
        echo json_encode(['status' => 'ok', 'unread' => $newUnread]);
        exit;
    }

    // Redirect back to avoid form resubmission
    $filterParam = isset($_GET['filter']) ? '?filter=' . urlencode($_GET['filter']) : '';
    header('Location: ' . BASE_URL . 'common/notifications.php' . $filterParam);
    exit;
}

$activeTab = 'notifications';
require_once __DIR__ . '/../includes/header.php';

$filter = isset($_GET['filter']) && $_GET['filter'] === 'unread' ? 'unread' : 'all';
$notes = [];
$totalCount = 0;
$unreadCount = 0;

if ($pdo && $uid > 0) {
    try {
        $countStmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total,
                COALESCE(SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END), 0) as unread
            FROM notifications 
            WHERE user_id = ?
        ");
        $countStmt->execute([$uid]);
        $counts = $countStmt->fetch();
        $totalCount = (int)($counts['total'] ?? 0);
        $unreadCount = (int)($counts['unread'] ?? 0);

        $sql = "
            SELECT n.*, br.request_code 
            FROM notifications n
            LEFT JOIN borrowing_requests br ON n.request_id = br.id
            WHERE n.user_id = ?
        ";
        $params = [$uid];

        if ($filter === 'unread') {
            $sql .= " AND n.is_read = 0";
        }

        $sql .= " ORDER BY n.created_at DESC LIMIT 50";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $notes = $stmt->fetchAll();
    } catch (PDOException $e) {
        $notes = [];
    }
}
?>

<div class="page-head" style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:15px; margin-bottom:20px;">
  <div>
    <h1>Notifications</h1>
    <p>System alerts, approvals, and return reminders.</p>
  </div>
  <?php if ($unreadCount > 0): ?>
    <form method="post" action="notifications.php<?= $filter === 'unread' ? '?filter=unread' : '' ?>" style="margin:0;">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="mark_all_read">
      <button type="submit" class="btn btn-secondary btn-sm" style="display:flex; align-items:center; gap:6px;">
        <?= icon('check', 14) ?> Mark All as Read
      </button>
    </form>
  <?php endif; ?>
</div>

<!-- Filter Tabs -->
<div class="tabs" style="display:flex; gap:10px; margin-bottom:20px; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">
  <a href="notifications.php" class="tab-btn <?= $filter === 'all' ? 'active' : '' ?>" style="text-decoration:none; padding:8px 16px; border-radius:6px; font-size:14px; font-weight:600; color:<?= $filter === 'all' ? 'var(--navy)' : '#64748b' ?>; background:<?= $filter === 'all' ? '#f1f5f9' : 'transparent' ?>;">
    All (<?= $totalCount ?>)
  </a>
  <a href="notifications.php?filter=unread" class="tab-btn <?= $filter === 'unread' ? 'active' : '' ?>" style="text-decoration:none; padding:8px 16px; border-radius:6px; font-size:14px; font-weight:600; color:<?= $filter === 'unread' ? 'var(--navy)' : '#64748b' ?>; background:<?= $filter === 'unread' ? '#f1f5f9' : 'transparent' ?>;">
    Unread (<?= $unreadCount ?>)
  </a>
</div>

<div class="card" style="padding:0; overflow:hidden;">
  <?php if (!empty($notes)): ?>
    <?php foreach ($notes as $n): 
        $iconType = 'bell';
        $colorType = 'blue';
        $typeLabel = ucfirst(str_replace('_', ' ', $n['type']));

        if (in_array($n['type'], ['overdue', 'custodian_overdue', 'faculty_rejected', 'custodian_rejected'])) {
            $iconType = 'alert';
            $colorType = 'red';
        } elseif (in_array($n['type'], ['faculty_approved', 'custodian_approved', 'returned'])) {
            $iconType = 'check';
            $colorType = 'green';
        } elseif (in_array($n['type'], ['due_soon', 'faculty_pending', 'custodian_pending', 'damage_recorded'])) {
            $iconType = 'alert';
            $colorType = 'amber';
        }

        // Determine destination link for request_id
        $destUrl = '';
        if (!empty($n['request_id'])) {
            if ($user['role'] === 'student' || $user['role'] === 'faculty') {
                $destUrl = BASE_URL . $user['role'] . '/requests.php';
            } elseif ($user['role'] === 'custodian') {
                $destUrl = BASE_URL . 'custodian/borrowing_management.php' . (!empty($n['request_code']) ? '?tx=' . urlencode($n['request_code']) : '');
            } elseif ($user['role'] === 'admin') {
                $destUrl = BASE_URL . 'admin/reports.php';
            }
        }
    ?>
      <div style="padding:16px 20px; border-bottom:1px solid var(--slate-100); display:flex; gap:16px; align-items:flex-start; background:<?= $n['is_read'] ? '#ffffff' : '#f8fafc' ?>; position:relative;">
        <div class="stat-icon <?= $colorType ?>" style="width:40px; height:40px; flex-shrink:0; border-radius:8px;">
          <?= icon($iconType, 18) ?>
        </div>
        <div style="flex:1;">
          <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
            <div class="font-bold text-sm" style="color:var(--navy);">
              <?= e($n['title']) ?>
              <span class="badge" style="font-size:10px; font-weight:normal; margin-left:6px; background:#e2e8f0; color:#475569;"><?= e($typeLabel) ?></span>
            </div>
            <div class="text-xs text-muted">
              <?= date('M j, Y g:i A', strtotime($n['created_at'])) ?>
            </div>
          </div>
          <div class="text-sm mt-1" style="color:#334155; line-height:1.4;">
            <?= e($n['message']) ?>
          </div>
          
          <div style="display:flex; gap:15px; align-items:center; margin-top:8px;">
            <?php if (!empty($destUrl)): ?>
              <a href="<?= e($destUrl) ?>" class="text-xs font-bold" style="color:var(--navy); text-decoration:none; display:inline-flex; align-items:center; gap:4px;">
                View Request Details &rarr;
              </a>
            <?php endif; ?>

            <?php if (!$n['is_read']): ?>
              <form method="post" action="notifications.php<?= $filter === 'unread' ? '?filter=unread' : '' ?>" style="margin:0; display:inline;"><?= csrfField() ?>
                <input type="hidden" name="action" value="mark_read">
                <input type="hidden" name="notification_id" value="<?= (int)$n['id'] ?>">
                <button type="submit" class="btn btn-ghost btn-sm" style="padding:2px 8px; font-size:11px; height:auto; color:#64748b;">
                  Mark as read
                </button>
              </form>
            <?php endif; ?>
          </div>
        </div>
        <?php if (!$n['is_read']): ?>
          <span style="width:9px; height:9px; background:#0284c7; border-radius:50%; margin-top:6px; flex-shrink:0;" title="Unread"></span>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  <?php else: ?>
    <div style="padding:40px; text-align:center; color:#64748b;">
      <?= icon('bell', 32) ?>
      <h4 style="margin-top:10px;">No <?= $filter === 'unread' ? 'unread ' : '' ?>notifications</h4>
      <p><?= $filter === 'unread' ? 'You have no unread notifications right now.' : 'You are all caught up.' ?></p>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
