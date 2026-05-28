<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/middleware/auth.php';
require_once __DIR__ . '/../../src/controllers/ItemController.php';
requireStaff();

$user = getCurrentUser();
$error = '';
$success = '';
$categories = ['Bag / Backpack','Electronics','Accessories / Keys','ID / Cards','Clothing','Other'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $imagePath = null;

if (!empty($_FILES['image']['name'])) {

    $ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);

    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    if (!in_array(strtolower($ext), $allowed)) {
        throw new Exception('Only image files are allowed.');
    }

    if ($_FILES['image']['size'] > 10 * 1024 * 1024) {
        throw new Exception('Image too large (max 10MB).');
    }

    $filename = uniqid() . '.' . $ext;

    move_uploaded_file(
        $_FILES['image']['tmp_name'],
        UPLOAD_DIR . $filename
    );

    // FULL URL
    $imagePath = UPLOAD_URL . $filename;
}

        $id = logItem([
            'category'          => $_POST['category'],
            'description'       => trim($_POST['description']),
            'hidden_identifier' => trim($_POST['hidden_identifier'] ?? ''),
            'location_found'    => trim($_POST['location_found']),
            'date_found'        => $_POST['date_found'],
            'image_path'        => $imagePath,
        ], $user['id']);

        $success = "Item #$id logged successfully with AI tags generated!";
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>FIND IT — Log Item</title>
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
    .brand-dot-fallback { color: #4b5563; font-size: 36px; }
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
    .page-title { font-size: 2rem; font-weight: 700; color: #0f172a; letter-spacing: -0.03em; margin-bottom: 0.25rem; }
    .page-subtitle { font-size: 0.875rem; color: #64748b; margin-bottom: 2rem; }

    /* ── Alerts ── */
    .alert-success { background: #d1fae5; border: 1px solid #a7f3d0; border-radius: 10px; padding: 1rem 1.25rem; color: #065f46; font-size: 0.9375rem; font-weight: 500; margin-bottom: 1.5rem; }
    .alert-error { background: #fee2e2; border: 1px solid #fecaca; border-radius: 10px; padding: 1rem 1.25rem; color: #991b1b; font-size: 0.9375rem; font-weight: 500; margin-bottom: 1.5rem; }

    /* ── Form Styles ── */
    .form-card { background: #fff; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 1px 3px rgba(0,0,0,0.02); padding: 2rem; }
    
    .form-group { margin-bottom: 1.5rem; }
    .form-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1.5rem; margin-bottom: 1.5rem; }
    .form-row .form-group { margin-bottom: 0; }

    .form-label { display: block; font-size: 0.9375rem; font-weight: 600; color: #0f172a; margin-bottom: 0.5rem; }
    .hint-inline { font-size: 0.8125rem; font-weight: 400; color: #64748b; }

    .input, .file-input, select { width: 100%; padding: 0.75rem 1rem; border: 1px solid #e2e8f0; border-radius: 8px; font-size: 0.9375rem; font-family: inherit; background: #fff; color: #0f172a; transition: all 0.2s ease; }
    .input:focus, select:focus { outline: none; border-color: #8b0000; box-shadow: 0 0 0 3px rgba(139, 0, 0, 0.1); }
    textarea.input { resize: vertical; min-height: 120px; }

    .form-hint { font-size: 0.8125rem; color: #64748b; margin-top: 0.5rem; }

    .btn-primary { display: inline-flex; align-items: center; gap: 8px; padding: 0.875rem 2rem; background: linear-gradient(135deg, #8b0000 0%, #a52a2a 100%); color: #fff; border: none; border-radius: 10px; font-size: 0.9375rem; font-weight: 600; text-decoration: none; cursor: pointer; transition: all 0.2s ease; box-shadow: 0 2px 8px rgba(139, 0, 0, 0.2); }
    .btn-primary:hover { background: linear-gradient(135deg, #a52a2a 0%, #c41c1c 100%); box-shadow: 0 4px 12px rgba(139, 0, 0, 0.3); transform: translateY(-2px); }
    .btn-primary:active { transform: translateY(0); }
    .btn-icon { font-size: 1rem; }

    @media (max-width: 768px) {
      .sidebar { width: 0; transform: translateX(-100%); visibility: hidden; }
      .staff-main { margin-left: 0; }
      .staff-content { padding: 1.5rem 1rem; }
      .form-row { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body class="staff-layout">

  <!-- Sidebar -->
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
      <a href="<?= APP_URL ?>/staff/log-item.php" class="nav-link active">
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
        Sign out
      </a>
    </div>
  </aside>

  <!-- Main Body Content -->
  <main class="staff-main">
    <div class="staff-content">
      
      <header>
        <h1 class="page-title">Log item</h1>
        <p class="page-subtitle">Record a found item brought to the OSAS office for safekeeping</p>
      </header>

      <?php if ($success): ?><div class="alert-success">✓ <?= htmlspecialchars($success) ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alert-error">✕ <?= htmlspecialchars($error) ?></div><?php endif; ?>

      <form method="POST" enctype="multipart/form-data" class="form-card">
        <div class="form-group">
          <label class="form-label">Category</label>
          <select name="category" class="input" required>
            <?php foreach ($categories as $c): ?>
              <option value="<?= $c ?>"><?= $c ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Public description</label>
          <textarea name="description" class="input" rows="3" required
            placeholder="Describe the item as students will see it — color, brand, size, visible marks"></textarea>
          <p class="form-hint">This is visible to students when searching for their items.</p>
        </div>

        <div class="form-group">
          <label class="form-label">🔒 Hidden identifier <span class="hint-inline">(never shown to students)</span></label>
          <textarea name="hidden_identifier" class="input" rows="2"
            placeholder="e.g. contents: black notebook, blue pen, student ID 2022-1234 — serial: SN123456"></textarea>
          <p class="form-hint">Used by AI to verify ownership claims. Be as specific as possible.</p>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Where found</label>
            <input type="text" name="location_found" class="input" required placeholder="e.g. Library 2nd floor">
          </div>
          <div class="form-group">
            <label class="form-label">Date found</label>
            <input type="date" name="date_found" class="input" required value="<?= date('Y-m-d') ?>">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Photo</label>
          <input type="file" name="image" accept="image/*" class="file-input">
          <p class="form-hint">Optional. Helps students identify their items. Max 10MB.</p>
        </div>

        <button type="submit" class="btn-primary">
          <span class="btn-icon">✦</span> Log item & generate AI tags
        </button>
      </form>
    </div>
  </main>
</body>
</html>
