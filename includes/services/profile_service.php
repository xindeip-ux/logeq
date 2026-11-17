<?php
/**
 * Profile Service Layer
 * Handles profile photo uploads/removals, profile updates, password updates, and view data formatting.
 */

function sendProfileJsonError(bool $isAjax, string $error): void {
    if ($isAjax && $error !== '') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $error]);
        exit;
    }
}

function handleProfilePhotoUpload(PDO $pdo, int $uid, array $sessionUser, bool $isAjax): string {
    $uploadDir = __DIR__ . '/../../uploads/profiles';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }

    if (empty($_FILES['profile_photo']) || ($_FILES['profile_photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $err = 'Please select an image file to upload.';
        sendProfileJsonError($isAjax, $err);
        return $err;
    }
    if (($_FILES['profile_photo']['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $err = 'Image upload failed (error code ' . (int)$_FILES['profile_photo']['error'] . ').';
        sendProfileJsonError($isAjax, $err);
        return $err;
    }
    if (($_FILES['profile_photo']['size'] ?? 0) > 3 * 1024 * 1024) {
        $err = 'Profile photo must be 3 MB or smaller.';
        sendProfileJsonError($isAjax, $err);
        return $err;
    }

    $tmpPath = $_FILES['profile_photo']['tmp_name'];
    $imgInfo = @getimagesize($tmpPath);
    $mimeMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    $mime = $imgInfo['mime'] ?? '';
    if (!$imgInfo || !isset($mimeMap[$mime])) {
        $err = 'Only JPG, PNG, WEBP, or GIF images are allowed.';
        sendProfileJsonError($isAjax, $err);
        return $err;
    }

    $ext = $mimeMap[$mime];
    $fileName = 'user_' . $uid . '_' . time() . '.' . $ext;
    $destAbs = $uploadDir . '/' . $fileName;
    $relPath = 'uploads/profiles/' . $fileName;

    if (!@move_uploaded_file($tmpPath, $destAbs)) {
        $err = 'Could not save the uploaded profile photo.';
        sendProfileJsonError($isAjax, $err);
        return $err;
    }

    try {
        $oldStmt = $pdo->prepare('SELECT profile_photo FROM users WHERE id = ?');
        $oldStmt->execute([$uid]);
        $oldRel = (string)$oldStmt->fetchColumn();

        $pdo->prepare('UPDATE users SET profile_photo = ? WHERE id = ?')->execute([$relPath, $uid]);
        $_SESSION['user']['profile_photo'] = $relPath;

        if ($oldRel !== '' && strpos($oldRel, 'uploads/profiles/') === 0 && $oldRel !== $relPath) {
            $oldAbs = __DIR__ . '/../../' . $oldRel;
            if (is_file($oldAbs)) {
                @unlink($oldAbs);
            }
        }

        $okMsg = 'Profile photo updated successfully.';
        $photoUrl = BASE_URL . $relPath . '?v=' . @filemtime($destAbs);
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode([
                'success'   => true,
                'message'   => $okMsg,
                'photo_url' => $photoUrl,
                'initial'   => strtoupper(substr($sessionUser['full_name'] ?? $sessionUser['name'] ?? 'U', 0, 1))
            ]);
            exit;
        }
        header('Location: profile.php?msg=' . urlencode($okMsg));
        exit;
    } catch (Exception $e) {
        if (is_file($destAbs)) {
            @unlink($destAbs);
        }
        $err = formatSafeError($e, 'Failed to update profile photo. Please try again.');
        sendProfileJsonError($isAjax, $err);
        return $err;
    }
}

function handleProfilePhotoRemoval(PDO $pdo, int $uid, array $sessionUser, bool $isAjax): string {
    try {
        $oldStmt = $pdo->prepare('SELECT profile_photo FROM users WHERE id = ?');
        $oldStmt->execute([$uid]);
        $oldRel = (string)$oldStmt->fetchColumn();

        $pdo->prepare('UPDATE users SET profile_photo = NULL WHERE id = ?')->execute([$uid]);
        $_SESSION['user']['profile_photo'] = '';

        if ($oldRel !== '' && strpos($oldRel, 'uploads/profiles/') === 0) {
            $oldAbs = __DIR__ . '/../../' . $oldRel;
            if (is_file($oldAbs)) {
                @unlink($oldAbs);
            }
        }

        $okMsg = 'Profile photo removed.';
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode([
                'success'   => true,
                'message'   => $okMsg,
                'photo_url' => '',
                'initial'   => strtoupper(substr($sessionUser['full_name'] ?? $sessionUser['name'] ?? 'U', 0, 1))
            ]);
            exit;
        }
        header('Location: profile.php?msg=' . urlencode($okMsg));
        exit;
    } catch (Exception $e) {
        $err = formatSafeError($e, 'Failed to remove profile photo. Please try again.');
        sendProfileJsonError($isAjax, $err);
        return $err;
    }
}

function handleProfilePost(?PDO $pdo, int $uid, array $sessionUser): string {
    if (!$pdo || $uid <= 0 || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        return '';
    }
    requireCsrfToken();

    ensureUserProfileSchema($pdo);
    $action = $_POST['action'] ?? '';
    $isAjax = !empty($_POST['ajax']);

    if ($action === 'upload_photo') {
        return handleProfilePhotoUpload($pdo, $uid, $sessionUser, $isAjax);
    }
    if ($action === 'remove_photo') {
        return handleProfilePhotoRemoval($pdo, $uid, $sessionUser, $isAjax);
    }

    if ($action === 'update_profile') {
        $fullName   = trim($_POST['full_name'] ?? '');
        $email      = trim($_POST['email'] ?? '');
        $rawPhone   = preg_replace('/\D+/', '', trim($_POST['phone'] ?? ''));
        if (strpos($rawPhone, '639') === 0 && strlen($rawPhone) >= 12) {
            $rawPhone = substr($rawPhone, 2);
        } elseif (strpos($rawPhone, '09') === 0 && strlen($rawPhone) >= 11) {
            $rawPhone = substr($rawPhone, 1);
        }
        $phone      = ($rawPhone !== '') ? ('+63' . substr($rawPhone, 0, 10)) : '';
        $department = trim($_POST['department'] ?? '');
        $isStudent  = (($sessionUser['role'] ?? '') === 'student');
        $yearLevel  = $isStudent ? trim($_POST['year_level'] ?? '') : '';
        $section    = $isStudent ? trim($_POST['section'] ?? '') : '';
        $error = '';

        if ($fullName === '' || $email === '') {
            $error = 'Full Name and Email Address are required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            try {
                $chk = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id != ?');
                $chk->execute([$email, $uid]);
                if ($chk->fetchColumn()) {
                    $error = 'That email address is already registered to another campus account.';
                } else {
                    $upd = $pdo->prepare('
                        UPDATE users
                        SET full_name = ?, email = ?, phone = ?, department = ?, year_level = ?, section = ?
                        WHERE id = ?
                    ');
                    $upd->execute([
                        $fullName,
                        $email,
                        $phone !== '' ? $phone : null,
                        $department !== '' ? $department : null,
                        $yearLevel !== '' ? $yearLevel : null,
                        $section !== '' ? $section : null,
                        $uid
                    ]);

                    $_SESSION['user']['name']       = $fullName;
                    $_SESSION['user']['full_name']  = $fullName;
                    $_SESSION['user']['email']      = $email;
                    $_SESSION['user']['phone']      = $phone;
                    $_SESSION['user']['department'] = $department;
                    $_SESSION['user']['year_level'] = $yearLevel;
                    $_SESSION['user']['section']    = $section;

                    $okMsg = 'Your profile and contact details have been updated.';
                    if ($isAjax) {
                        header('Content-Type: application/json');
                        echo json_encode([
                            'success' => true,
                            'message' => $okMsg,
                            'profile' => [
                                'full_name'  => $fullName,
                                'initial'    => strtoupper(substr($fullName, 0, 1)),
                                'email'      => $email,
                                'phone'      => $phone !== '' ? $phone : '—',
                                'department' => $department !== '' ? $department : '—'
                            ]
                        ]);
                        exit;
                    }
                    header('Location: profile.php?msg=' . urlencode($okMsg));
                    exit;
                }
            } catch (Exception $e) {
                $error = formatSafeError($e, 'Failed to update profile. Please try again.');
            }
        }

        sendProfileJsonError($isAjax, $error);
        return $error;
    }

    if ($action === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $error = '';

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $error = 'Please fill in all password fields.';
        } elseif (strlen($newPassword) < 6) {
            $error = 'New password must be at least 6 characters long.';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'New password and confirmation do not match.';
        } else {
            try {
                $uStmt = $pdo->prepare('SELECT password FROM users WHERE id = ?');
                $uStmt->execute([$uid]);
                $dbHash = $uStmt->fetchColumn();

                $validCurrent = $dbHash && (password_verify($currentPassword, $dbHash) || $currentPassword === $dbHash);
                if (!$validCurrent) {
                    $error = 'Your current password is incorrect.';
                } else {
                    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                    $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$newHash, $uid]);
                    $okMsg = 'Password changed successfully.';
                    if ($isAjax) {
                        header('Content-Type: application/json');
                        echo json_encode(['success' => true, 'message' => $okMsg]);
                        exit;
                    }
                    header('Location: profile.php?msg=' . urlencode($okMsg));
                    exit;
                }
            } catch (Exception $e) {
                $error = formatSafeError($e, 'Failed to update password. Please try again.');
            }
        }

        sendProfileJsonError($isAjax, $error);
        return $error;
    }

    return '';
}

function loadAndHandleUserProfile(?PDO $pdo, int $uid, array $sessionUser): array {
    $userRow = $sessionUser;
    $sysSettings = getSystemSettings($pdo);
    $stats = ['total' => 0, 'active' => 0, 'returned' => 0, 'penalties' => 0];

    if ($pdo && $uid > 0) {
        ensureUserProfileSchema($pdo);
        $uStmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $uStmt->execute([$uid]);
        $dbU = $uStmt->fetch();
        if ($dbU) {
            $userRow = array_merge($sessionUser, $dbU);
            $userRow['name'] = $dbU['full_name'];
        }
    }

    $profDigits = preg_replace('/\D+/', '', (string)($userRow['phone'] ?? ''));
    if (strpos($profDigits, '639') === 0 && strlen($profDigits) >= 12) {
        $profDigits = substr($profDigits, 2);
    } elseif (strpos($profDigits, '09') === 0 && strlen($profDigits) >= 11) {
        $profDigits = substr($profDigits, 1);
    }
    $profLocalPhone = substr($profDigits, 0, 10);
    $profDisplayPhone = $profLocalPhone !== '' ? ('+63' . $profLocalPhone) : '—';

    $rawPhotoRel = trim((string)($userRow['profile_photo'] ?? ''));
    $hasCustomPhoto = ($rawPhotoRel !== '' && is_file(__DIR__ . '/../../' . $rawPhotoRel));
    $customPhotoUrl = $hasCustomPhoto ? (BASE_URL . $rawPhotoRel . '?v=' . @filemtime(__DIR__ . '/../../' . $rawPhotoRel)) : '';
    $userInitial = strtoupper(substr($userRow['name'] ?? 'U', 0, 1));
    $roleLabel = ($userRow['role'] ?? 'admin') === 'admin' ? 'System Administrator' : ucfirst($userRow['role'] ?? 'User');
    $campusName = $sysSettings['campus_name'] ?? 'USTP Jasaan Campus';
    $officeUnit = $sysSettings['office_unit'] ?? 'Property & Supply Management Unit';
    $academicTerm = ($sysSettings['academic_year'] ?? '2025–2026') . ' • ' . ($sysSettings['semester'] ?? '1st Semester');
    $deptDisplay = !empty($userRow['department']) ? $userRow['department'] : $officeUnit;
    $joinedLabel = !empty($userRow['created_at']) ? date('M j, Y', strtotime($userRow['created_at'])) : 'Active';

    return compact(
        'userRow', 'sysSettings', 'stats', 'profLocalPhone', 'profDisplayPhone',
        'rawPhotoRel', 'hasCustomPhoto', 'customPhotoUrl', 'userInitial',
        'roleLabel', 'campusName', 'officeUnit', 'academicTerm', 'deptDisplay', 'joinedLabel'
    );
}
