<?php
ob_start(); // Buffer all output so stray PHP notices don't corrupt JSON responses
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/middleware/auth.php';
require_once __DIR__ . '/../../src/controllers/ClaimController.php';

/* ───────────────── AJAX REVIEW — intercept BEFORE requireStaff() so auth
   redirects never corrupt the JSON response payload ───────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    ob_end_clean();              // ① Fully close & discard the outer buffer
    ini_set('display_errors', 0); // ② Prevent PHP notices/warnings from injecting HTML
    ob_start();                  // ③ Fresh inner buffer — traps any stray output below

    header('Content-Type: application/json');

    // Auth guard: return 401 JSON instead of HTML redirect if session is gone
    $user = getCurrentUser();
    if (!$user || !in_array($user['role'], ['staff', 'admin'])) {
        ob_end_clean();
        http_response_code(401);
        echo json_encode(['error' => 'Session expired. Please refresh and log in again.']);
        exit;
    }

    $body = json_decode(file_get_contents('php://input'), true);
    if (!isset($body['claim_id'], $body['decision'])) {
        ob_end_clean();
        http_response_code(400);
        echo json_encode(['error' => 'Invalid request payload.']);
        exit;
    }

    try {
        reviewClaim((int)$body['claim_id'], $body['decision'], $body['staff_notes'] ?? null, $user['id']);
        ob_end_clean(); // ④ Discard any stray output captured during reviewClaim()
        echo json_encode(['ok' => true]);
    } catch (Throwable $e) {
        ob_end_clean();
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

requireStaff();

$user = getCurrentUser();
$statusFilter = $_GET['status'] ?? 'pending';

// Pagination Configuration
$itemsPerPage = 10;
$currentPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($currentPage - 1) * $itemsPerPage;

$totalClaims = getClaimsCount($statusFilter);
$totalPages = max(1, ceil($totalClaims / $itemsPerPage));
$claims = getClaims($statusFilter, $itemsPerPage, $offset);

// Select active claim for the detail pane (default to first one in the list)
$activeClaimId = isset($_GET['claim_id']) ? (int)$_GET['claim_id'] : ($claims[0]['id'] ?? null);
$activeClaim = null;
if ($activeClaimId) {
    foreach ($claims as $c) {
        if ($c['id'] === $activeClaimId) {
            $activeClaim = $c;
            break;
        }
    }
    // Fallback query if active ID isn't on current page pagination slice
    if (!$activeClaim && $activeClaimId) {
        $activeClaim = getClaim($activeClaimId);
    }
}

$catEmoji = [
    'Bag / Backpack'      => '[BAG]',
    'Electronics'         => '[ELC]',
    'Accessories / Keys'  => '[KEY]',
    'ID / Cards'          => '[ID]',
    'Clothing'            => '[CLO]',
    'Other'               => '[BOX]'
];

$confColor = [
    'high'   => 'conf-high',
    'medium' => 'conf-medium',
    'low'    => 'conf-low'
];


?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>FIND IT — Claims Review</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= APP_URL ?>/css/style.css">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Inter', system-ui, sans-serif; background: #f8fafc; color: #0f172a; -webkit-font-smoothing: antialiased; }

    .staff-layout { display: flex; min-height: 100vh; }
    
    .sidebar { width: 240px; background: #ffffff; border-right: 1px solid #e2e8f0; display: flex; flex-direction: column; flex-shrink: 0; position: fixed; top: 0; left: 0; height: 100vh; z-index: 10; }
    .sidebar-brand { display: flex; flex-direction: column; align-items: center; gap: 12px; padding: 2rem 1.25rem 1.5rem; border-bottom: 1px solid #f1f5f9; text-align: center; }
    .brand-dot { width: 70px; height: 70px; border-radius: 16px; background: #f8fafc; border: 2px solid #e2e8f0; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 12px rgba(0,0,0,0.08); }
    .brand-dot img { width: 50px; height: 50px; object-fit: contain; }
    .brand-name { font-size: 1.125rem; font-weight: 700; color: #0f172a; letter-spacing: -0.02em; }
    .brand-role { font-size: 0.75rem; font-weight: 500; color: #64748b; }
    
    .sidebar-nav { flex: 1; padding: 1rem 0.75rem; display: flex; flex-direction: column; gap: 4px; }
    .nav-link { display: flex; align-items: center; gap: 12px; padding: 0.75rem 1rem; border-radius: 10px; font-size: 0.875rem; font-weight: 500; color: #475569; text-decoration: none; transition: all 0.2s ease; }
    .nav-link:hover { background: #f1f5f9; color: #0f172a; }
    .nav-link.active { background: #fff5f5; color: #8b0000; font-weight: 600; }
    .nav-icon { width: 20px; height: 20px; color: #64748b; display: flex; align-items: center; justify-content: center; }
    .nav-link.active .nav-icon { color: #8b0000; }
    
    .sidebar-footer { padding: 1rem; border-top: 1px solid #f1f5f9; background: #fafafa; }
    .sidebar-user { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }
    .sidebar-avatar { width: 36px; height: 36px; border-radius: 50%; object-fit: cover; }
    .sidebar-uname { font-size: 0.875rem; font-weight: 600; color: #1e293b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .sidebar-urole { font-size: 0.75rem; color: #64748b; }
    .sidebar-logout { display: flex; align-items: center; justify-content: center; gap: 6px; font-size: 0.75rem; font-weight: 600; color: #64748b; padding: 8px 12px; border-radius: 8px; border: 1px solid #e2e8f0; background: #fff; text-decoration: none; transition: all 0.2s; }
    .sidebar-logout:hover { color: #dc2626; background: #fef2f2; border-color: #fecaca; }

    .staff-main { margin-left: 240px; flex: 1; min-width: 0; display: flex; flex-direction: column; height: 100vh; }
    .staff-header-section { padding: 2rem 2.5rem 1rem; flex-shrink: 0; background: #f8fafc; }
    .page-title { font-size: 1.75rem; font-weight: 700; color: #0f172a; letter-spacing: -0.03em; margin-bottom: 0.25rem; }
    .page-subtitle { font-size: 0.875rem; color: #64748b; margin-bottom: 1.5rem; }

    /* Filter Tabs */
    .filter-tabs { display: flex; gap: 8px; margin-bottom: 1rem; }
    .filter-tab { padding: 0.5rem 1rem; border-radius: 8px; text-decoration: none; font-size: 0.875rem; font-weight: 600; color: #64748b; background: #fff; border: 1px solid #e2e8f0; transition: all 0.2s; }
    .filter-tab:hover { border-color: #cbd5e1; color: #0f172a; }
    .filter-tab.active { background: #fff5f5; color: #8b0000; border-color: #8b0000; }

    /* Master-Detail Triage Layout Workspace Splitter */
    .workspace-splitter { display: flex; flex: 1; min-height: 0; border-top: 1px solid #e2e8f0; background: #ffffff; }
    
    /* Left Feed Menu */
    .master-feed { width: 380px; flex-shrink: 0; border-right: 1px solid #e2e8f0; display: flex; flex-direction: column; background: #fff; height: 100%; }
    .feed-scrollable { flex: 1; overflow-y: auto; padding: 1rem; display: flex; flex-direction: column; gap: 8px; }
    
    .feed-item-card { display: flex; gap: 12px; padding: 1rem; border-radius: 12px; border: 1px solid #e2e8f0; background: #fff; text-decoration: none; color: inherit; transition: all 0.2s ease; cursor: pointer; align-items: center; }
    .feed-item-card:hover { background: #f8fafc; border-color: #cbd5e1; }
    .feed-item-card.active { background: #fff5f5; border-color: #8b0000; box-shadow: 0 2px 8px rgba(139,0,0,0.04); }
    
    .item-thumb-sm, .item-emoji-sm { width: 46px; height: 46px; border-radius: 8px; flex-shrink: 0; }
    .item-thumb-sm { object-fit: cover; border: 1px solid #e2e8f0; }
    .item-emoji-sm { display: flex; align-items: center; justify-content: center; font-size: 20px; background: #f1f5f9; }
    
    .feed-meta-block { flex: 1; min-width: 0; }
    .feed-item-title { font-size: 0.875rem; font-weight: 700; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .feed-claimant-name { font-size: 0.8125rem; color: #64748b; margin-top: 2px; }
    
    .feed-badge-col { display: flex; flex-direction: column; align-items: flex-end; gap: 6px; flex-shrink: 0; }
    .match-pill { font-size: 0.75rem; font-weight: 700; background: #fef3c7; color: #92400e; padding: 2px 6px; border-radius: 4px; }

    /* Right Triage Canvas Workspace View */
    .detail-canvas { flex: 1; overflow-y: auto; background: #f8fafc; padding: 2rem; display: flex; flex-direction: column; justify-content: flex-start; }
    .workspace-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 2rem; box-shadow: 0 4px 20px rgba(0,0,0,0.02); max-width: 800px; width: 100%; margin: 0 auto; display: flex; flex-direction: column; gap: 1.5rem; }

    /* Components Styling */
    .claim-header { display: flex; gap: 1.25rem; align-items: center; border-bottom: 1px solid #f1f5f9; padding-bottom: 1.25rem; }
    .item-thumb-lg { width: 64px; height: 64px; border-radius: 12px; object-fit: cover; border: 1px solid #e2e8f0; }
    .item-emoji-lg { width: 64px; height: 64px; border-radius: 12px; background: #f1f5f9; display: flex; align-items: center; justify-content: center; font-size: 28px; }
    .canvas-title { font-size: 1.25rem; font-weight: 700; color: #0f172a; }
    .canvas-subtitle { font-size: 0.875rem; color: #64748b; margin-top: 2px; }
    
    .badge { padding: 4px 10px; border-radius: 6px; font-size: 0.75rem; font-weight: 700; text-transform: capitalize; margin-left: auto; }
    .badge-pending { background: #fee2e2; color: #991b1b; }
    .badge-approved { background: #dcfce7; color: #166534; }
    .badge-rejected { background: #f1f5f9; color: #475569; }

    .claim-section { display: flex; flex-direction: column; gap: 0.5rem; }
    .section-label { font-size: 0.75rem; font-weight: 700; text-transform: uppercase; color: #64748b; letter-spacing: 0.05em; }

    .claimant-box { display: flex; align-items: center; gap: 0.75rem; background: #f8fafc; border-radius: 12px; padding: 0.875rem; border: 1px solid #f1f5f9; }
    .avatar-sm { width: 38px; height: 38px; border-radius: 50%; object-fit: cover; }
    .claimant-title { font-size: 0.9rem; font-weight: 700; color: #0f172a; }
    .claimant-meta { font-size: 0.75rem; color: #64748b; }

    .verify-box { background: #f8fafc; border-radius: 12px; padding: 1.25rem; border: 1px solid #f1f5f9; display: flex; flex-direction: column; gap: 0.875rem; }
    .verify-label { font-size: 0.8125rem; font-weight: 600; color: #334155; }
    .verify-question, .verify-answer { background: #fff; border-radius: 8px; padding: 0.875rem; font-size: 0.9rem; line-height: 1.5; border: 1px solid #e2e8f0; }
    .verify-question { border-left: 4px solid #8b0000; color: #1e293b; }
    .verify-answer { border-left: 4px solid #10b981; font-weight: 500; color: #0f172a; }

    .conf-badge { display: inline-flex; align-items: center; padding: 6px 12px; border-radius: 6px; font-size: 0.75rem; font-weight: 700; align-self: flex-start; }
    .conf-high { background: #dcfce7; color: #166534; }
    .conf-medium { background: #fef3c7; color: #92400e; }
    .conf-low { background: #fee2e2; color: #991b1b; }

    .input-notes { width: 100%; padding: 0.875rem 1rem; border: 1px solid #e2e8f0; border-radius: 8px; font-size: 0.9rem; font-family: inherit; margin-top: 4px; }
    .input-notes:focus { outline: none; border-color: #8b0000; box-shadow: 0 0 0 3px rgba(139, 0, 0, 0.1); }
    
    .action-buttons { display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; margin-top: 0.5rem; }
    .btn-approve, .btn-reject { border: none; padding: 0.875rem; border-radius: 8px; font-size: 0.9rem; font-weight: 700; cursor: pointer; color: #fff; transition: all 0.2s; text-align: center; }
    .btn-approve { background: #10b981; }
    .btn-approve:hover { background: #059669; }
    .btn-reject { background: #ef4444; }
    .btn-reject:hover { background: #dc2626; }

    /* History Table View Layout styling */
    .table-container-full { padding: 0 2.5rem 2rem; overflow-y: auto; flex: 1; }
    .table-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.01); }
    .history-table { width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9375rem; }
    .history-table th { background: #f8fafc; padding: 1rem 1.5rem; font-weight: 600; color: #475569; font-size: 0.8125rem; text-transform: uppercase; border-bottom: 1px solid #e2e8f0; letter-spacing: 0.05em; }
    .history-table td { padding: 1.25rem 1.5rem; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
    
    .table-item-cell { display: flex; align-items: center; gap: 12px; }
    .table-claimant-info { font-size: 0.8125rem; color: #64748b; margin-top: 2px; }
    .staff-notes-hint { font-size: 0.8125rem; color: #64748b; font-style: italic; max-width: 260px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

    /* Feed Pagination Mini layout */
    .feed-pagination { padding: 0.875rem; border-top: 1px solid #e2e8f0; background: #f8fafc; display: flex; justify-content: space-between; align-items: center; }
    .mini-p-btn { text-decoration: none; font-size: 0.75rem; font-weight: 700; color: #475569; padding: 4px 10px; border: 1px solid #e2e8f0; background: #fff; border-radius: 6px; }
    .mini-p-btn.disabled { opacity: 0.4; pointer-events: none; }
    .mini-p-info { font-size: 0.75rem; color: #64748b; font-weight: 500; }

    .empty-text { text-align: center; padding: 5rem 1rem; color: #64748b; font-size: 0.9375rem; background: #fff; border-radius: 16px; border: 1px solid #e2e8f0; width: 100%; }
    .select-prompt { display: flex; align-items: center; justify-content: center; height: 100%; color: #64748b; font-style: italic; font-size: 0.9375rem; }
  
    /* Interactive Hidden Identifier Reveal Component */
    .truth-reveal-container {
        margin: 4px 0 10px 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .truth-toggle-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: #f1f5f9;
        border: 1px dashed #cbd5e1;
        padding: 6px 12px;
        border-radius: 6px;
        font-size: 0.75rem;
        font-weight: 600;
        color: #475569;
        cursor: pointer;
        user-select: none;
        transition: all 0.2s ease;
    }
    .truth-toggle-badge:hover {
        background: #e2e8f0;
        color: #0f172a;
        border-color: #94a3b8;
    }
    .truth-value {
        font-family: monospace;
        font-size: 0.8125rem;
        background: #fff5f5;
        color: #8b0000;
        padding: 2px 6px;
        border-radius: 4px;
        border: 1px solid #fecaca;
        display: none; /* Hidden by default */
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
          <span style="font-size:32px;">●</span>
        <?php endif; ?>
      </div>
      <div>
        <p class="brand-name">FIND IT</p>
        <p class="brand-role">Management Hub</p>
      </div>
    </div>
    
    <nav class="sidebar-nav">
      <a href="<?= APP_URL ?>/staff/dashboard.php" class="nav-link">
        <span class="nav-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg></span> Dashboard
      </a>
      <a href="<?= APP_URL ?>/staff/log-item.php" class="nav-link">
        <span class="nav-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg></span> Log Item
      </a>
      <a href="<?= APP_URL ?>/staff/items.php" class="nav-link">
        <span class="nav-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg></span> All Items
      </a>
      <a href="<?= APP_URL ?>/staff/claims.php" class="nav-link active">
        <span class="nav-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></span> Claims
      </a>
    </nav>
    
    <div class="sidebar-footer">
      <div class="sidebar-user">
        <?php if (isset($_SESSION['user']['avatar']) && $_SESSION['user']['avatar']): ?>
          <img src="<?= htmlspecialchars($_SESSION['user']['avatar']) ?>" class="sidebar-avatar" alt="">
        <?php else: ?>
          <div class="sidebar-avatar" style="background:#8b0000; display:flex; align-items:center; justify-content:center; color:#fff; font-weight:600; font-size:13px; width:36px; height:36px; border-radius:50%;"><?= strtoupper(substr($_SESSION['user']['name'] ?? 'U', 0, 1)) ?></div>
        <?php endif; ?>
        <div style="min-width:0;">
          <p class="sidebar-uname"><?= htmlspecialchars($user['name'] ?? 'Staff Node') ?></p>
          <p class="sidebar-urole">Staff Administrator</p>
        </div>
      </div>
      <a href="<?= APP_URL ?>/auth/logout.php" class="sidebar-logout">Sign out</a>
    </div>
  </aside>

  <main class="staff-main">
    <div class="staff-header-section">
      <h1 class="page-title">Claims Workspace</h1>
      <p class="page-subtitle">Verify user response validation metrics before releasing property assets.</p>

      <div class="filter-tabs">
        <?php foreach (['pending' => 'Pending Queue Review', 'approved' => 'Approved Logs History', 'rejected' => 'Rejected Archives Log'] as $val => $label): ?>
          <a href="?status=<?= $val ?>&page=1" class="filter-tab <?= $statusFilter === $val ? 'active' : '' ?>"><?= $label ?></a>
        <?php endforeach; ?>
      </div>
    </div>

    <?php if (empty($claims)): ?>
      <div style="padding: 2rem 2.5rem;"><div class="empty-text">No active claim records match this layout index.</div></div>
    <?php else: ?>

      <?php if ($statusFilter === 'pending'): ?>
        <div class="workspace-splitter">
          
          <div class="master-feed">
            <div class="feed-scrollable">
              <?php foreach ($claims as $c): ?>
                <a href="?status=pending&page=<?= $currentPage ?>&claim_id=<?= $c['id'] ?>" class="feed-item-card <?= $activeClaimId === (int)$c['id'] ? 'active' : '' ?>">
                  <?php if (!empty($c['image_path'])): ?>
                    <img src="<?= htmlspecialchars($c['image_path']) ?>" class="item-thumb-sm" alt="">
                  <?php else: ?>
                    <div class="item-emoji-sm"><?= $catEmoji[$c['category']] ?? '[BOX]' ?></div>
                  <?php endif; ?>
                  
                  <div class="feed-meta-block">
                    <div class="feed-item-title"><?= htmlspecialchars($c['item_description']) ?></div>
                    <div class="feed-claimant-name"><?= htmlspecialchars($c['student_name']) ?></div>
                  </div>

                  <div class="feed-badge-col">
                    <span class="match-pill"><?= round($c['match_score'] * 100) ?>%</span>
                  </div>
                </a>
              <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
              <div class="feed-pagination">
                <a href="?status=pending&page=<?= max(1, $currentPage - 1) ?>" class="mini-p-btn <?= $currentPage === 1 ? 'disabled' : '' ?>">Prev</a>
                <span class="mini-p-info"><?= $currentPage ?> / <?= $totalPages ?></span>
                <a href="?status=pending&page=<?= min($totalPages, $currentPage + 1) ?>" class="mini-p-btn <?= $currentPage === $totalPages ? 'disabled' : '' ?>">Next</a>
              </div>
            <?php endif; ?>
          </div>

          <div class="detail-canvas">
            <?php if ($activeClaim): ?>
              <div class="workspace-card" id="claim-box-<?= $activeClaim['id'] ?>">
                
                <div class="claim-header">
                  <?php if (!empty($activeClaim['image_path'])): ?>
                    <img src="<?= htmlspecialchars($activeClaim['image_path']) ?>" class="item-thumb-lg" alt="">
                  <?php else: ?>
                    <div class="item-emoji-lg"><?= $catEmoji[$activeClaim['category']] ?? '[BOX]' ?></div>
                  <?php endif; ?>
                  <div>
                    <h2 class="canvas-title"><?= htmlspecialchars($activeClaim['item_description']) ?></h2>
                    <p class="canvas-subtitle">Found at <?= htmlspecialchars($activeClaim['location_found']) ?> &bull; <?= date('M j, Y', strtotime($activeClaim['date_found'])) ?></p>
                  </div>
                  <span class="badge badge-pending">Pending Review</span>
                </div>

                <div class="claim-section">
                  <div class="section-label">Claimant Participant Details</div>
                  <div class="claimant-box">
                    <?php if (!empty($activeClaim['student_avatar'])): ?>
                      <img src="<?= htmlspecialchars($activeClaim['student_avatar']) ?>" class="avatar-sm" alt="">
                    <?php endif; ?>
                    <div>
                      <div class="claimant-title"><?= htmlspecialchars($activeClaim['student_name']) ?></div>
                      <div class="claimant-meta"><?= htmlspecialchars($activeClaim['student_email']) ?></div>
                    </div>
                    <div style="margin-left:auto;" class="match-pill">🎯 <?= round($activeClaim['match_score'] * 100) ?>% Match Rate</div>
                  </div>
                </div>

                <div class="claim-section">
                  <div class="section-label">AI Challenge Verification Matrix</div>
                  <div class="verify-box">
                    <div class="verify-label">Generated System Question:</div>
                    <div class="verify-question"><?= htmlspecialchars($activeClaim['ai_question']) ?></div>

                    <div class="truth-reveal-container">
                      <div class="truth-toggle-badge" onclick="toggleGroundTruth(this)">
                        <span>👁️ Show Hidden Identifier</span>
                      </div>
                      <span class="truth-value" id="secret-token-value">
                        <?= htmlspecialchars($activeClaim['hidden_identifier'] ?? 'No identifier logged') ?>
                      </span>
                    </div>

<div class="verify-label">Student Claim Response Statement:</div>
<?php if (!empty($activeClaim['student_answer'])): ?>
  <div class="verify-answer"><?= htmlspecialchars($activeClaim['student_answer']) ?></div>
  
  <?php if (!empty($activeClaim['student_reference_photo'])): ?>
    <div class="verify-label" style="margin-top: 12px;">Student Uploaded Reference Photo:</div>
    <div style="margin-top: 6px;">
       <img src="<?= htmlspecialchars($activeClaim['student_reference_photo']) ?>" 
            alt="Student Uploaded Proof" 
            style="max-width: 100%; max-height: 250px; border-radius: 8px; border: 1px solid #e2e8f0; object-fit: contain;">
    </div>
  <?php endif; ?>

  <?php if (!empty($activeClaim['ai_confidence'])): ?>
    <div class="conf-badge <?= $confColor[$activeClaim['ai_confidence']] ?? '' ?>">
      AI Assessment: <?= strtoupper($activeClaim['ai_confidence']) ?> &mdash; <?= htmlspecialchars($activeClaim['ai_confidence_reason'] ?? '') ?>
    </div>
  <?php endif; ?>
<?php else: ?>
  <div style="color:#64748b; font-style:italic; font-size:0.875rem;">⏳ Waiting for student declaration submission statement inputs...</div>
<?php endif; ?>
                  </div>
                </div>

                <div class="claim-section" style="border-top:1px solid #f1f5f9; padding-top:1rem;">
                  <div class="section-label">Staff Evaluation Action Handlers</div>
                  <textarea id="notes-<?= $activeClaim['id'] ?>" class="input-notes" rows="2" placeholder="Append transaction log internal operational review details notes here..."></textarea>
                  <div class="action-buttons">
                    <button class="btn-reject" onclick="processTriageAction(<?= $activeClaim['id'] ?>, 'rejected')">Reject Application</button>
                    <button class="btn-approve" onclick="processTriageAction(<?= $activeClaim['id'] ?>, 'approved')">Approve & Release Asset</button>
                  </div>
                </div>

              </div>
            <?php else: ?>
              <div class="select-prompt">Select an item from the pending stream list feed to conduct operations.</div>
            <?php endif; ?>
          </div>

        </div>

      <?php else: ?>
        <div class="table-container-full">
          <div class="table-card">
            <table class="history-table">
              <thead>
                <tr>
                  <th>Property Asset Item</th>
                  <th>Claimant details</th>
                  <th>Date Logged</th>
                  <th>Staff Operational Review Notes</th>
                  <th>Status Tag</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($claims as $c): ?>
                  <tr>
                    <td>
                      <div class="table-item-cell">
                        <?php if (!empty($c['image_path'])): ?>
                          <img src="<?= htmlspecialchars($c['image_path']) ?>" class="item-thumb-sm" style="width:40px; height:40px;" alt="">
                        <?php else: ?>
                          <span style="font-size:20px; padding-right:6px;"><?= $catEmoji[$c['category']] ?? '[BOX]' ?></span>
                        <?php endif; ?>
                        <div>
                          <div style="font-weight:600; color:#0f172a;"><?= htmlspecialchars($c['item_description']) ?></div>
                          <div class="table-claimant-info"><?= htmlspecialchars($c['location_found']) ?></div>
                        </div>
                      </div>
                    </td>
                    <td>
                      <div style="font-weight:500;"><?= htmlspecialchars($c['student_name']) ?></div>
                      <div class="table-claimant-info"><?= htmlspecialchars($c['student_email']) ?></div>
                    </td>
                    <td style="color:#475569; font-size:0.875rem;"><?= date('M j, Y', strtotime($c['created_at'])) ?></td>
                    <td>
                      <div class="staff-notes-hint" title="<?= htmlspecialchars($c['staff_notes'] ?? '') ?>">
                        <?= !empty($c['staff_notes']) ? htmlspecialchars($c['staff_notes']) : '&mdash;' ?>
                      </div>
                    </td>
                    <td><span class="badge badge-<?= $c['status'] ?>"><?= $c['status'] ?></span></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          
          <?php if ($totalPages > 1): ?>
            <div style="display:flex; justify-content:space-between; align-items:center; margin-top:1.5rem; background:#fff; padding:1rem; border-radius:12px; border:1px solid #e2e8f0;">
              <span style="font-size:0.8125rem; color:#64748b;">Showing records <?= $offset+1 ?> to <?= min($totalClaims, $offset+$itemsPerPage) ?> of <?= $totalClaims ?></span>
              <div style="display:flex; gap:4px;">
                <a href="?status=<?= $statusFilter ?>&page=1" class="mini-p-btn <?= $currentPage === 1 ? 'disabled' : '' ?>">&laquo;</a>
                <?php for($p=1; $p<=$totalPages; $p++): ?>
                  <a href="?status=<?= $statusFilter ?>&page=<?= $p ?>" class="mini-p-btn <?= $currentPage===$p ? 'active' : '' ?>" style="<?= $currentPage===$p ? 'background:#fff5f5; color:#8b0000; border-color:#8b0000;':'' ?>"><?= $p ?></a>
                <?php endfor; ?>
                <a href="?status=<?= $statusFilter ?>&page=<?= $totalPages ?>" class="mini-p-btn <?= $currentPage === $totalPages ? 'disabled' : '' ?>">&raquo;</a>
              </div>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

    <?php endif; ?>
  </main>

  <script>
    function toggleGroundTruth(buttonElement) {
        const valueSpan = document.getElementById('secret-token-value');
        const labelSpan = buttonElement.querySelector('span');
        
        if (valueSpan.style.display === 'none' || valueSpan.style.display === '') {
            valueSpan.style.display = 'inline-block';
            labelSpan.textContent = 'Hide Identifier';
            buttonElement.style.background = '#ffe4e6';
            buttonElement.style.borderColor = '#fecaca';
            buttonElement.style.color = '#b91c1c';
        } else {
            valueSpan.style.display = 'none';
            labelSpan.textContent = 'Show Hidden Identifier';
            buttonElement.style.background = '#f1f5f9';
            buttonElement.style.borderColor = '#cbd5e1';
            buttonElement.style.color = '#475569';
        }
    }

    async function processTriageAction(claimId, decision) {
        const notes = document.getElementById('notes-' + claimId)?.value || '';

        let data;
        try {
            const res = await fetch(window.location.pathname, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    claim_id: claimId,
                    decision: decision,
                    staff_notes: notes
                })
            });

            const raw = await res.text(); // Read as text first
            try {
                data = JSON.parse(raw);
            } catch (_) {
                // Server returned non-JSON (PHP error page) — show raw for debugging
                console.error('Non-JSON response from server:', raw);
                alert('Server error: The server returned an unexpected response. Check the PHP error log.');
                return;
            }
        } catch (networkErr) {
            alert('Network error: ' + networkErr.message);
            return;
        }

        if (data.ok) {
            const card = document.getElementById('claim-box-' + claimId);
            if (card) card.style.opacity = '0.3';
            setTimeout(() => {
                window.location.href = "?status=pending&page=<?= $currentPage ?>";
            }, 300);
        } else {
            alert(data.error || 'Operation failed. Please try again.');
        }
    }
  </script>
</body>
</html>