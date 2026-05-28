<?php require_once __DIR__ . '/../config/config.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>Access Denied</title><link rel="stylesheet" href="<?= APP_URL ?>/css/style.css"></head>
<body class="auth-page">
  <div class="auth-card">
    <div class="auth-logo">🔒</div>
    <h1 class="auth-title">Access Denied</h1>
    <p class="auth-desc">You don't have permission to access this page. This area is for OSAS staff only.</p>
    <a href="<?= APP_URL ?>/student/search.php" class="btn-primary">Go to student search</a>
  </div>
</body>
</html>
