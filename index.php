<?php
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/includes/functions.php';

$user = currentUser();
if (!$user) {
    header('Location: ' . BASE_URL . 'auth/login.php');
    exit;
}

$role = $user['role'];
switch ($role) {
    case 'admin':
        header('Location: ' . BASE_URL . 'admin/dashboard.php');
        break;
    case 'student':
        header('Location: ' . BASE_URL . 'student/dashboard.php');
        break;
    case 'faculty':
        header('Location: ' . BASE_URL . 'faculty/dashboard.php');
        break;
    case 'custodian':
        header('Location: ' . BASE_URL . 'custodian/dashboard.php');
        break;
    default:
        header('Location: ' . BASE_URL . 'auth/login.php');
        break;
}
exit;
