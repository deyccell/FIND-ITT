<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/middleware/auth.php';
require_once __DIR__ . '/../../src/controllers/ItemController.php';
requireStaff();

$totalItems   = db()->query("SELECT COUNT(*) FROM items")->fetchColumn();
$unclaimed    = db()->query("SELECT COUNT(*) FROM items WHERE status='unclaimed'")->fetchColumn();
$pendingClaims= db()->query("SELECT COUNT(*) FROM claims WHERE status='pending'")->fetchColumn();
$claimedTotal = db()->query("SELECT COUNT(*) FROM items WHERE status='claimed'")->fetchColumn();
$recentItems  = getItems();
$recentItems  = array_slice($recentItems, 0, 5);

// Minimalist textual fallbacks instead of rigid emojis
$catFallback = [
    'Bag / Backpack'     => 'BAG',
    'Electronics'        => 'ELEC',
    'Accessories / Keys' => 'KEY',
    'ID / Cards'         => 'ID',
    'Clothing'           => 'CLO',
    'Other'              => 'ITEM'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Find It — Staff Dashboard</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= APP_URL ?>/css/style.css">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Inter', system-ui, sans-serif; background: #f8fafc; color: #0f172a; -webkit-font-smoothing: antialiased; }

    /* ── Layout Framework ── */
    .staff-layout { display: flex; min-height: 100vh; }
    
    .sidebar { width: 240px; background: #ffffff; border-right: 1px solid #e2e8f0; display: flex; flex-direction: column; flex-shrink: 0; position: fixed; top: 0; left: 0; height: 100vh; z-index: 10; }
    .sidebar-brand { display: flex; flex-direction: column; align-items: center; gap: 12px; padding: 2rem 1.25rem 1.5rem; border-bottom: 1px solid #f1f5f9; text-align: center; }
    
    .brand-dot { width: 70px; height: 70px; border-radius: 16px; background: #f8fafc; border: 2px solid #e2e8f0; display: flex; align-items: center; justify-content: center; flex-shrink: 0; box-shadow: 0 4px 12px rgba(0,0,0,0.04); }
    .brand-dot img { width: 50px; height: 50px; object-fit: contain; }
    .brand-dot-fallback { color: #8b0000; font-size: 24px; font-weight: 700; letter-spacing: -1px; }
    .brand-name { font-size: 1.125rem; font-weight: 700; color: #0f172a; letter-spacing: -0.02em; text-transform: uppercase; }
    .brand-role { font-size: 0.75rem; font-weight: 500; color: #64748b; }
    
    .sidebar-nav { flex: 1; padding: 1rem 0.75rem; display: flex; flex-direction: column; gap: 4px; }
    .nav-link { display: flex; align-items: center; gap: 12px; padding: 0.75rem 1rem; border-radius: 10px; font-size: 0.875rem; font-weight: 500; color: #475569; text-decoration: none; transition: all 0.2s ease; }
    .nav-link:hover { background: #f1f5f9; color: #0f172a; }
    .nav-link.active { background: #fff5f5; color: #8b0000; font-weight: 600; }
    .nav-icon { width: 20px; height: 20px; color: #64748b; transition: color 0.2s; display: flex; align-items: center; justify-content: center; }
    .nav-link.active .nav-icon { color: #8b0000; }
    
    .sidebar-footer { padding: 1rem; border-top: 1px solid #f1f5f9; background: #fafafa; }
    .sidebar-user { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; }
    .sidebar-avatar { width: 36px; height: 36px; border-radius: 50%; object-fit: cover; border: 2px solid #fff; box-shadow: 0 0 0 1px #e2e8f0; flex-shrink: 0; display: block; }
    .sidebar-avatar-fallback { width: 36px; height: 36px; min-width: 36px; border-radius: 50%; background: #8b0000; display: flex; align-items: center; justify-content: center; color: #fff; font-size: 13px; font-weight: 600; text-transform: uppercase; }
    .sidebar-uname { font-size: 0.875rem; font-weight: 600; color: #1e293b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .sidebar-urole { font-size: 0.75rem; color: #64748b; text-transform: capitalize; }
    .sidebar-logout { display: flex; align-items: center; justify-content: center; gap: 6px; font-size: 0.75rem; font-weight: 600; color: #64748b; padding: 8px 12px; border-radius: 8px; border: 1px solid #e2e8f0; background: #fff; text-decoration: none; transition: all 0.2s; text-align: center; }
    .sidebar-logout:hover { color: #dc2626; background: #fef2f2; border-color: #fecaca; }

    .staff-main { margin-left: 240px; flex: 1; min-width: 0; }
    .staff-content { padding: 2.5rem 3rem; max-width: 1200px; margin: 0 auto; }

    /* ── Typography & Headers ── */
    .page-header { margin-bottom: 2rem; }
    .page-title { font-size: 2rem; font-weight: 700; color: #0f172a; letter-spacing: -0.03em; }
    .page-subtitle { font-size: 0.875rem; color: #64748b; margin-top: 4px; }

    /* ── Metrics Cards ── */
    .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1.25rem; margin-bottom: 2.5rem; }
    .stat-card { background: #fff; border-radius: 16px; padding: 1.5rem; border: 1px solid #e2e8f0; box-shadow: 0 1px 3px rgba(0,0,0,0.01); position: relative; overflow: hidden; display: flex; flex-direction: column; justify-content: space-between; }
    .stat-card::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 4px; background: transparent; }
    
    .stat-card.sc-total::before { background: #64748b; }
    .stat-card.sc-unclaimed::before { background: #f59e0b; }
    .stat-card.sc-pending::before { background: #ef4444; }
    .stat-card.sc-claimed::before { background: #10b981; }

    .stat-label { font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b; margin-bottom: 12px; }
    .stat-num { font-size: 2.25rem; font-weight: 700; color: #0f172a; line-height: 1; letter-spacing: -0.03em; }

    /* ── System Actions & Banners ── */
    .alert-warning { background: #fffbeb; border: 1px solid #fde68a; border-radius: 14px; padding: 1rem 1.25rem; font-size: 0.875rem; color: #78350f; display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 2.5rem; box-shadow: 0 1px 2px rgba(0,0,0,0.01); }
    .alert-message { display: flex; align-items: center; gap: 10px; }
    .alert-indicator { background: #f59e0b; color: #fff; font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 20px; text-transform: uppercase; }
    .alert-warning a { background: #78350f; color: #fff; padding: 6px 14px; border-radius: 8px; text-decoration: none; font-weight: 600; font-size: 0.8125rem; transition: background 0.2s; }
    .alert-warning a:hover { background: #451a03; }

    /* ── Sections Content ── */
    .section-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 1.25rem; }
    .section-title { font-size: 1.25rem; font-weight: 700; color: #0f172a; letter-spacing: -0.02em; }
    .link-sm { font-size: 0.875rem; color: #8b0000; text-decoration: none; font-weight: 600; display: flex; align-items: center; gap: 4px; transition: color 0.2s; }
    .link-sm:hover { color: #a52a2a; }

    /* ── Data Record Displays ── */
    .items-container { background: #fff; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 1px 3px rgba(0,0,0,0.01); overflow: hidden; }
    .item-row { display: flex; align-items: center; justify-content: space-between; gap: 1.5rem; padding: 1.25rem 1.5rem; border-bottom: 1px solid #f1f5f9; transition: background 0.2s ease; }
    .item-row:last-child { border-bottom: none; }
    .item-row:hover { background: #f8fafc; }
    
    /* Elegant rounded frame properties synchronized with your profile design rules */
    .item-media { flex-shrink: 0; display: flex; align-items: center; justify-content: center; }
    .item-thumb-sm { width: 48px; height: 48px; border-radius: 50%; object-fit: cover; border: 2px solid #fff; box-shadow: 0 0 0 1px #e2e8f0; background: #f8fafc; }
    .item-fallback-box { font-size: 10px; font-weight: 700; width: 48px; height: 48px; display: flex; align-items: center; justify-content: center; background: #f1f5f9; color: #475569; border-radius: 50%; text-transform: uppercase; border: 1px solid #e2e8f0; box-shadow: inset 0 1px 2px rgba(0,0,0,0.05); letter-spacing: 0.5px; }
    
    .item-info { flex: 1; min-width: 0; }
    .item-name { font-size: 0.9375rem; font-weight: 600; color: #0f172a; margin-bottom: 4px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .item-meta { font-size: 0.8125rem; color: #64748b; display: flex; align-items: center; gap: 8px; }
    .item-meta-separator { color: #cbd5e1; }

    /* Status Badges */
    .badge { display: inline-flex; align-items: center; padding: 6px 12px; border-radius: 8px; font-size: 0.75rem; font-weight: 600; text-transform: capitalize; letter-spacing: 0.02em; }
    .badge-unclaimed { background: #fef3c7; color: #92400e; }
    .badge-claimed { background: #d1fae5; color: #065f46; }
    .badge-pending { background: #fee2e2; color: #991b1b; }

    .empty-text { text-align: center; padding: 4rem 2rem; color: #64748b; font-size: 0.9375rem; }
    .empty-text a { color: #8b0000; text-decoration: none; font-weight: 600; margin-left: 4px; }
    .empty-text a:hover { text-underline-position: under; text-decoration: underline; }

    @media (max-width: 768px) {
      .sidebar { width: 0; transform: translateX(-100%); visibility: hidden; }
      .staff-main { margin-left: 0; }
      .staff-content { padding: 1.5rem 1rem; }
      .stats-grid { grid-template-columns: 1fr; }
      .item-row { flex-wrap: wrap; gap: 1rem; }
      .badge { margin-left: auto; }
    }
  </style>
</head>
<body class="staff-layout">

  <aside class="sidebar">
    <div class="sidebar-brand">
      <div class="brand-dot">
        <?php if (file_exists(__DIR__ . '/../assets/Logo.png')): ?>
          <img src="<?= APP_URL ?>/assets/Logo.png" alt="Logo">
        <?php else: ?>
          <span class="brand-dot-fallback">FI</span>
        <?php endif; ?>
      </div>
      <div>
        <p class="brand-name">Find It</p>
        <p class="brand-role">Management Hub</p>
      </div>
    </div>
    
    <nav class="sidebar-nav">
      <a href="<?= APP_URL ?>/staff/dashboard.php" class="nav-link active">
        <span class="nav-icon">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>
        </span> 
        Dashboard
      </a>
      <a href="<?= APP_URL ?>/staff/log-item.php" class="nav-link">
        <span class="nav-icon">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        </span> 
        Log Item
      </a>
      <a href="<?= APP_URL ?>/staff/items.php" class="nav-link">
        <span class="nav-icon">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
        </span> 
        All Items
      </a>
      <a href="<?= APP_URL ?>/staff/claims.php" class="nav-link">
        <span class="nav-icon">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
        </span> 
        Claims
      </a>
    </nav>
    
    <div class="sidebar-footer">
      <div class="sidebar-user">
        <?php if (!empty($_SESSION['user']['avatar'])): ?>
          <img src="<?= htmlspecialchars($_SESSION['user']['avatar']) ?>" 
               class="sidebar-avatar" 
               referrerpolicy="no-referrer" 
               alt="Profile Picture">
        <?php else: ?>
          <div class="sidebar-avatar-fallback">
            <?= strtoupper(substr($_SESSION['user']['name'] ?? 'U', 0, 1)) ?>
          </div>
        <?php endif; ?>
        <div style="min-width:0;">
          <p class="sidebar-uname"><?= htmlspecialchars($_SESSION['user']['name'] ?? 'User') ?></p>
          <p class="sidebar-urole"><?= htmlspecialchars($_SESSION['user']['role'] ?? 'staff') ?></p>
        </div>
      </div>
      <a href="<?= APP_URL ?>/auth/logout.php" class="sidebar-logout">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        Sign out
      </a>
    </div>
  </aside>

  <main class="staff-main">
    <div class="staff-content">
      
      <header class="page-header">
        <h1 class="page-title">Dashboard</h1>
        <p class="page-subtitle">Overview of inventory activity statistics and updates.</p>
      </header>

      <section class="stats-grid">
        <div class="stat-card sc-total"><p class="stat-label">Total items</p><p class="stat-num"><?= $totalItems ?></p></div>
        <div class="stat-card sc-unclaimed"><p class="stat-label">Unclaimed</p><p class="stat-num"><?= $unclaimed ?></p></div>
        <div class="stat-card sc-pending"><p class="stat-label">Pending claims</p><p class="stat-num"><?= $pendingClaims ?></p></div>
        <div class="stat-card sc-claimed"><p class="stat-label">Claimed</p><p class="stat-num"><?= $claimedTotal ?></p></div>
      </section>

      <?php if ($pendingClaims > 0): ?>
        <div class="alert-warning">
          <div class="alert-message">
            <span class="alert-indicator">Action Required</span>
            <span>You have <strong><?= $pendingClaims ?> pending claim<?= $pendingClaims > 1 ? 's' : '' ?></strong> waiting for review.</span>
          </div>
          <a href="<?= APP_URL ?>/staff/claims.php">Review Now</a>
        </div>
      <?php endif; ?>

      <div class="section-header">
        <h2 class="section-title">Recent items</h2>
        <a href="<?= APP_URL ?>/staff/items.php" class="link-sm">
          View all 
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
        </a>
      </div>

      <div class="items-container">
        <?php foreach ($recentItems as $item): ?>
          <div class="item-row">
            <div class="item-media">
              <?php if (!empty($item['image_path'])): ?>
                <img src="<?= htmlspecialchars($item['image_path']) ?>" alt="Item Image" class="item-thumb-sm">
              <?php else: ?>
                <div class="item-fallback-box">
                  <?= htmlspecialchars($catFallback[$item['category']] ?? 'ITEM') ?>
                </div>
              <?php endif; ?>
            </div>
            <div class="item-info">
              <p class="item-name"><?= htmlspecialchars($item['description']) ?></p>
              <div class="item-meta">
                <span><?= htmlspecialchars($item['location_found']) ?></span>
                <span class="item-meta-separator">•</span>
                <span><?= date('M j, Y', strtotime($item['date_found'])) ?></span>
              </div>
            </div>
            <span class="badge badge-<?= htmlspecialchars($item['status']) ?>"><?= htmlspecialchars($item['status']) ?></span>
          </div>
        <?php endforeach; ?>
        
        <?php if (empty($recentItems)): ?>
          <p class="empty-text">No items logged yet. <a href="<?= APP_URL ?>/staff/log-item.php">Log the first one →</a></p>
        <?php endif; ?>
      </div>
      
    </div>
  </main>
</body>
</html>