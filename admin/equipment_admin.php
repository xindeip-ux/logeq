<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);

$activeTab = 'equipment-admin';
$useEditorialShell = true;
$editorialTopbarTitle = 'Equipment Management';
require_once __DIR__ . '/../includes/header.php';

$pdo = getDBConnection();
$error = '';
$success = '';

// Handle Add / Edit Equipment Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    requireCsrfToken();
    $action = $_POST['action'];
    $code = trim($_POST['code'] ?? '');
    
    $name = trim($_POST['name'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $total_quantity = (int)($_POST['total_quantity'] ?? 1);
    $available_quantity = (int)($_POST['available_quantity'] ?? $total_quantity);
    $condition_status = trim($_POST['condition_status'] ?? 'Good');
    $restriction = trim($_POST['restriction'] ?? 'None');
    $location = trim($_POST['location'] ?? '');
    $status = trim($_POST['status'] ?? 'Available');
    
    if ($action === 'toggle_equipment_active') {
        $eqId = (int)($_POST['equipment_id'] ?? 0);
        $new_active = (int)($_POST['is_active'] ?? 1);
        if ($eqId > 0 && $pdo) {
            try {
                $stmt = $pdo->prepare("UPDATE equipment SET is_active = ? WHERE id = ?");
                $stmt->execute([$new_active, $eqId]);
                $success = 'Equipment status updated: ' . ($new_active ? 'Reactivated' : 'Deactivated') . ' successfully.';
            } catch (PDOException $e) {
                $error = formatSafeError($e, 'Failed to update equipment status. Please try again.');
            }
        }
    } elseif ($action === 'delete_equipment') {
        $delId = (int)($_POST['equipment_id'] ?? 0);
        if ($delId > 0 && $pdo) {
            try {
                $stmt = $pdo->prepare("DELETE FROM equipment WHERE id = ?");
                $stmt->execute([$delId]);
                $success = 'Equipment deleted successfully.';
            } catch (PDOException $e) {
                $safeMsg = formatSafeError($e, 'Failed to delete equipment. Please try again.');
                $error = ((string)$e->getCode() === '23000')
                    ? 'Cannot delete this record because it has related borrowing transactions. Consider deactivating it instead.'
                    : $safeMsg;
            }
        }
    } else {
        if (empty($code) || empty($name) || empty($category)) {
            $error = 'Code, Name, and Category are required.';
        } else {
            if ($pdo) {
                try {
                    // Hardened MIME-based File Upload Logic (derives extension from detected MIME type)
                    $image_path = null;
                    $uploadedAbs = '';
                    $imgErrCode = $_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE;
                    if (isset($_FILES['image']) && $imgErrCode !== UPLOAD_ERR_NO_FILE) {
                        if ($imgErrCode !== UPLOAD_ERR_OK) {
                            $error = 'Image upload failed (error code ' . (int)$imgErrCode . ').';
                        } else {
                            $tmp_name = $_FILES['image']['tmp_name'];
                            $file_size = (int)$_FILES['image']['size'];
                            $mimeMap = [
                                'image/jpeg' => 'jpg',
                                'image/png'  => 'png',
                                'image/webp' => 'webp',
                                'image/gif'  => 'gif',
                            ];

                            if ($file_size > 3 * 1024 * 1024) {
                                $error = 'Image file size must not exceed 3MB.';
                            } else {
                                $imgInfo = @getimagesize($tmp_name);
                                $detectedMime = is_array($imgInfo) ? ($imgInfo['mime'] ?? '') : '';
                                $finfoMime = '';
                                if (function_exists('finfo_open')) {
                                    $finfo = @finfo_open(FILEINFO_MIME_TYPE);
                                    if ($finfo) {
                                        $finfoMime = (string)@finfo_file($finfo, $tmp_name);
                                        @finfo_close($finfo);
                                    }
                                }

                                if (!$imgInfo || !isset($mimeMap[$detectedMime]) || ($finfoMime !== '' && $finfoMime !== $detectedMime)) {
                                    $error = 'Invalid image format. Only JPG, PNG, WEBP, or GIF images are allowed.';
                                } else {
                                    $ext = $mimeMap[$detectedMime];
                                    $safeCode = preg_replace('/[^a-zA-Z0-9_-]/', '', $code);
                                    $new_filename = ($safeCode ?: 'eq') . '_' . time() . '.' . $ext;
                                    $uploadDir = __DIR__ . '/../uploads/equipment/';
                                    if (!is_dir($uploadDir)) {
                                        @mkdir($uploadDir, 0755, true);
                                    }
                                    $dest = $uploadDir . $new_filename;
                                    if (move_uploaded_file($tmp_name, $dest)) {
                                        $image_path = 'uploads/equipment/' . $new_filename;
                                        $uploadedAbs = $dest;
                                    } else {
                                        $error = 'Failed to save uploaded image.';
                                    }
                                }
                            }
                        }
                    }

                    if (empty($error)) {
                        if ($action === 'add_equipment') {
                            // Check if exists
                            $stmt = $pdo->prepare("SELECT * FROM equipment WHERE code = ?");
                            $stmt->execute([$code]);
                            if ($stmt->fetch()) {
                                if ($uploadedAbs !== '' && is_file($uploadedAbs)) {
                                    @unlink($uploadedAbs);
                                }
                                $error = 'Equipment Code already exists.';
                            } else {
                                $insert = $pdo->prepare("INSERT INTO equipment (code, name, category, description, image_path, total_quantity, available_quantity, condition_status, status, restriction, location) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                                $insert->execute([$code, $name, $category, $description, $image_path, $total_quantity, $total_quantity, $condition_status, $status, $restriction, $location]);
                                $success = 'Equipment added successfully.';
                            }
                        } elseif ($action === 'edit_equipment') {
                            $id = (int)$_POST['equipment_id'];
                            $oldImageRel = '';
                            if ($image_path) {
                                $oldStmt = $pdo->prepare("SELECT image_path FROM equipment WHERE id = ?");
                                $oldStmt->execute([$id]);
                                $oldImageRel = (string)$oldStmt->fetchColumn();

                                $update = $pdo->prepare("UPDATE equipment SET code=?, name=?, category=?, description=?, image_path=?, total_quantity=?, available_quantity=?, condition_status=?, status=?, restriction=?, location=? WHERE id=?");
                                $update->execute([$code, $name, $category, $description, $image_path, $total_quantity, $available_quantity, $condition_status, $status, $restriction, $location, $id]);

                                if ($oldImageRel !== '' && strpos($oldImageRel, 'uploads/equipment/') === 0 && strpos($oldImageRel, '..') === false && $oldImageRel !== $image_path) {
                                    $oldAbs = __DIR__ . '/../' . $oldImageRel;
                                    if (is_file($oldAbs)) {
                                        @unlink($oldAbs);
                                    }
                                }
                            } else {
                                $update = $pdo->prepare("UPDATE equipment SET code=?, name=?, category=?, description=?, total_quantity=?, available_quantity=?, condition_status=?, status=?, restriction=?, location=? WHERE id=?");
                                $update->execute([$code, $name, $category, $description, $total_quantity, $available_quantity, $condition_status, $status, $restriction, $location, $id]);
                            }
                            $success = 'Equipment updated successfully.';
                        }
                    }
                } catch (PDOException $e) {
                    if (!empty($uploadedAbs) && is_file($uploadedAbs)) {
                        @unlink($uploadedAbs);
                    }
                    $error = formatSafeError($e, 'Failed to save equipment record. Please try again.');
                }
            }
        }
    }
}

// Fetch Equipment and Filters
$equipmentList = [];
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$catFilter = isset($_GET['category']) ? trim($_GET['category']) : '';

if ($pdo) {
    try {
        $sql = "SELECT * FROM equipment WHERE 1=1";
        $params = [];
        if ($search !== '') {
            $sql .= " AND (name LIKE ? OR code LIKE ? OR location LIKE ?)";
            $searchTerm = '%' . $search . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }
        if ($catFilter !== '') {
            $sql .= " AND category = ?";
            $params[] = $catFilter;
        }
        $sql .= " ORDER BY id DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        while ($row = $stmt->fetch()) {
            $equipmentList[] = [
                'id' => $row['id'],
                'code' => $row['code'],
                'name' => $row['name'],
                'category' => $row['category'],
                'image' => $row['image_path'] ?? '',
                'total' => $row['total_quantity'],
                'available' => $row['available_quantity'],
                'condition' => $row['condition_status'],
                'status' => $row['status'],
                'is_active' => (int)($row['is_active'] ?? 1),
                'restriction' => $row['restriction'],
                'location' => $row['location'],
                'description' => $row['description']
            ];
        }
    } catch (PDOException $e) {}
}

$categories = ['Audio/Visual', 'Computer Peripherals', 'Laboratory & Instrument', 'Facility and Keys', 'Cables and Power'];

$eqCountTypes      = count($equipmentList);
$eqActiveCount     = 0;
$eqTotalUnits      = 0;
$eqAvailUnits      = 0;
$eqRestrictedCount = 0;
foreach ($equipmentList as $eqItem) {
    if ((int)$eqItem['is_active'] === 1) $eqActiveCount++;
    $eqTotalUnits += (int)$eqItem['total'];
    $eqAvailUnits += (int)$eqItem['available'];
    if (!empty($eqItem['restriction']) && $eqItem['restriction'] !== 'None') $eqRestrictedCount++;
}
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pages/equipment_admin.css?v=<?= filemtime(__DIR__ . '/../assets/css/pages/equipment_admin.css') ?>">

<div class="em-shell">
  <?php if ($error): ?>
    <div class="alert alert-danger" style="margin:0; padding:10px 14px; border-radius:9px; font-size:12.5px;"><?= e($error) ?></div>
  <?php endif; ?>
  <?php if ($success): ?>
    <div class="alert badge-available" style="margin:0; padding:10px 14px; border-radius:9px; font-size:12.5px; color:var(--success); background:#f0fdf4; border:1px solid #bbf7d0;"><?= e($success) ?></div>
  <?php endif; ?>

  <!-- Search + Category Dropdown + Add Equipment -->
  <div class="em-toolbar">
    <div class="em-toolbar-left">
      <div class="em-search-box">
        <span style="color:#64748B;display:inline-flex;"><?= icon('search', 14) ?></span>
        <input type="text" id="adminEqSearch" placeholder="Search item, code, location..." oninput="filterAdminEquipment()" onkeydown="if(event.key==='Enter') event.preventDefault();" autocomplete="off">
        <span class="em-kbd">Ctrl K</span>
      </div>
      <select id="adminEqCategory" class="em-cat-select" onchange="filterAdminEquipment()" aria-label="Filter by category">
        <option value="">All Categories</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= e($c) ?>"><?= e($c) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <button type="button" class="em-add-btn" onclick="openAddEqModal()">
      <?= icon('plus', 14) ?>
      <span>Add Equipment</span>
    </button>
  </div>

  <!-- Compact 4-Metric Strip -->
  <div class="em-kpi-strip">
    <div class="em-kpi-mini">
      <span class="lbl">Asset Types</span>
      <span class="val"><?= number_format($eqCountTypes) ?></span>
    </div>
    <div class="em-kpi-mini">
      <span class="lbl">Active Catalog</span>
      <span class="val" style="color:#15803D;"><?= number_format($eqActiveCount) ?></span>
    </div>
    <div class="em-kpi-mini">
      <span class="lbl">Units Available</span>
      <span class="val"><?= number_format($eqAvailUnits) ?><span style="font-size:12px;font-weight:500;color:#64748B;"> / <?= number_format($eqTotalUnits) ?></span></span>
    </div>
    <div class="em-kpi-mini">
      <span class="lbl">Restricted Assets</span>
      <span class="val"><?= number_format($eqRestrictedCount) ?></span>
    </div>
  </div>

  <!-- Consolidated 7-Column Equipment Table -->
  <div class="em-table-card">
    <div class="em-table-scroll no-visible-scrollbar">
      <table class="em-table">
        <thead>
          <tr>
            <th>Equipment</th>
            <th>Category</th>
            <th>Stock</th>
            <th>Condition</th>
            <th>Availability</th>
            <th>Catalog Status</th>
            <th style="text-align:right;">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($equipmentList) > 0): ?>
            <?php foreach ($equipmentList as $eq):
              $searchBlob = strtolower($eq['name'] . ' ' . $eq['code'] . ' ' . $eq['category'] . ' ' . $eq['location'] . ' ' . $eq['description']);
              $isEqActive = ((int)$eq['is_active'] === 1);
              $shortRestriction = '';
              if (!empty($eq['restriction']) && $eq['restriction'] !== 'None') {
                  $shortRestriction = ($eq['restriction'] === 'Faculty Approval Required for Students') ? 'Faculty Approval' : $eq['restriction'];
              }
            ?>
              <tr class="admin-eq-row" data-cat="<?= e($eq['category']) ?>" data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>" onclick='openEditEqModal(<?= htmlspecialchars(json_encode($eq), ENT_QUOTES, 'UTF-8') ?>)' title="Click row to view or edit">
                <td>
                  <div class="em-item-cell">
                    <div class="em-thumb">
                      <?php if (!empty($eq['image'])): ?>
                        <img src="<?= BASE_URL . e($eq['image']) ?>" alt="<?= e($eq['name']) ?>">
                      <?php else: ?>
                        <?= icon('image', 16, '#94a3b8') ?>
                      <?php endif; ?>
                    </div>
                    <div class="em-item-meta">
                      <div class="em-item-name" title="<?= e($eq['name']) ?>"><?= e($eq['name']) ?></div>
                      <div class="em-item-sub">
                        <span class="em-code-pill"><?= e($eq['code']) ?></span>
                        <?php if (!empty($eq['location'])): ?>
                          <span><?= e($eq['location']) ?></span>
                        <?php endif; ?>
                      </div>
                    </div>
                  </div>
                </td>
                <td><?= e($eq['category']) ?></td>
                <td><span class="em-qty-pill"><?= (int)$eq['available'] ?> / <?= (int)$eq['total'] ?></span></td>
                <td>
                  <?= statusBadge($eq['condition']) ?>
                  <?php if ($shortRestriction !== ''): ?>
                    <div class="em-policy-sub"><?= e($shortRestriction) ?></div>
                  <?php endif; ?>
                </td>
                <td><?= statusBadge($eq['status']) ?></td>
                <td onclick="event.stopPropagation();">
                  <form method="post" action="equipment_admin.php" class="em-status-wrap" style="margin:0;">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="toggle_equipment_active">
                    <input type="hidden" name="equipment_id" value="<?= (int)$eq['id'] ?>">
                    <input type="hidden" name="is_active" value="<?= $isEqActive ? 0 : 1 ?>">
                    <span class="em-status-lbl <?= $isEqActive ? '' : 'is-off' ?>"><?= $isEqActive ? 'Active' : 'Inactive' ?></span>
                    <button type="submit"
                            class="em-switch <?= $isEqActive ? 'is-on' : '' ?>"
                            role="switch"
                            aria-checked="<?= $isEqActive ? 'true' : 'false' ?>"
                            title="<?= $isEqActive ? 'Click to deactivate equipment' : 'Click to reactivate equipment' ?>"></button>
                  </form>
                </td>
                <td style="text-align:right;" onclick="event.stopPropagation();">
                  <button type="button" class="em-btn-xs" title="Edit equipment" onclick='openEditEqModal(<?= htmlspecialchars(json_encode($eq), ENT_QUOTES, 'UTF-8') ?>)'>
                    <?= icon('edit', 12) ?>
                    <span>Edit</span>
                  </button>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="7" style="text-align: center; padding: 28px; color: #64748b;">No equipment found.</td>
            </tr>
          <?php endif; ?>
          <tr id="adminEqNoMatches" style="display:none;">
            <td colspan="7" style="text-align: center; padding: 28px; color: #64748b;">No equipment found matching your search.</td>
          </tr>
        </tbody>
      </table>
    </div>
    <div id="adminEqPagination" class="em-pag-bar" style="display:none;">
      <div id="adminEqPaginationInfo">Page 1 of 1</div>
      <div class="em-pag-chevrons" id="adminEqPaginationButtons"></div>
    </div>
  </div>
</div>

<!-- Add/Edit Equipment Modal -->
<div id="eqModal" class="modal-overlay" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:999; align-items:center; justify-content:center;">
    <div class="modal-content no-visible-scrollbar" style="background:#fff; width:100%; max-width:600px; border-radius:12px; padding:20px; box-shadow:0 16px 40px rgba(8,12,22,0.24); max-height:90vh; overflow-y:auto;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px;">
            <h2 id="modalTitle" style="margin:0; font-size:18px; color:var(--navy);">Add New Equipment</h2>
            <button type="button" onclick="closeEqModal()" style="background:none; border:none; cursor:pointer; color:#64748b;"><?= icon('x', 20) ?></button>
        </div>
        
        <form method="post" action="equipment_admin.php" enctype="multipart/form-data">
          <?= csrfField() ?>
          <input type="hidden" id="action" name="action" value="add_equipment">
          <input type="hidden" id="equipment_id" name="equipment_id" value="">
          
          <div style="display:flex; gap:15px; margin-bottom:15px;">
              <div class="form-group" style="flex:1; margin-bottom:0;">
                <label class="form-label" for="code">Equipment Code <span style="color:red">*</span></label>
                <input type="text" id="code" name="code" class="form-control" placeholder="e.g. PRJ-002" required>
              </div>
              
          </div>
          
          <div class="form-group">
            <label class="form-label" for="name">Item Name <span style="color:red">*</span></label>
            <input type="text" id="name" name="name" class="form-control" placeholder="e.g. Epson Projector" required>
          </div>
          
          <div style="display:flex; gap:15px; margin-bottom:15px;">
              <div class="form-group" style="flex:1; margin-bottom:0;">
                <label class="form-label" for="category">Category <span style="color:red">*</span></label>
                <select id="category" name="category" class="form-control" style="background:#fff;" required>
                    <option value="">-- Select Category --</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= e($c) ?>"><?= e($c) ?></option>
                    <?php endforeach; ?>
                </select>
              </div>
              <div class="form-group" style="flex:1; margin-bottom:0;">
                <label class="form-label" for="image">Update Image</label>
                <input type="file" id="image" name="image" class="form-control" accept="image/png, image/jpeg, image/webp, image/jfif, .jfif" style="padding-top:7px;">
              </div>
          </div>

          <div class="form-group">
            <label class="form-label" for="description">Description</label>
            <textarea id="description" name="description" class="form-control" rows="2" style="resize:vertical;"></textarea>
          </div>

          <div style="display:flex; gap:15px; margin-bottom:15px;">
              <div class="form-group" style="flex:1; margin-bottom:0;">
                <label class="form-label" for="total_quantity">Total Qty <span style="color:red">*</span></label>
                <input type="number" id="total_quantity" name="total_quantity" class="form-control" min="1" value="1" required>
              </div>
              <div class="form-group" style="flex:1; margin-bottom:0;">
                <label class="form-label" for="available_quantity">Available Qty <span style="color:red">*</span></label>
                <input type="number" id="available_quantity" name="available_quantity" class="form-control" min="0" value="1" required>
              </div>
              <div class="form-group" style="flex:2; margin-bottom:0;">
                <label class="form-label" for="location">Location</label>
                <input type="text" id="location" name="location" class="form-control" placeholder="e.g. Cabinet A-1">
              </div>
          </div>

          <div style="display:flex; gap:15px; margin-bottom:15px;">
              <div class="form-group" style="flex:1; margin-bottom:0;">
                <label class="form-label" for="condition_status">Condition</label>
                <select id="condition_status" name="condition_status" class="form-control" style="background:#fff;">
                    <option value="Excellent">Excellent</option>
                    <option value="Good" selected>Good</option>
                    <option value="Fair">Fair</option>
                    <option value="Poor">Poor</option>
                </select>
              </div>
              <div class="form-group" style="flex:1; margin-bottom:0;">
                <label class="form-label" for="status">Status</label>
                <select id="status" name="status" class="form-control" style="background:#fff;">
                    <option value="Available" selected>Available</option>
                    <option value="Unavailable">Unavailable</option>
                    <option value="Under Maintenance">Under Maintenance</option>
                </select>
              </div>
          </div>

          <div class="form-group">
            <label class="form-label" for="restriction">Borrowing Restriction</label>
            <select id="restriction" name="restriction" class="form-control" style="background:#fff;">
                <option value="None" selected>None (Anyone can borrow)</option>
                <option value="Faculty Approval Required for Students">Faculty Approval Required for Students</option>
                <option value="Faculty Only">Faculty Only</option>
            </select>
          </div>

          <div style="display:flex; justify-content:space-between; align-items:center; margin-top:20px;">
            <button type="submit" name="action" value="delete_equipment" id="deleteBtn" class="btn btn-sm" style="background:#fee2e2; color:#b91c1c; border:1px solid #fecaca; display:none;" onclick="return confirm('Are you sure you want to permanently delete this equipment from the catalog?')">Delete Item</button>
            <div style="display:flex; gap:10px; margin-left:auto;">
              <button type="button" class="btn btn-ghost" onclick="closeEqModal()">Cancel</button>
              <button type="submit" id="saveBtn" class="btn btn-primary">Save Equipment</button>
            </div>
          </div>
        </form>
    </div>
</div>

<script src="<?= BASE_URL ?>assets/js/pages/equipment_admin.js?v=<?= filemtime(__DIR__ . '/../assets/js/pages/equipment_admin.js') ?>"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>














