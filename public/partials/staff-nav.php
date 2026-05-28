<?php $user = getCurrentUser(); $self = $_SERVER['PHP_SELF']; ?>
<aside class="staff-sidebar">
  <div class="sidebar-brand">
    <span class="brand-icon">〇</span>
    <div>
      <p class="brand-name">Find It</p>
      <p class="brand-role">OSAS Staff</p>
    </div>
  </div>
  <nav class="sidebar-nav">
    <a href="<?= APP_URL ?>/staff/dashboard.php" class="sidebar-link <?= strpos($self,'dashboard') !== false ? 'active' : '' ?>">⊞ Dashboard</a>
    <a href="<?= APP_URL ?>/staff/log-item.php" class="sidebar-link <?= strpos($self,'log-item') !== false ? 'active' : '' ?>">+ Log Item</a>
    <a href="<?= APP_URL ?>/staff/items.php" class="sidebar-link <?= strpos($self,'items') !== false && strpos($self,'log') === false ? 'active' : '' ?>">☰ All Items</a>
    <a href="<?= APP_URL ?>/staff/claims.php" class="sidebar-link <?= strpos($self,'claims') !== false ? 'active' : '' ?>">✓ Claims</a>
    <?php if ($user['role'] === 'admin'): ?>
    <a href="<?= APP_URL ?>/staff/users.php" class="sidebar-link <?= strpos($self,'users') !== false ? 'active' : '' ?>">👥 Users</a>
    <?php endif; ?>
  </nav>
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <?php if ($user['avatar']): ?>
        <img src="<?= htmlspecialchars($user['avatar']) ?>" alt="" class="avatar-sm">
      <?php endif; ?>
      <div class="sidebar-user-info">
        <p class="user-name"><?= htmlspecialchars($user['name']) ?></p>
        <p class="user-role"><?= ucfirst($user['role']) ?></p>
      </div>
    </div>
    <a href="<?= APP_URL ?>/auth/logout.php" class="sidebar-logout">Sign out</a>
  </div>
</aside>
