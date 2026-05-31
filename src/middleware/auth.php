<?php
require_once __DIR__ . '/../../config/config.php';

$user = getCurrentUser();

// Block suspended accounts instantly
if (($user['status'] ?? 'active') === 'suspended') {
    // Destroy session or just redirect to a landing restriction notice page
    header("Location: " . APP_URL . "/auth/suspended-notice.php");
    exit();
}

function getCurrentUser(): ?array {
    return $_SESSION['user'] ?? null;
}

function requireLogin(): void {
    if (!getCurrentUser()) {
        header('Location: ' . APP_URL . '/auth/login.php');
        exit;
    }
}

function requireStaff(): void {
    requireLogin();
    $user = getCurrentUser();
    if (!in_array($user['role'], ['staff', 'admin'])) {
        http_response_code(403);
        include __DIR__ . '/../../public/403.php';
        exit;
    }
}

function requireAdmin(): void {
    requireLogin();
    $user = getCurrentUser();
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        include __DIR__ . '/../../public/403.php';
        exit;
    }
}

function isStaff(): bool {
    $user = getCurrentUser();
    return $user && in_array($user['role'], ['staff', 'admin']);
}
