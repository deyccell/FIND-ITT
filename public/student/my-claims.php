<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/middleware/auth.php';
requireLogin();

$user = getCurrentUser();
$stmt = db()->prepare("
    SELECT c.*, i.category, i.description AS item_description,
           i.image_path, i.location_found, i.date_found
    FROM claims c
    JOIN items i ON c.item_id = i.id
    WHERE c.student_id = ?
    ORDER BY c.created_at DESC
");
$stmt->execute([$user['id']]);
$claims = $stmt->fetchAll(PDO::FETCH_ASSOC);

$statusLabel = [
    'pending'  => 'Pending Review',
    'approved' => 'Approved',
    'rejected' => 'Rejected',
];

$catEmoji = ['Bag / Backpack'=>'[BAG]','Electronics'=>'[ELC]','Accessories / Keys'=>'[KEY]','ID / Cards'=>'[ID]','Clothing'=>'[CLO]','Other'=>'[BOX]'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>FIND IT — My Claims</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Inter', system-ui, sans-serif; background: #f8fafc; color: #0f172a; -webkit-font-smoothing: antialiased; }

    /* ── Layout ── */
    .student-layout { display: flex; min-height: 100vh; }

    /* ── Sidebar ── */
    .sidebar { width: 240px; background: #fff; border-right: 1px solid #e2e8f0; display: flex; flex-direction: column; flex-shrink: 0; position: fixed; top: 0; left: 0; height: 100vh; z-index: 10; }
    .sidebar-brand { display: flex; flex-direction: column; align-items: center; gap: 12px; padding: 2rem 1.25rem 1.5rem; border-bottom: 1px solid #f1f5f9; text-align: center; }
    .brand-dot { width: 70px; height: 70px; border-radius: 16px; background: #f8fafc; border: 2px solid #e2e8f0; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 12px rgba(0,0,0,0.08); }
    .brand-dot img { width: 50px; height: 50px; object-fit: contain; }
    .brand-name { font-size: 1.125rem; font-weight: 700; color: #0f172a; letter-spacing: -0.02em; }
    .brand-role { font-size: 0.75rem; font-weight: 500; color: #64748b; }

    .sidebar-nav { flex: 1; padding: 1rem 0.75rem; display: flex; flex-direction: column; gap: 4px; }
    .nav-link { display: flex; align-items: center; gap: 12px; padding: 0.75rem 1rem; border-radius: 10px; font-size: 0.875rem; font-weight: 500; color: #475569; text-decoration: none; transition: all 0.2s ease; }
    .nav-link:hover { background: #f1f5f9; color: #0f172a; }
    .nav-link.active { background: #fff5f5; color: #8b0000; font-weight: 600; }
    .nav-icon { width: 20px; height: 20px; display: flex; align-items: center; justify-content: center; color: #64748b; }
    .nav-link.active .nav-icon { color: #8b0000; }

    .sidebar-footer { padding: 1rem; border-top: 1px solid #f1f5f9; background: #fafafa; }
    .sidebar-user { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }
    .sidebar-avatar { width: 36px; height: 36px; border-radius: 50%; object-fit: cover; }
    .sidebar-avatar-init { width: 36px; height: 36px; border-radius: 50%; background: #8b0000; display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 600; font-size: 13px; flex-shrink: 0; }
    .sidebar-uname { font-size: 0.875rem; font-weight: 600; color: #1e293b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .sidebar-urole { font-size: 0.75rem; color: #64748b; }
    .sidebar-logout { display: flex; align-items: center; justify-content: center; gap: 6px; font-size: 0.75rem; font-weight: 600; color: #64748b; padding: 8px 12px; border-radius: 8px; border: 1px solid #e2e8f0; background: #fff; text-decoration: none; transition: all 0.2s; }
    .sidebar-logout:hover { color: #dc2626; background: #fef2f2; border-color: #fecaca; }

    /* ── Main Content ── */
    .student-main { margin-left: 240px; flex: 1; min-width: 0; padding: 2.5rem 3rem; }
    .page-header { margin-bottom: 2rem; }
    .page-title { font-size: 1.75rem; font-weight: 700; color: #0f172a; letter-spacing: -0.03em; }
    .page-subtitle { font-size: 0.875rem; color: #64748b; margin-top: 4px; }

    /* ── Claims Grid ── */
    .claims-grid { display: flex; flex-direction: column; gap: 1rem; max-width: 860px; }

    .claim-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 1.5rem; display: flex; gap: 1.25rem; align-items: flex-start; box-shadow: 0 1px 3px rgba(0,0,0,0.02); transition: box-shadow 0.2s; }
    .claim-card:hover { box-shadow: 0 4px 16px rgba(0,0,0,0.06); }

    .claim-thumb { width: 72px; height: 72px; border-radius: 12px; object-fit: cover; border: 1px solid #e2e8f0; flex-shrink: 0; }
    .claim-emoji { width: 72px; height: 72px; border-radius: 12px; background: #f1f5f9; display: flex; align-items: center; justify-content: center; font-size: 28px; flex-shrink: 0; }

    .claim-body { flex: 1; min-width: 0; }
    .claim-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; margin-bottom: 4px; }
    .claim-name { font-size: 1rem; font-weight: 700; color: #0f172a; }
    .claim-meta { font-size: 0.8125rem; color: #64748b; margin-bottom: 0.75rem; }

    /* Status badges */
    .badge { display: inline-flex; align-items: center; padding: 4px 10px; border-radius: 6px; font-size: 0.75rem; font-weight: 700; white-space: nowrap; }
    .badge-pending  { background: #fef3c7; color: #92400e; }
    .badge-approved { background: #dcfce7; color: #166534; }
    .badge-rejected { background: #fee2e2; color: #991b1b; }

    /* QA section */
    .qa-block { background: #f8fafc; border: 1px solid #f1f5f9; border-radius: 10px; padding: 1rem; margin-top: 0.75rem; display: flex; flex-direction: column; gap: 6px; }
    .qa-label { font-size: 0.75rem; font-weight: 700; text-transform: uppercase; color: #64748b; letter-spacing: 0.04em; }
    .qa-text  { font-size: 0.875rem; color: #1e293b; line-height: 1.5; }
    .qa-question { border-left: 3px solid #8b0000; padding-left: 8px; }
    .qa-answer   { border-left: 3px solid #10b981; padding-left: 8px; }

    /* Alert banners */
    .alert-approved { background: #dcfce7; border: 1px solid #bbf7d0; border-radius: 10px; padding: 0.75rem 1rem; font-size: 0.875rem; color: #166534; font-weight: 500; margin-top: 0.75rem; display: flex; align-items: center; gap: 6px; }
    .alert-rejected { background: #fee2e2; border: 1px solid #fecaca; border-radius: 10px; padding: 0.75rem 1rem; font-size: 0.875rem; color: #991b1b; font-weight: 500; margin-top: 0.75rem; }
    .alert-rejected strong { display: block; margin-bottom: 2px; }

    /* Action button */
    .btn-action { display: inline-flex; align-items: center; gap: 6px; background: #8b0000; color: #fff; border: none; padding: 0.625rem 1.25rem; border-radius: 8px; font-size: 0.875rem; font-weight: 600; cursor: pointer; text-decoration: none; transition: background 0.2s; margin-top: 0.75rem; }
    .btn-action:hover { background: #a52a2a; }

    /* Empty state */
    .empty-state { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 4rem 2rem; text-align: center; max-width: 480px; }
    .empty-icon { font-size: 3rem; margin-bottom: 1rem; }
    .empty-title { font-size: 1.125rem; font-weight: 700; color: #0f172a; margin-bottom: 6px; }
    .empty-desc  { font-size: 0.875rem; color: #64748b; margin-bottom: 1.5rem; }

    @media (max-width: 768px) {
      .sidebar { display: none; }
      .student-main { margin-left: 0; padding: 1.5rem 1rem; }
      .claim-card { flex-direction: column; }
    }
  </style>
</head>
<body class="student-layout">

  <!-- Sidebar -->
  <aside class="sidebar">
    <div class="sidebar-brand">
      <div class="brand-dot">
        <?php if (file_exists(__DIR__ . '/../assets/Logo.png')): ?>
          <img src="<?= APP_URL ?>/assets/Logo.png" alt="Logo">
        <?php else: ?>
          <span style="font-size:32px;">〇</span>
        <?php endif; ?>
      </div>
      <div>
        <p class="brand-name">FIND IT</p>
        <p class="brand-role">Student Portal</p>
      </div>
    </div>

    <nav class="sidebar-nav">
      <a href="<?= APP_URL ?>/student/search.php" class="nav-link">
        <span class="nav-icon">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
          </svg>
        </span>
        Search Items
      </a>
      <a href="<?= APP_URL ?>/student/my-claims.php" class="nav-link active">
        <span class="nav-icon">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
          </svg>
        </span>
        My Claims
      </a>
    </nav>

    <div class="sidebar-footer">
      <div class="sidebar-user">
        <?php if (!empty($user['avatar'])): ?>
          <img src="<?= htmlspecialchars($user['avatar']) ?>" class="sidebar-avatar" alt="">
        <?php else: ?>
          <div class="sidebar-avatar-init"><?= strtoupper(substr($user['name'] ?? 'U', 0, 1)) ?></div>
        <?php endif; ?>
        <div style="min-width:0;">
          <p class="sidebar-uname"><?= htmlspecialchars($user['name'] ?? 'Student') ?></p>
          <p class="sidebar-urole">Student</p>
        </div>
      </div>
      <a href="<?= APP_URL ?>/auth/logout.php" class="sidebar-logout">Sign out</a>
    </div>
  </aside>

  <!-- Main -->
  <main class="student-main">
    <div class="page-header">
      <h1 class="page-title">My Claims</h1>
      <p class="page-subtitle">Track the status of your submitted item claims.</p>
    </div>

<?php if (empty($claims)): ?>
      <div class="empty-state" style="display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 60px 20px; background: #fff; border-radius: 16px; border: 1px solid #f1f5f9; max-width: 540px; margin: 40px auto 0;">
        <div class="empty-icon" style="color: #cbd5e1; margin-bottom: 20px;">
          <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/>
            <polyline points="14 2 14 8 20 8"/>
            <line x1="16" y1="13" x2="8" y2="13"/>
            <line x1="16" y1="17" x2="8" y2="17"/>
            <line x1="10" y1="9" x2="8" y2="9"/>
          </svg>
        </div>
        <p class="empty-title" style="font-weight: 600; font-size: 18px; color: #0f172a; margin: 0 0 8px 0;"></p>No claims yet</p>
        <p class="empty-desc" style="font-size: 14px; color: #64748b; max-width: 380px; margin: 0 0 24px 0; line-height: 1.5;">You haven't submitted any claims yet. Search for your lost item to get started.</p>
        <a href="<?= APP_URL ?>/student/search.php" class="btn-action" style="background: #7f1d1d; color: #fff; text-decoration: none; padding: 10px 20px; border-radius: 8px; font-weight: 500; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: background 0.2s;">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
          Search for my item
        </a>
      </div>

    <?php else: ?>
      <div class="claims-grid">
        <?php foreach ($claims as $c): ?>
          <div class="claim-card">

            <!-- Thumbnail -->
<?php if (!empty($c['image_path'])): ?>
  <?php 
    // If the path stored already has 'public/uploads/', clean up the base URL prefix
    $cleanPath = htmlspecialchars($c['image_path']);
    $finalImgUrl = (strpos($cleanPath, 'http') === 0) ? $cleanPath : APP_URL . '/' . ltrim($cleanPath, '/');
  ?>
  <img src="<?= $finalImgUrl ?>" 
       class="claim-thumb" 
       alt="Claimed Asset"
       onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
  <div class="claim-emoji" style="display: none;"><?= $catEmoji[$c['category']] ?? '[BOX]' ?></div>
<?php else: ?>
  <div class="claim-emoji"><?= $catEmoji[$c['category']] ?? '[BOX]' ?></div>
<?php endif; ?>

            <div class="claim-body">
              <div class="claim-top">
                <p class="claim-name"><?= htmlspecialchars($c['item_description']) ?></p>
                <span class="badge badge-<?= htmlspecialchars($c['status']) ?>"><?= $statusLabel[$c['status']] ?? $c['status'] ?></span>
              </div>
              <p class="claim-meta">
                <?= htmlspecialchars($c['location_found']) ?> &bull;
                Found <?= date('M j, Y', strtotime($c['date_found'])) ?> &bull;
                Claimed <?= date('M j, Y', strtotime($c['created_at'])) ?>
              </p>

              <!-- AI Q&A -->
              <?php if (!empty($c['ai_question'])): ?>
                <div class="qa-block">
                  <p class="qa-label">Verification Question</p>
                  <p class="qa-text qa-question"><?= htmlspecialchars($c['ai_question']) ?></p>
                  <?php if (!empty($c['student_answer'])): ?>
                    <p class="qa-label" style="margin-top:6px;">Your Answer</p>
                    <p class="qa-text qa-answer"><?= htmlspecialchars($c['student_answer']) ?></p>
                  <?php endif; ?>
                </div>
              <?php endif; ?>

              <!-- Status alerts -->
              <?php if ($c['status'] === 'approved'): ?>
                <div class="alert-approved">[OK] Claim approved! Please visit the OSAS office to pick up your item.</div>
              <?php elseif ($c['status'] === 'rejected' && !empty($c['staff_notes'])): ?>
                <div class="alert-rejected">
                  <strong>Note from OSAS staff:</strong>
                  <?= htmlspecialchars($c['staff_notes']) ?>
                </div>
              <?php elseif ($c['status'] === 'pending'): ?>
                <p style="font-size:0.8125rem; color:#64748b; margin-top:0.5rem; font-style:italic;">[...] Waiting for OSAS staff review...</p>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>

</body>
</html>
