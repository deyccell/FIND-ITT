<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Security Access Check: Restrict to validated active system administrators
if (!isset($_SESSION['user']['role']) || $_SESSION['user']['role'] !== 'admin') {
    exit('Unauthorized Entry Point Request');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);

    if (!$userId) {
        header('Location: ' . APP_URL . '/admin/dashboard.php?error=failed');
        exit;
    }

    // Protection Check: Confirm target profile record is not an absolute Root Administrator
    $checkStmt = db()->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");
    $checkStmt->execute([$userId]);
    $targetUser = $checkStmt->fetch(PDO::FETCH_ASSOC);

    if (!$targetUser || $targetUser['role'] === 'admin') {
        header('Location: ' . APP_URL . '/admin/dashboard.php?error=protected');
        exit;
    }

    // --- ENGINE ACTION SWITCH BRANCH MATRIX ---
    switch ($action) {
        case 'update_email':
            $email = trim($_POST['email'] ?? '');
            
            // 1. Core security validation: Check school domain suffix matches configuration
            if (!str_ends_with($email, '@' . ALLOWED_EMAIL_DOMAIN)) {
                header('Location: ' . APP_URL . '/admin/dashboard.php?error=domain');
                exit;
            }

            // 2. Collision validation check: Ensure corrected email does not cross paths with another user row
            $duplicateCheck = db()->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $duplicateCheck->execute([$email, $userId]);
            if ($duplicateCheck->fetch()) {
                header('Location: ' . APP_URL . '/admin/dashboard.php?error=exists');
                exit;
            }

            // 3. Update only the email column using a prepared statement placeholder
            $updateStmt = db()->prepare("UPDATE users SET email = ? WHERE id = ?");
            $updateStmt->execute([$email, $userId]);
            
            header('Location: ' . APP_URL . '/admin/dashboard.php?success=updated');
            exit;

        case 'delete_user':
            // Delete profile data safely using a parameterized query
            $deleteStmt = db()->prepare("DELETE FROM users WHERE id = ?");
            $deleteStmt->execute([$userId]);

            header('Location: ' . APP_URL . '/admin/dashboard.php?success=deleted');
            exit;

        default:
            header('Location: ' . APP_URL . '/admin/dashboard.php?error=failed');
            exit;
    }
} else {
    header('Location: ' . APP_URL . '/admin/dashboard.php');
    exit;
}