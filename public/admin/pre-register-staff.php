<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 🔒 FIXED SESSION ACCESS GUARD: Match the nested ['user']['role'] matrix layout
if (!isset($_SESSION['user']['role']) || $_SESSION['user']['role'] !== 'admin') {
    exit('Unauthorized');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);

    // Check domain again for security
    if (!str_ends_with($email, '@' . ALLOWED_EMAIL_DOMAIN)) {
        header('Location: ' . APP_URL . '/admin/dashboard.php?error=domain');
        exit;
    }

    // Check if user already exists using your db() connection helper engine
    $check = db()->prepare("SELECT id FROM users WHERE email = ?");
    $check->execute([$email]);
    
    if ($check->fetch()) {
        header('Location: ' . APP_URL . '/admin/dashboard.php?error=exists');
        exit;
    }

    // Insert as 'Pending Registration' with staff privileges matrix
    $stmt = db()->prepare("INSERT INTO users (email, name, role) VALUES (?, 'Pending Registration', 'staff')");
    $stmt->execute([$email]);
}

header('Location: ' . APP_URL . '/admin/dashboard.php?success=registered');
exit;