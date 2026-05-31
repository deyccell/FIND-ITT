<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/middleware/auth.php';

// Ensure they are actually logged in to see this notice
if (session_status() === PHP_SESSION_NONE) session_start();

$user = getCurrentUser();

// Guard clause: If they aren't suspended, boot them back to safety
if (!$user || ($user['status'] ?? 'active') !== 'suspended') {
    header("Location: " . APP_URL . "/student/search.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Access Restricted — FIND IT</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    body {
      margin: 0;
      padding: 0;
      font-family: 'Inter', sans-serif;
      background-color: #f8fafc;
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: 100vh;
      color: #0f172a;
    }
    .notice-card {
      background: #ffffff;
      padding: 40px 32px;
      border-radius: 24px;
      box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.03);
      border: 1px solid #eef2f6;
      max-width: 440px;
      width: 100%;
      text-align: center;
      box-sizing: border-box;
    }
    .icon-wrapper {
      background: #fdf2f2;
      color: #dc2626;
      width: 64px;
      height: 64px;
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 0 auto 24px;
    }
    .notice-title {
      font-size: 20px;
      font-weight: 700;
      margin: 0 0 12px 0;
      letter-spacing: -0.4px;
    }
    .notice-desc {
      font-size: 14px;
      color: #64748b;
      line-height: 1.6;
      margin: 0 0 28px 0;
    }
    .btn-logout {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      background: #7f1d1d;
      color: #ffffff;
      text-decoration: none;
      font-weight: 500;
      font-size: 14px;
      padding: 12px 24px;
      border-radius: 10px;
      width: 100%;
      box-sizing: border-box;
      transition: background 0.2s ease;
    }
    .btn-logout:hover {
      background: #6b1717;
    }
  </style>
</head>
<body>

  <div class="notice-card">
    <div class="icon-wrapper">
      <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
        <line x1="12" y1="8" x2="12" y2="12"/>
        <line x1="12" y1="16" x2="12.01" y2="16"/>
      </svg>
    </div>
    
    <h1 class="notice-title">Account Restricted</h1>
    <p class="notice-desc">
      Hi <strong><?= htmlspecialchars($user['name'] ?? 'Student') ?></strong>, your student portal privileges have been temporarily suspended by the administration due to repeated unverified or false item claims.
    </p>
    
    <a href="<?= APP_URL ?>/auth/logout.php" class="btn-logout">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
      Sign out of Account
    </a>
  </div>

</body>
</html>