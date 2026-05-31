<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/middleware/auth.php';
require_once __DIR__ . '/../../src/lib/ai.php';

requireLogin();

// ── Inline JSON search endpoint ───────────────────────────────────────────
if (isset($_GET['query'])) {
    header('Content-Type: application/json');
    $q = trim($_GET['query']);
    if ($q === '') { echo json_encode([]); exit; }

    // Helper: resolve image path to full URL without doubling
    // image_path in DB may be stored as just a filename, a relative path,
    // or accidentally as a full URL — handle all three cases safely.
    function resolveImageUrl(string $path): string {
        if (empty($path)) return '';
        // Already a full URL — return as-is
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }
        // Relative path — prepend UPLOAD_URL (strip trailing slash to be safe)
        return rtrim(UPLOAD_URL, '/') . '/' . ltrim($path, '/');
    }

    try {
        $stmt = db()->prepare("
            SELECT id, category, description, location_found, date_found, image_path, status, ai_tags
            FROM   items
            WHERE  status = 'unclaimed'
            ORDER BY date_found DESC
            LIMIT 100
        ");
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($rows)) { echo json_encode([]); exit; }

        // ── Try AI matching first ──────────────────────────────────────────
        $matches = aiMatchItems($q, $rows);
        $indexed = array_column($rows, null, 'id');

        if (!empty($matches)) {
            $result = [];
            foreach ($matches as $match) {
                $id   = (int)$match['item_id'];
                $item = $indexed[$id] ?? null;
                if (!$item) continue;
                $item['image_path']   = resolveImageUrl($item['image_path'] ?? '');
                $item['match_score']  = $match['score']  ?? 0;
                $item['match_reason'] = $match['reason'] ?? '';
                $result[] = $item;
            }
            echo json_encode($result);
            exit;
        }

        // ── SQL fallback if AI returns nothing ────────────────────────────
        // Searches category, description, location_found, and ai_tags
        $like = '%' . $q . '%';
        $stmt = db()->prepare("
            SELECT id, category, description, location_found, date_found, image_path, status, ai_tags
            FROM   items
            WHERE  status = 'unclaimed'
              AND  (category       LIKE ?
                OR  description    LIKE ?
                OR  location_found LIKE ?
                OR  ai_tags        LIKE ?)
            ORDER BY date_found DESC
            LIMIT 30
        ");
        $stmt->execute([$like, $like, $like, $like]);
        $fallback = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $result = [];
        foreach ($fallback as $item) {
            $item['image_path']   = resolveImageUrl($item['image_path'] ?? '');
            $item['match_score']  = 0.5; // neutral score for SQL fallback
            $item['match_reason'] = 'Keyword match';
            $result[] = $item;
        }
        echo json_encode($result);

    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}
// ── End search endpoint ───────────────────────────────────────────────────

$user      = getCurrentUser();
$pageTitle = "Search Lost Items";
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $pageTitle ?> — FIND IT</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Inter', system-ui, sans-serif; background: #f8fafc; color: #0f172a; -webkit-font-smoothing: antialiased; }
    .student-layout { display: flex; min-height: 100vh; }

    /* Sidebar */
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

    /* Main */
    .student-main { margin-left: 240px; flex: 1; min-width: 0; padding: 2.5rem 3rem; }
    .page-header { margin-bottom: 2rem; }
    .page-title { font-size: 1.75rem; font-weight: 700; color: #0f172a; letter-spacing: -0.03em; }
    .page-subtitle { font-size: 0.875rem; color: #64748b; margin-top: 4px; }

    /* Grid */
    .search-grid { display: grid; grid-template-columns: 1fr 1.4fr; gap: 2rem; align-items: start; }
    @media (max-width: 1100px) { .search-grid { grid-template-columns: 1fr; } }

    /* Cards */
    .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 18px; padding: 1.75rem; box-shadow: 0 1px 3px rgba(0,0,0,0.03); }
    .card-title { font-size: 0.9375rem; font-weight: 700; color: #0f172a; margin-bottom: 0.375rem; }
    .card-hint { font-size: 0.8rem; color: #94a3b8; margin-bottom: 1.5rem; line-height: 1.5; }
    .results-card { position: sticky; top: 2rem; }

    /* Form */
    .form-group { margin-bottom: 1.25rem; }
    .form-label { display: block; margin-bottom: 0.45rem; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b; }
    .form-textarea { width: 100%; border: 1px solid #e2e8f0; border-radius: 10px; padding: 0.75rem 1rem; font-family: inherit; font-size: 0.875rem; color: #0f172a; background: #fff; transition: border-color 0.2s, box-shadow 0.2s; resize: vertical; min-height: 110px; line-height: 1.5; }
    .form-textarea:focus { outline: none; border-color: #8b0000; box-shadow: 0 0 0 3px rgba(139,0,0,0.08); }
    .form-textarea::placeholder { color: #94a3b8; }

    /* Upload */
    .upload-zone { border: 2px dashed #dbe2ea; border-radius: 12px; padding: 1.5rem 1.25rem; text-align: center; background: #fafbfc; cursor: pointer; transition: border-color 0.2s, background 0.2s; position: relative; }
    .upload-zone:hover, .upload-zone.drag-over { border-color: #8b0000; background: #fff5f5; }
    .upload-zone input[type="file"] { position: absolute; inset: 0; opacity: 0; cursor: pointer; width: 100%; height: 100%; }
    .upload-icon { font-size: 1.5rem; margin-bottom: 0.4rem; }
    .upload-text { font-size: 0.8rem; color: #64748b; line-height: 1.5; }
    .upload-text strong { color: #8b0000; }
    .upload-preview { margin-top: 0.75rem; display: none; align-items: center; gap: 0.75rem; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 0.6rem 0.875rem; overflow: hidden; }
    .upload-preview.visible { display: flex; }
    .preview-thumb { width: 36px; height: 36px; border-radius: 6px; object-fit: cover; border: 1px solid #e2e8f0; flex-shrink: 0; }
    .preview-info { flex: 1; min-width: 0; text-align: left; overflow: hidden; }
    .preview-name { font-size: 0.8125rem; font-weight: 600; color: #1e293b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: block; }
    .preview-size { font-size: 0.75rem; color: #64748b; }
    .preview-remove { background: none; border: none; cursor: pointer; color: #94a3b8; font-size: 1rem; padding: 0 0 0 4px; flex-shrink: 0; line-height: 1; }
    .preview-remove:hover { color: #dc2626; }

    /* Scan button */
    .btn-scan { width: 100%; margin-top: 1.5rem; height: 46px; background: #8b0000; color: #fff; border: none; border-radius: 10px; font-family: inherit; font-size: 0.9rem; font-weight: 700; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; transition: background 0.2s; }
    .btn-scan:hover:not(:disabled) { background: #a52a2a; }
    .btn-scan:disabled { opacity: 0.6; cursor: not-allowed; }

    /* Results */
    .results-header-row { display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem; }
    .results-title { font-size: 0.9375rem; font-weight: 700; color: #0f172a; }
    .results-count { font-size: 0.8rem; color: #64748b; background: #f1f5f9; padding: 3px 10px; border-radius: 20px; font-weight: 600; }
    .item-feed { display: flex; flex-direction: column; gap: 0.875rem; max-height: 640px; overflow-y: auto; padding-right: 2px; }
    .item-feed::-webkit-scrollbar { width: 4px; }
    .item-feed::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 4px; }
    .feed-placeholder { text-align: center; color: #94a3b8; padding: 3.5rem 1rem; }
    .feed-placeholder p { font-size: 0.875rem; line-height: 1.6; }
    .placeholder-logo {
  width: 90px;
  height: auto;
  display: block;
  margin: 0 auto;
}
    .feed-loading { text-align: center; padding: 3rem 1rem; color: #64748b; font-size: 0.875rem; display: flex; flex-direction: column; align-items: center; gap: 0.75rem; }
    .feed-error { text-align: center; padding: 2rem 1rem; color: #dc2626; font-size: 0.875rem; }
    .feed-empty { text-align: center; padding: 3rem 1rem; color: #94a3b8; font-size: 0.875rem; line-height: 1.7; }

    /* Match card */
    .matched-item { display: flex; gap: 1rem; padding: 1rem; border: 1px solid #e2e8f0; border-radius: 12px; transition: box-shadow 0.2s, border-color 0.2s; }
    .matched-item:hover { box-shadow: 0 4px 16px rgba(0,0,0,0.06); border-color: #cbd5e1; }
    .matched-img { width: 72px; height: 72px; border-radius: 10px; object-fit: cover; border: 1px solid #e2e8f0; flex-shrink: 0; }
    .matched-info { flex: 1; min-width: 0; }
    .matched-info h4 { font-size: 0.9rem; font-weight: 700; color: #0f172a; margin-bottom: 3px; }
    .matched-info p { font-size: 0.8rem; color: #475569; line-height: 1.5; margin-bottom: 3px; }
    .matched-location { font-size: 0.75rem; color: #94a3b8 !important; }
    .score-pill { display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 20px; font-size: 0.7rem; font-weight: 700; margin-bottom: 5px; }
    .score-high { background: #dcfce7; color: #166534; }
    .score-medium { background: #fef3c7; color: #92400e; }
    .score-low { background: #f1f5f9; color: #64748b; }
    .card-footer-row { display: flex; align-items: center; justify-content: space-between; margin-top: 8px; }
    .status-badge { display: inline-flex; align-items: center; padding: 3px 9px; border-radius: 6px; font-size: 0.7rem; font-weight: 700; background: #e0f2fe; color: #0369a1; }
    .btn-claim { background: #8b0000; color: #fff; border: none; border-radius: 7px; padding: 5px 13px; font-size: 0.75rem; font-weight: 700; cursor: pointer; transition: background 0.2s; white-space: nowrap; font-family: inherit; }
    .btn-claim:hover { background: #a52a2a; }

    /* Toast */
    .toast { position: fixed; bottom: 2rem; right: 2rem; z-index: 999; display: flex; align-items: center; gap: 0.75rem; padding: 0.875rem 1.25rem; border-radius: 12px; font-size: 0.875rem; font-weight: 500; box-shadow: 0 8px 24px rgba(0,0,0,0.12); transform: translateY(120%); opacity: 0; transition: transform 0.35s cubic-bezier(.34,1.56,.64,1), opacity 0.3s ease; pointer-events: none; max-width: 380px; }
    .toast.show { transform: translateY(0); opacity: 1; pointer-events: auto; }
    .toast-success { background: #f0fdf4; border: 1px solid #86efac; color: #166534; }
    .toast-error { background: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; }
    .toast-icon { font-size: 1.1rem; flex-shrink: 0; }
    .toast-close { margin-left: auto; background: none; border: none; cursor: pointer; color: inherit; opacity: 0.6; font-size: 1rem; padding: 0; line-height: 1; }
    .toast-close:hover { opacity: 1; }

    /* Claim Modal */
    .modal-backdrop { position: fixed; inset: 0; background: rgba(15,23,42,0.5); z-index: 100; display: flex; align-items: center; justify-content: center; padding: 1rem; opacity: 0; pointer-events: none; transition: opacity 0.2s; }
    .modal-backdrop.open { opacity: 1; pointer-events: auto; }
    .modal { background: #fff; border-radius: 20px; width: 100%; max-width: 500px; box-shadow: 0 24px 60px rgba(0,0,0,0.18); transform: translateY(16px) scale(0.98); transition: transform 0.25s cubic-bezier(.34,1.56,.64,1); overflow: hidden; }
    .modal-backdrop.open .modal { transform: translateY(0) scale(1); }
    .modal-header { padding: 1.5rem 1.5rem 0; display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; }
    .modal-title { font-size: 1rem; font-weight: 700; color: #0f172a; }
    .modal-subtitle { font-size: 0.8rem; color: #64748b; margin-top: 3px; }
    .modal-close { background: none; border: none; cursor: pointer; color: #94a3b8; font-size: 1.25rem; line-height: 1; padding: 0; flex-shrink: 0; margin-top: 2px; }
    .modal-close:hover { color: #0f172a; }
    .modal-body { padding: 1.25rem 1.5rem; }
    .step-bar { display: flex; align-items: center; margin-bottom: 1.25rem; }
    .step-node { width: 26px; height: 26px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 0.75rem; font-weight: 700; flex-shrink: 0; transition: all 0.3s; }
    .step-node.active { background: #8b0000; color: #fff; }
    .step-node.done { background: #dcfce7; color: #166534; }
    .step-node.idle { background: #f1f5f9; color: #94a3b8; }
    .step-line { flex: 1; height: 2px; background: #e2e8f0; transition: background 0.3s; }
    .step-line.done { background: #8b0000; }
    .modal-item-preview { display: flex; gap: 1rem; padding: 1rem; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; margin-bottom: 1.25rem; }
    .modal-item-img { width: 60px; height: 60px; border-radius: 8px; object-fit: cover; border: 1px solid #e2e8f0; flex-shrink: 0; }
    .modal-item-info h4 { font-size: 0.9rem; font-weight: 700; color: #0f172a; }
    .modal-item-info p { font-size: 0.8rem; color: #64748b; margin-top: 2px; line-height: 1.5; }

    /* Memory prompts */
    .memory-prompts { background: #fffbeb; border: 1px solid #fde68a; border-radius: 10px; padding: 1rem; margin-bottom: 1rem; }
    .memory-label { font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: #92400e; margin-bottom: 8px; display: flex; align-items: center; gap: 5px; }
    .prompt-tags { display: flex; flex-wrap: wrap; gap: 6px; }
    .prompt-tag { background: #fff; border: 1px solid #fde68a; border-radius: 20px; padding: 3px 10px; font-size: 0.75rem; color: #78350f; cursor: pointer; transition: background 0.15s; user-select: none; }
    .prompt-tag:hover { background: #fef3c7; }

    .answer-label { font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b; margin-bottom: 6px; display: block; }
    .answer-input { width: 100%; border: 1px solid #e2e8f0; border-radius: 10px; padding: 0.75rem 1rem; font-family: inherit; font-size: 0.875rem; resize: vertical; min-height: 90px; transition: border-color 0.2s, box-shadow 0.2s; line-height: 1.5; }
    .answer-input:focus { outline: none; border-color: #8b0000; box-shadow: 0 0 0 3px rgba(139,0,0,0.08); }
    .answer-input::placeholder { color: #94a3b8; }
    .char-hint { font-size: 0.72rem; color: #94a3b8; text-align: right; margin-top: 4px; }

    .modal-footer { padding: 1rem 1.5rem 1.5rem; display: flex; gap: 0.75rem; }
    .modal-btn { flex: 1; border: none; border-radius: 10px; height: 42px; font-family: inherit; font-size: 0.875rem; font-weight: 600; cursor: pointer; transition: all 0.2s; }
    .modal-btn-ghost { background: #f1f5f9; color: #475569; }
    .modal-btn-ghost:hover { background: #e2e8f0; }
    .modal-btn-primary { background: #8b0000; color: #fff; }
    .modal-btn-primary:hover:not(:disabled) { background: #a52a2a; }
    .modal-btn:disabled { opacity: 0.5; cursor: not-allowed; }

    .spinner { width: 16px; height: 16px; border: 2px solid rgba(255,255,255,0.35); border-top-color: #fff; border-radius: 50%; animation: spin 0.7s linear infinite; display: inline-block; vertical-align: middle; }
    .spinner-dark { border-color: #e2e8f0; border-top-color: #8b0000; }
    @keyframes spin { to { transform: rotate(360deg); } }

    @media (max-width: 768px) {
      .sidebar { display: none; }
      .student-main { margin-left: 0; padding: 1.5rem 1rem; }
      .toast { bottom: 1rem; right: 1rem; left: 1rem; max-width: none; }
    }
  </style>
</head>
<body class="student-layout">

  <div class="toast" id="toast" role="alert">
    <span class="toast-icon" id="toastIcon"></span>
    <span id="toastMsg"></span>
    <button class="toast-close" onclick="hideToast()" aria-label="Close">x</button>
  </div>

  <aside class="sidebar">
    <div class="sidebar-brand">
      <div class="brand-dot">
        <?php if (file_exists(__DIR__ . '/../assets/Logo.png')): ?>
          <img src="<?= APP_URL ?>/assets/Logo.png" alt="Logo">
        <?php else: ?>
          <span style="font-size:32px;">O</span>
        <?php endif; ?>
      </div>
      <div>
        <p class="brand-name">FIND IT</p>
        <p class="brand-role">Student Portal</p>
      </div>
    </div>

    <nav class="sidebar-nav">
      <a href="<?= APP_URL ?>/student/search.php" class="nav-link active">
        <span class="nav-icon">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
          </svg>
        </span>
        Search Items
      </a>
      <a href="<?= APP_URL ?>/student/my-claims.php" class="nav-link">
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

  <main class="student-main">
    <div class="page-header">
      <h1 class="page-title">Search Lost Items</h1>
      <p class="page-subtitle">Describe what you lost and scan for matches in the OSAS inventory.</p>
    </div>

    <div class="search-grid">

      <div class="card">
        <h3 class="card-title">Describe Your Lost Item</h3>
        <p class="card-hint">Be as detailed as you can — color, brand, size, contents. Upload a reference photo if it helps you remember.</p>

        <div class="form-group">
          <label class="form-label" for="searchDesc">Description</label>
          <textarea id="searchDesc" class="form-textarea" rows="4"
            placeholder="e.g. Black Nike backpack with a water bottle inside and a small tear on the left strap..."></textarea>
        </div>

        <div class="form-group">
          <label class="form-label">Reference Photo (Optional)</label>
          <div class="upload-zone" id="uploadZone">
            <input type="file" id="lostItemPhoto" accept="image/*" onchange="handleFileSelected(this)">
            <div id="uploadPrompt">
              <div class="upload-icon">&#128247;</div>
              <div class="upload-text">Drag and drop or <strong>browse files</strong><br>
                <span style="font-size:0.72rem;">JPG, PNG, WEBP — helps you remember details</span>
              </div>
            </div>
          </div>
          <div class="upload-preview" id="uploadPreview">
            <img src="" alt="" class="preview-thumb" id="previewThumb">
            <div class="preview-info">
              <span class="preview-name" id="previewName"></span>
              <span class="preview-size" id="previewSize"></span>
            </div>
            <button type="button" class="preview-remove" onclick="clearFile()" title="Remove">x</button>
          </div>
        </div>

        <button class="btn-scan" id="scanBtn" onclick="searchItems()">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
          </svg>
          Scan OSAS Inventory
        </button>
      </div>

      <div class="card results-card">
        <div class="results-header-row">
          <p class="results-title">Matches Found</p>
          <span class="results-count" id="resultsCount">0 results</span>
        </div>
        <div class="item-feed" id="liveFeedContainer">
          <div class="feed-placeholder">
            <img src="../assets/Logo.png" alt="Logo" class="placeholder-logo">
            <p>
              Describe your item on the left and click
              <strong>Scan OSAS Inventory</strong> to find matches.
            </p>
          </div>
        </div>
      </div>

    </div>
  </main>

  <div class="modal-backdrop" id="claimModal" role="dialog" aria-modal="true">
    <div class="modal">

      <div class="modal-header">
        <div>
          <p class="modal-title">Claim This Item</p>
          <p class="modal-subtitle" id="modalSubtitle">Step 1 of 2 — Confirm the item</p>
        </div>
        <button class="modal-close" onclick="closeModal()" aria-label="Close">x</button>
      </div>

      <div class="modal-body">
        <div class="step-bar">
          <div class="step-node active" id="stepNode1">1</div>
          <div class="step-line" id="stepLine1"></div>
          <div class="step-node idle" id="stepNode2">2</div>
        </div>

        <div class="modal-item-preview">
          <img id="modalItemImg" src="" alt="" class="modal-item-img"
            onerror="this.src='<?= APP_URL ?>/assets/Logo.png'">
          <div class="modal-item-info">
            <h4 id="modalItemName"></h4>
            <p id="modalItemDesc"></p>
            <p id="modalItemLoc" style="margin-top:4px;font-size:0.72rem;color:#94a3b8;"></p>
          </div>
        </div>

        <div id="step1Content">
          <p style="font-size:0.875rem;color:#475569;line-height:1.65;">
            Does this look like your lost item? If yes, click <strong>Yes, this is mine</strong>.
            You will be asked to describe what you remember so OSAS staff can verify your claim.
            There are no wrong answers — write whatever details you recall.
          </p>
        </div>

        <div id="step2Content" style="display:none;">
          <div class="memory-prompts">
            <p class="memory-label">
              <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
              Tap a prompt to help you remember
            </p>
            <div class="prompt-tags">
              <span class="prompt-tag" onclick="appendPrompt('Color / shade')">Color / shade</span>
              <span class="prompt-tag" onclick="appendPrompt('Brand or logo')">Brand or logo</span>
              <span class="prompt-tag" onclick="appendPrompt('What was inside')">What was inside</span>
              <span class="prompt-tag" onclick="appendPrompt('Any damage or wear')">Any damage or wear</span>
              <span class="prompt-tag" onclick="appendPrompt('Stickers or markings')">Stickers or markings</span>
              <span class="prompt-tag" onclick="appendPrompt('Where I last had it')">Where I last had it</span>
              <span class="prompt-tag" onclick="appendPrompt('Name or initials')">Name or initials</span>
              <span class="prompt-tag" onclick="appendPrompt('Keychain or attachment')">Keychain / attachment</span>
            </div>
          </div>

          <label class="answer-label" for="studentAnswer">Describe what you remember</label>
          <textarea class="answer-input" id="studentAnswer"
            placeholder="Write anything you remember — contents, markings, where you last had it. Staff will compare this against the actual item."
            rows="4" oninput="updateCharCount()"></textarea>
          <p class="char-hint" id="charCount">0 characters — write at least a few details</p>
        </div>
      </div>

      <div class="modal-footer">
        <button class="modal-btn modal-btn-ghost" id="modalSecondaryBtn" onclick="closeModal()">Cancel</button>
        <button class="modal-btn modal-btn-primary" id="modalPrimaryBtn" onclick="modalNext()">Yes, this is mine</button>
      </div>

    </div>
  </div>

  <script>
    /* Toast */
    let toastTimer;
    function showToast(msg, type) {
      type = type || 'success';
      var t = document.getElementById('toast');
      document.getElementById('toastMsg').textContent  = msg;
      document.getElementById('toastIcon').textContent = type === 'success' ? '\u2713' : '\u26a0';
      t.className = 'toast toast-' + type + ' show';
      clearTimeout(toastTimer);
      toastTimer = setTimeout(hideToast, 6000);
    }
    function hideToast() { document.getElementById('toast').classList.remove('show'); }

    /* File upload */
    function handleFileSelected(input) {
      if (!input.files || !input.files[0]) return;
      var file = input.files[0];
      var reader = new FileReader();
      reader.onload = function(e) {
        document.getElementById('previewThumb').src = e.target.result;
        var name = file.name.length > 42 ? file.name.substring(0,20) + '...' + file.name.slice(-14) : file.name;
        document.getElementById('previewName').textContent = name;
        document.getElementById('previewName').title = file.name;
        document.getElementById('previewSize').textContent = (file.size/1024).toFixed(1) + ' KB';
        document.getElementById('uploadPreview').classList.add('visible');
        document.getElementById('uploadPrompt').style.display = 'none';
      };
      reader.readAsDataURL(file);
    }

    function clearFile() {
      document.getElementById('lostItemPhoto').value = '';
      document.getElementById('uploadPreview').classList.remove('visible');
      document.getElementById('uploadPrompt').style.display = '';
    }

    var zone = document.getElementById('uploadZone');
    zone.addEventListener('dragover',  function(e) { e.preventDefault(); zone.classList.add('drag-over'); });
    zone.addEventListener('dragleave', function()  { zone.classList.remove('drag-over'); });
    zone.addEventListener('drop',      function()  { zone.classList.remove('drag-over'); });

    /* Search */
    function searchItems() {
      var query   = document.getElementById('searchDesc').value.trim();
      var feed    = document.getElementById('liveFeedContainer');
      var counter = document.getElementById('resultsCount');
      var btn     = document.getElementById('scanBtn');

      if (!query) { showToast('Please describe your lost item first.', 'error'); return; }

      btn.disabled = true;
      btn.innerHTML = '<span class="spinner"></span> Scanning...';
      feed.innerHTML = '<div class="feed-loading"><div class="spinner spinner-dark"></div>AI is finding matches...</div>';

      fetch('<?= APP_URL ?>/student/search.php?query=' + encodeURIComponent(query))
        .then(function(res) {
          var ct = res.headers.get('content-type') || '';
          if (!ct.includes('application/json')) {
            return res.text().then(function(html) {
              var m = html.match(/<b>(?:Fatal error|Warning|Parse error)[^<]*<\/b>([^<]*)/i);
              throw new Error(m ? m[0].replace(/<[^>]+>/g,'') : 'Unexpected response (' + res.status + ')');
            });
          }
          return res.json();
        })
        .then(function(data) {
          btn.disabled = false;
          btn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg> Scan OSAS Inventory';
          feed.innerHTML = '';

          if (data.error) throw new Error(data.error);

          if (!Array.isArray(data) || !data.length) {
            counter.textContent = '0 results';
            feed.innerHTML = '<div class="feed-empty"><div style="font-size:1.5rem;margin-bottom:.5rem;">&#127807;</div>No matching items found in the OSAS inventory right now.<br><span style="font-size:0.8rem;margin-top:.5rem;display:block;">Try different keywords or check back later.</span></div>';
            return;
          }

          counter.textContent = data.length + ' result' + (data.length !== 1 ? 's' : '');

          data.forEach(function(item) {
            var img   = item.image_path || '<?= APP_URL ?>/assets/Logo.png';
            var score = parseFloat(item.match_score || 0);
            var sc    = score >= 0.75 ? 'score-high' : score >= 0.5 ? 'score-medium' : 'score-low';
            var sl    = score >= 0.75 ? 'Strong match' : score >= 0.5 ? 'Possible match' : 'Weak match';
            var pct   = Math.round(score * 100);

            var card = document.createElement('div');
            card.className = 'matched-item';

            var itemJson = JSON.stringify(item).replace(/'/g, "&#39;");

            card.innerHTML =
              '<img src="' + img + '" class="matched-img" alt="Item" onerror="this.src=\'<?= APP_URL ?>/assets/Logo.png\'">' +
              '<div class="matched-info">' +
                '<span class="score-pill ' + sc + '">' + sl + ' \u00b7 ' + pct + '%</span>' +
                '<h4>' + esc(item.category || 'Item') + '</h4>' +
                '<p>' + esc(item.description || '') + '</p>' +
                '<p class="matched-location">&#128205; ' + esc(item.location_found || 'Location not specified') + '</p>' +
                '<div class="card-footer-row">' +
                  '<span class="status-badge">' + esc((item.status || 'UNCLAIMED').toUpperCase()) + '</span>' +
                  '<button class="btn-claim" onclick=\'openClaimModal(' + itemJson + ')\'>Claim This Item</button>' +
                '</div>' +
              '</div>';
            feed.appendChild(card);
          });
        })
        .catch(function(err) {
          btn.disabled = false;
          btn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg> Scan OSAS Inventory';
          console.error(err);
          feed.innerHTML = '<div class="feed-error">&#9888;&#65039; ' + esc(err.message || 'Something went wrong.') + '</div>';
        });
    }

    /* Claim modal state */
    var claimItem = null;
    var claimStep = 1;

    function openClaimModal(item) {
      claimItem = item;
      document.getElementById('modalItemImg').src          = item.image_path || '<?= APP_URL ?>/assets/Logo.png';
      document.getElementById('modalItemName').textContent = item.category || 'Item';
      document.getElementById('modalItemDesc').textContent = item.description || '';
      document.getElementById('modalItemLoc').textContent  = '\ud83d\udccd ' + (item.location_found || 'Location not specified');
      document.getElementById('studentAnswer').value       = '';
      updateCharCount();
      setStep(1);
      document.getElementById('claimModal').classList.add('open');
      document.body.style.overflow = 'hidden';
    }

    function closeModal() {
      document.getElementById('claimModal').classList.remove('open');
      document.body.style.overflow = '';
    }

    document.getElementById('claimModal').addEventListener('click', function(e) {
      if (e.target === this) closeModal();
    });

    function setStep(step) {
      claimStep = step;
      var s1   = document.getElementById('step1Content');
      var s2   = document.getElementById('step2Content');
      var n1   = document.getElementById('stepNode1');
      var n2   = document.getElementById('stepNode2');
      var line = document.getElementById('stepLine1');
      var sub  = document.getElementById('modalSubtitle');
      var pri  = document.getElementById('modalPrimaryBtn');
      var sec  = document.getElementById('modalSecondaryBtn');

      if (step === 1) {
        s1.style.display = ''; s2.style.display = 'none';
        n1.className = 'step-node active'; n2.className = 'step-node idle';
        line.className = 'step-line';
        sub.textContent = 'Step 1 of 2 \u2014 Confirm the item';
        pri.textContent = 'Yes, this is mine \u2192'; pri.disabled = false;
        sec.textContent = 'Cancel'; sec.onclick = closeModal;
      } else {
        s1.style.display = 'none'; s2.style.display = '';
        n1.className = 'step-node done'; n2.className = 'step-node active';
        line.className = 'step-line done';
        sub.textContent = 'Step 2 of 2 \u2014 Describe what you remember';
        pri.textContent = 'Submit Claim'; pri.disabled = false;
        sec.textContent = '\u2190 Back'; sec.onclick = function() { setStep(1); };
        document.getElementById('studentAnswer').focus();
      }
    }

    function appendPrompt(text) {
      var ta  = document.getElementById('studentAnswer');
      var cur = ta.value.trim();
      ta.value = cur ? cur + '\n' + text + ': ' : text + ': ';
      ta.focus();
      ta.setSelectionRange(ta.value.length, ta.value.length);
      updateCharCount();
    }

    function updateCharCount() {
      var len = document.getElementById('studentAnswer').value.length;
      document.getElementById('charCount').textContent = len + ' character' + (len !== 1 ? 's' : '') + (len < 20 ? ' \u2014 write at least a few details' : '');
    }

    function modalNext() {
      if (claimStep === 1) { setStep(2); return; }

      var answer = document.getElementById('studentAnswer').value.trim();
      if (answer.length < 10) {
        showToast('Please write a bit more \u2014 even a few details help staff verify.', 'error');
        return;
      }

      var pri = document.getElementById('modalPrimaryBtn');
      pri.disabled = true;
      pri.innerHTML = '<span class="spinner"></span>';

      // 1. Initialize a FormData payload instance
      var formData = new FormData();
      formData.append('item_id', claimItem.id);
      formData.append('student_answer', answer);

      // 2. Extract file attachment from left column input ('lostItemPhoto')
      var fileInput = document.getElementById('lostItemPhoto');
      if (fileInput && fileInput.files.length > 0) {
        formData.append('student_reference_photo', fileInput.files[0]);
      }

      // 3. Dispatch multi-part payload down to fixed claim-handler.php script
      fetch('<?= APP_URL ?>/student/claim-handler.php', {
        method: 'POST',
        // Content-Type header is left completely empty intentionally 
        // to let the browser assign form boundary parameters natively
        body: formData
      })
        .then(function(r) { return r.json(); })
        .then(function(res) {
          closeModal();
          if (res.success) {
            showToast('Claim submitted! OSAS staff will review your description shortly.', 'success');
            // Reload the view context after a short pause so updates match instantly
            setTimeout(function() { window.location.reload(); }, 1500);
          } else {
            showToast(res.message || 'Could not submit claim. Please try again.', 'error');
            pri.disabled = false;
            pri.textContent = 'Submit Claim';
          }
        })
        .catch(function() {
          pri.disabled = false;
          pri.textContent = 'Submit Claim';
          showToast('Network error. Please try again.', 'error');
        });
    }

    function esc(s) {
      if (!s) return '';
      return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');
    }
  </script>

</body>
</html>