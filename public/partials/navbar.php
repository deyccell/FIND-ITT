<?php $user = getCurrentUser(); ?>
<nav class="navbar">
  <div class="navbar-brand">
    <span class="brand-icon">〇</span>
    <span class="brand-name">Find It</span>
    <span class="brand-sub">OSAS Lost &amp; Found</span>
  </div>
  <div class="navbar-links">
    <a href="<?= APP_URL ?>/student/search.php" class="nav-link <?= strpos($_SERVER['PHP_SELF'], 'search') !== false ? 'active' : '' ?>">Search</a>
    <a href="<?= APP_URL ?>/student/my-claims.php" class="nav-link <?= strpos($_SERVER['PHP_SELF'], 'my-claims') !== false ? 'active' : '' ?>">My Claims</a>
  </div>
  <div class="navbar-user">
    <?php if ($user['avatar']): ?>
      <img src="<?= htmlspecialchars($user['avatar']) ?>" alt="" class="avatar-sm">
    <?php endif; ?>
    <span class="user-name"><?= htmlspecialchars($user['name']) ?></span>
    <a href="<?= APP_URL ?>/auth/logout.php" class="nav-link">Sign out</a>
  </div>
</nav>
