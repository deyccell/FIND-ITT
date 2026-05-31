<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/middleware/auth.php';
require_once __DIR__ . '/../../src/controllers/ItemController.php';
requireStaff();

$status = $_GET['status'] ?? null;
$items = getItems($status);
$catEmoji = ['Bag / Backpack'=>'💼','Electronics'=>'📱','Accessories / Keys'=>'🔑','ID / Cards'=>'🪪','Clothing'=>'👕','Other'=>'📦'];

if (isset($_GET['delete'])) {
    deleteItem((int)$_GET['delete']);
    header('Location: ' . APP_URL . '/staff/items.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Find It — All Items</title>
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
    
    .brand-dot { width: 70px; height: 70px; border-radius: 16px; background: #f8fafc; border: 2px solid #e2e8f0; display: flex; align-items: center; justify-content: center; flex-shrink: 0; box-shadow: 0 4px 12px rgba(0,0,0,0.08); }
    .brand-dot img { width: 50px; height: 50px; object-fit: contain; }
    .brand-dot-fallback { color: #fff; font-size: 32px; }
    .brand-name { font-size: 1.125rem; font-weight: 700; color: #0f172a; letter-spacing: -0.02em; }
    .brand-role { font-size: 0.75rem; font-weight: 500; color: #64748b; }
    
    .sidebar-nav { flex: 1; padding: 1rem 0.75rem; display: flex; flex-direction: column; gap: 4px; }
    .nav-link { display: flex; align-items: center; gap: 12px; padding: 0.75rem 1rem; border-radius: 10px; font-size: 0.875rem; font-weight: 500; color: #475569; text-decoration: none; transition: all 0.2s ease; }
    .nav-link:hover { background: #f1f5f9; color: #0f172a; }
    .nav-link.active { background: #fff5f5; color: #8b0000; font-weight: 600; }
    .nav-icon { width: 20px; height: 20px; color: #64748b; transition: color 0.2s; display: flex; align-items: center; justify-content: center; }
    .nav-link.active .nav-icon { color: #8b0000; }
    
    .sidebar-footer { padding: 1rem; border-top: 1px solid #f1f5f9; background: #fafafa; }
    .sidebar-user { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }
    .sidebar-avatar { width: 36px; height: 36px; border-radius: 50%; object-fit: cover; border: 2px solid #fff; box-shadow: 0 0 0 1px #e2e8f0; flex-shrink: 0; }
    .sidebar-avatar-fallback { width: 36px; height: 36px; border-radius: 50%; background: #8b0000; display: flex; align-items: center; justify-content: center; color: #fff; font-size: 13px; font-weight: 600; flex-shrink: 0; }
    .sidebar-uname { font-size: 0.875rem; font-weight: 600; color: #1e293b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .sidebar-urole { font-size: 0.75rem; color: #64748b; text-transform: capitalize; }
    .sidebar-logout { display: flex; align-items: center; justify-content: center; gap: 6px; font-size: 0.75rem; font-weight: 600; color: #64748b; padding: 8px 12px; border-radius: 8px; border: 1px solid #e2e8f0; background: #fff; text-decoration: none; transition: all 0.2s; text-align: center; }
    .sidebar-logout:hover { color: #dc2626; background: #fef2f2; border-color: #fecaca; }

    .staff-main { margin-left: 240px; flex: 1; min-width: 0; }
    .staff-content { padding: 2.5rem 3rem; max-width: 1200px; margin: 0 auto; }

    /* ── Typography & Headers ── */
    .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; gap: 1.5rem; }
    .page-header-left { flex: 1; }
    .page-title { font-size: 2rem; font-weight: 700; color: #0f172a; letter-spacing: -0.03em; margin-bottom: 0.25rem; }
    .page-subtitle { font-size: 0.875rem; color: #64748b; }

    /* ── Buttons ── */
    .btn-primary { display: inline-flex; align-items: center; gap: 8px; padding: 0.75rem 1.5rem; background: #8b0000; color: #fff; border: none; border-radius: 10px; font-size: 0.9375rem; font-weight: 600; text-decoration: none; cursor: pointer; transition: all 0.2s ease; box-shadow: 0 2px 8px rgba(139, 0, 0, 0.2); }
    .btn-primary:hover { background: #a52a2a; box-shadow: 0 4px 12px rgba(139, 0, 0, 0.3); }
    .btn-primary:active { transform: scale(0.98); }
    .btn-delete { display: inline-flex; align-items: center; gap: 4px; padding: 0.5rem 1rem; background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; border-radius: 8px; font-size: 0.8125rem; font-weight: 600; text-decoration: none; cursor: pointer; transition: all 0.2s ease; }
    .btn-delete:hover { background: #fecaca; color: #7f1d1d; }

    /* ── Filter Tabs ── */
    .filter-tabs { display: flex; gap: 0.75rem; margin-bottom: 2rem; border-bottom: 1px solid #e2e8f0; padding-bottom: 1rem; flex-wrap: wrap; }
    .filter-tab { padding: 0.75rem 1.25rem; font-size: 0.9375rem; font-weight: 500; color: #64748b; text-decoration: none; border: 1.5px solid transparent; background: white; border-radius: 8px; transition: all 0.2s ease; cursor: pointer; }
    .filter-tab:hover { color: #0f172a; background: #f3f4f6; }
    .filter-tab.active { background: #8b0000; color: #fff; border-color: #8b0000; }

    /* ── Items List ── */
    .items-list { display: flex; flex-direction: column; background: #fff; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 1px 3px rgba(0,0,0,0.02); overflow: hidden; }
    .item-row { display: flex; align-items: center; justify-content: space-between; gap: 1.5rem; padding: 1.25rem 1.5rem; border-bottom: 1px solid #f1f5f9; transition: background 0.2s ease; flex-wrap: wrap; }
    .item-row:last-child { border-bottom: none; }
    .item-row:hover { background: #f8fafc; }
    
    /* ── FIXED ROUNDED THUMBNAILS ── */
    .item-media { flex-shrink: 0; display: flex; align-items: center; justify-content: center; }
    .item-thumb-sm { width: 48px; height: 48px; border-radius: 50%; object-fit: cover; border: 2px solid #fff; box-shadow: 0 0 0 1px #e2e8f0; background: #f8fafc; }
    .item-emoji-sm { font-size: 18px; width: 48px; height: 48px; display: flex; align-items: center; justify-content: center; background: #f1f5f9; border-radius: 50%; border: 1px solid #e2e8f0; box-shadow: inset 0 1px 2px rgba(0,0,0,0.05); }
    
    .item-info { flex: 1; min-width: 200px; }
    .item-name { font-size: 0.9375rem; font-weight: 600; color: #0f172a; margin-bottom: 4px; }
    .item-meta { font-size: 0.8125rem; color: #64748b; display: flex; align-items: center; gap: 8px; }
    .item-tags { font-size: 0.75rem; color: #64748b; margin-top: 4px; }

    /* Status Badges */
    .badge { display: inline-flex; align-items: center; padding: 6px 12px; border-radius: 8px; font-size: 0.75rem; font-weight: 600; text-transform: capitalize; letter-spacing: 0.02em; flex-shrink: 0; }
    .badge-unclaimed { background: #fef3c7; color: #92400e; }
    .badge-claimed { background: #d1fae5; color: #065f46; }
    .badge-pending { background: #fee2e2; color: #991b1b; }

    .empty-text { text-align: center; padding: 4rem 2rem; color: #64748b; font-size: 0.9375rem; }
    .empty-text a { color: #8b0000; text-decoration: none; font-weight: 600; margin-left: 4px; }
    .empty-text a:hover { text-decoration: underline; }

    @media (max-width: 768px) {
      .sidebar { width: 0; transform: translateX(-100%); visibility: hidden; }
      .staff-main { margin-left: 0; }
      .staff-content { padding: 1.5rem 1rem; }
      .page-header { flex-direction: column; align-items: flex-start; }
      .item-row { flex-wrap: wrap; gap: 1rem; }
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
          <span class="brand-dot-fallback">〇</span>
        <?php endif; ?>
      </div>
      <div>
        <p class="brand-name">FIND IT</p>
        <p class="brand-role">Management Hub</p>
      </div>
    </div>
    
    <nav class="sidebar-nav">
      <a href="<?= APP_URL ?>/staff/dashboard.php" class="nav-link">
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
      <a href="<?= APP_URL ?>/staff/items.php" class="nav-link active">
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
        <?php if (isset($_SESSION['user']['avatar']) && $_SESSION['user']['avatar']): ?>
          <img src="<?= htmlspecialchars($_SESSION['user']['avatar']) ?>" class="sidebar-avatar" alt="">
        <?php else: ?>
          <div class="sidebar-avatar-fallback"><?= strtoupper(substr($_SESSION['user']['name'] ?? 'U', 0, 1)) ?></div>
        <?php endif; ?>
        <div style="min-width:0;">
          <p class="sidebar-uname"><?= htmlspecialchars($_SESSION['user']['name'] ?? 'User') ?></p>
          <p class="sidebar-urole"><?= $_SESSION['user']['role'] ?? 'staff' ?></p>
        </div>
      </div>
      <a href="<?= APP_URL ?>/auth/logout.php" class="sidebar-logout">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        </span >
        Sign out
      </a>
    </div>
  </aside>

  <main class="staff-main">
    <div class="staff-content">
      
      <header class="page-header">
        <div class="page-header-left">
          <h1 class="page-title">All items</h1>
          <p class="page-subtitle"><?= count($items) ?> item<?= count($items) !== 1 ? 's' : '' ?> in inventory</p>
        </div>
        <a href="<?= APP_URL ?>/staff/log-item.php" class="btn-primary">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          Log new item
        </a>
      </header>

      <div class="filter-tabs">
        <?php foreach ([''=>'All','unclaimed'=>'Unclaimed','pending'=>'Pending','claimed'=>'Claimed'] as $val => $label): ?>
          <a href="?status=<?= $val ?>" class="filter-tab <?= ($status ?? '') === $val ? 'active' : '' ?>"><?= $label ?></a>
        <?php endforeach; ?>
      </div>

      <?php if (empty($items)): ?>
        <p class="empty-text">No items found. <a href="<?= APP_URL ?>/staff/log-item.php">Log the first one →</a></p>
      <?php else: ?>
        <div class="items-list">
          <?php foreach ($items as $item): ?>
            <div class="item-row">
              <div class="item-media">
                <?php if (!empty($item['image_path'])): ?>
                  <img src="<?= htmlspecialchars($item['image_path']) ?>" alt="" class="item-thumb-sm">
                <?php else: ?>
                  <div class="item-emoji-sm"><?= $catEmoji[$item['category']] ?? '📦' ?></div>
                <?php endif; ?>
              </div>
              <div class="item-info">
                <p class="item-name"><?= htmlspecialchars($item['description']) ?></p>
                <p class="item-meta"><?= htmlspecialchars($item['location_found']) ?> · <?= date('M j, Y', strtotime($item['date_found'])) ?></p>
                <?php if ($item['ai_tags']): ?>
                  <p class="item-tags">🏷 <?= htmlspecialchars($item['ai_tags']) ?></p>
                <?php endif; ?>
              </div>
              <span class="badge badge-<?= $item['status'] ?>"><?= $item['status'] ?></span>
              <button class="btn-delete" onclick="if(confirm('Remove this item?')) { window.location='?delete=<?= $item['id'] ?>'; }">✕ Remove</button>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </main>
</body>
</html>