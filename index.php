<?php
require_once __DIR__ . '/public/index.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../src/middleware/auth.php';

$user = getCurrentUser() ?? ($_SESSION['user'] ?? null);

if (!$user) {
    header('Location: ' . APP_URL . '/auth/login.php');
    exit;
}

if ($user['role'] === 'admin') {
    header('Location: ' . APP_URL . '/admin/dashboard.php');
} elseif ($user['role'] === 'staff') {
    header('Location: ' . APP_URL . '/staff/dashboard.php');
} else {
    header('Location: ' . APP_URL . '/student/search.php');
}
exit;