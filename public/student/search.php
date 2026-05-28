<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../src/middleware/auth.php';
requireLogin();

$user = getCurrentUser();
if (isStaff()) {
    header('Location: ' . APP_URL . '/staff/dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>FIND IT — Search Lost Items</title>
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

    /* ── Search Box ── */
    .search-box { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 1.75rem 2rem; max-width: 760px; box-shadow: 0 1px 3px rgba(0,0,0,0.02); margin-bottom: 2rem; }
    .search-label { font-size: 0.875rem; font-weight: 600; color: #374151; margin-bottom: 8px; display: block; }
    .search-textarea { width: 100%; padding: 0.875rem 1rem; border: 1px solid #e2e8f0; border-radius: 8px; font-size: 0.9rem; font-family: inherit; resize: vertical; transition: border-color 0.2s; line-height: 1.5; }
    .search-textarea:focus { outline: none; border-color: #8b0000; box-shadow: 0 0 0 3px rgba(139,0,0,0.08); }
    .btn-search { margin-top: 12px; display: inline-flex; align-items: center; gap: 8px; background: #8b0000; color: #fff; border: none; padding: 0.75rem 1.5rem; border-radius: 8px; font-size: 0.9375rem; font-weight: 700; cursor: pointer; transition: background 0.2s; }
    .btn-search:hover { background: #a52a2a; }
    .btn-search:disabled { opacity: 0.6; cursor: not-allowed; }

    /* ── Loading ── */
    .loading-area { display: flex; align-items: center; gap: 12px; padding: 1.5rem; color: #64748b; font-size: 0.9rem; }
    .spinner { width: 22px; height: 22px; border: 3px solid #e2e8f0; border-top-color: #8b0000; border-radius: 50%; animation: spin 0.7s linear infinite; flex-shrink: 0; }
    @keyframes spin { to { transform: rotate(360deg); } }

    /* ── Results ── */
    .section-title { font-size: 1.125rem; font-weight: 700; color: #0f172a; margin-bottom: 1rem; }
    .results-grid { display: flex; flex-direction: column; gap: 1rem; max-width: 760px; }

    .result-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 1.25rem 1.5rem; display: flex; gap: 1.25rem; align-items: flex-start; box-shadow: 0 1px 3px rgba(0,0,0,0.02); transition: box-shadow 0.2s; }
    .result-card:hover { box-shadow: 0 4px 16px rgba(0,0,0,0.06); }
    .result-thumb { width: 72px; height: 72px; border-radius: 10px; object-fit: cover; border: 1px solid #e2e8f0; flex-shrink: 0; }
    .result-emoji { width: 72px; height: 72px; border-radius: 10px; background: #f1f5f9; display: flex; align-items: center; justify-content: center; font-size: 28px; flex-shrink: 0; }
    .result-body { flex: 1; min-width: 0; }
    .result-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; margin-bottom: 4px; }
    .result-name { font-size: 1rem; font-weight: 700; color: #0f172a; }
    .result-score { font-size: 0.875rem; font-weight: 700; padding: 2px 8px; border-radius: 6px; white-space: nowrap; }
    .score-high   { background: #dcfce7; color: #166534; }
    .score-medium { background: #fef3c7; color: #92400e; }
    .score-low    { background: #f1f5f9; color: #475569; }
    .result-meta { font-size: 0.8125rem; color: #64748b; margin-bottom: 8px; }
    .score-bar { height: 4px; background: #f1f5f9; border-radius: 4px; overflow: hidden; margin-bottom: 8px; }
    .score-fill { height: 100%; background: #8b0000; border-radius: 4px; transition: width 0.4s ease; }
    .result-reason { font-size: 0.8125rem; color: #475569; font-style: italic; margin-bottom: 12px; line-height: 1.5; }
    .btn-claim { display: inline-flex; align-items: center; gap: 6px; background: #8b0000; color: #fff; border: none; padding: 0.625rem 1.25rem; border-radius: 8px; font-size: 0.875rem; font-weight: 600; cursor: pointer; transition: background 0.2s; }
    .btn-claim:hover { background: #a52a2a; }

    .no-results { color: #64748b; font-size: 0.9375rem; padding: 2rem; background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; text-align: center; max-width: 760px; }

    /* ── Modal ── */
    .modal-overlay { position: fixed; inset: 0; background: rgba(15,23,42,0.5); display: flex; align-items: center; justify-content: center; z-index: 100; padding: 1rem; }
    .modal { background: #fff; border-radius: 20px; padding: 0; width: 100%; max-width: 520px; box-shadow: 0 20px 60px rgba(0,0,0,0.2); overflow: hidden; }
    .modal-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; padding: 1.5rem 1.75rem 1.25rem; border-bottom: 1px solid #f1f5f9; }
    .modal-title { font-size: 1.125rem; font-weight: 700; color: #0f172a; }
    .modal-meta { font-size: 0.8125rem; color: #64748b; margin-top: 3px; }
    .modal-close { background: #f1f5f9; border: none; width: 32px; height: 32px; border-radius: 8px; cursor: pointer; font-size: 1rem; display: flex; align-items: center; justify-content: center; color: #64748b; flex-shrink: 0; transition: background 0.2s; }
    .modal-close:hover { background: #e2e8f0; color: #0f172a; }
    .modal-body { padding: 1.5rem 1.75rem; }

    .modal-desc { font-size: 0.9rem; color: #475569; line-height: 1.6; margin-bottom: 1rem; }
    .info-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 1rem; margin-bottom: 1.25rem; font-size: 0.875rem; color: #475569; line-height: 1.5; }
    .info-box strong { display: block; color: #0f172a; margin-bottom: 4px; }
    .modal-actions { display: flex; gap: 0.75rem; justify-content: flex-end; }
    .btn-primary  { background: #8b0000; color: #fff; border: none; padding: 0.625rem 1.25rem; border-radius: 8px; font-size: 0.875rem; font-weight: 600; cursor: pointer; transition: background 0.2s; }
    .btn-primary:hover { background: #a52a2a; }
    .btn-secondary { background: #f1f5f9; color: #475569; border: none; padding: 0.625rem 1.25rem; border-radius: 8px; font-size: 0.875rem; font-weight: 600; cursor: pointer; transition: background 0.2s; }
    .btn-secondary:hover { background: #e2e8f0; }

    .ai-question-box { background: #fff5f5; border: 1px solid #fecaca; border-radius: 10px; padding: 1rem; margin-bottom: 1rem; }
    .ai-label    { font-size: 0.75rem; font-weight: 700; text-transform: uppercase; color: #991b1b; letter-spacing: 0.04em; margin-bottom: 6px; }
    .ai-question { font-size: 0.9375rem; color: #0f172a; line-height: 1.5; font-weight: 500; }
    .verify-textarea { width: 100%; padding: 0.875rem 1rem; border: 1px solid #e2e8f0; border-radius: 8px; font-size: 0.9rem; font-family: inherit; resize: vertical; margin-bottom: 1rem; }
    .verify-textarea:focus { outline: none; border-color: #8b0000; box-shadow: 0 0 0 3px rgba(139,0,0,0.08); }

    .modal-loading { display: flex; flex-direction: column; align-items: center; gap: 12px; padding: 2rem; color: #64748b; font-size: 0.9rem; }
    .modal-error   { background: #fee2e2; border-radius: 8px; padding: 0.875rem; color: #991b1b; font-size: 0.875rem; margin-bottom: 1rem; }
    .success-step  { text-align: center; }
    .success-icon  { width: 56px; height: 56px; background: #dcfce7; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; margin: 0 auto 1rem; color: #166534; }
    .success-step h3 { font-size: 1.125rem; font-weight: 700; color: #0f172a; margin-bottom: 8px; }
    .success-step p  { font-size: 0.875rem; color: #64748b; margin-bottom: 1.5rem; line-height: 1.5; }

    @media (max-width: 768px) {
      .sidebar { display: none; }
      .student-main { margin-left: 0; padding: 1.5rem 1rem; }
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

  <!-- Main -->
  <main class="student-main">
    <div class="page-header">
      <h1 class="page-title">Search Lost Items</h1>
      <p class="page-subtitle">Describe your item and our AI will find matches from all surrendered items at OSAS.</p>
    </div>

    <div class="search-box">
      <label class="search-label" for="searchDesc">Describe your lost item</label>
      <textarea id="searchDesc" class="search-textarea" rows="4"
        placeholder="Be detailed — color, brand, size, any stickers or marks, what was inside, where you last had it..."></textarea>
      <button class="btn-search" id="searchBtn" onclick="searchItems()">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        Search with AI
      </button>
    </div>

    <div id="loadingArea" class="loading-area" style="display:none">
      <div class="spinner"></div>
      <p>AI is comparing your description to all surrendered items...</p>
    </div>

    <div id="resultsArea" style="display:none">
      <p class="section-title" id="resultsTitle"></p>
      <div id="resultsList" class="results-grid"></div>
    </div>
  </main>

  <!-- Claim Modal -->
  <div id="claimModal" class="modal-overlay" style="display:none">
    <div class="modal">
      <div class="modal-header">
        <div>
          <p class="modal-title" id="modalItemName">Claim Item</p>
          <p class="modal-meta" id="modalItemMeta"></p>
        </div>
        <button class="modal-close" onclick="closeModal()">✕</button>
      </div>
      <div class="modal-body" id="modalBody"></div>
    </div>
  </div>

  <script>
    const UPLOAD_URL = '<?= rtrim(UPLOAD_URL, '/') ?>/';
    let currentItemId = null, currentClaimId = null, currentScore = null;

    async function searchItems() {
      const desc = document.getElementById('searchDesc').value.trim();
      if (!desc) { alert('Please describe your lost item first.'); return; }

      document.getElementById('loadingArea').style.display = 'flex';
      document.getElementById('resultsArea').style.display = 'none';
      document.getElementById('searchBtn').disabled = true;

      try {
        const res  = await fetch('<?= APP_URL ?>/api/search.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ description: desc })
        });
        const data = await res.json();

        document.getElementById('loadingArea').style.display = 'none';
        document.getElementById('resultsArea').style.display = 'block';

        if (!data.matches || data.matches.length === 0) {
          document.getElementById('resultsTitle').textContent = 'No matches found';
          document.getElementById('resultsList').innerHTML =
            '<p class="no-results">Your item may not have been surrendered yet. Check back later or visit the OSAS office directly.</p>';
          return;
        }

        document.getElementById('resultsTitle').textContent =
          `${data.matches.length} match${data.matches.length > 1 ? 'es' : ''} found`;
        document.getElementById('resultsList').innerHTML =
          data.matches.map(m => renderMatchCard(m)).join('');
      } catch (e) {
        document.getElementById('loadingArea').style.display = 'none';
        alert('Search failed. Please try again.');
      }
      document.getElementById('searchBtn').disabled = false;
    }

    function renderMatchCard({ item, score, reason }) {
      const pct = Math.round(score * 100);
      const scoreClass = pct >= 75 ? 'score-high' : pct >= 50 ? 'score-medium' : 'score-low';
      // Use UPLOAD_URL for images stored in uploads directory
      const img = item.image_path
        ? `<img src="${UPLOAD_URL}${item.image_path}" alt="" class="result-thumb">`
        : `<div class="result-emoji">${categoryEmoji(item.category)}</div>`;

      return `
        <div class="result-card">
          ${img}
          <div class="result-body">
            <div class="result-top">
              <p class="result-name">${escHtml(item.description)}</p>
              <span class="result-score ${scoreClass}">${pct}% match</span>
            </div>
            <p class="result-meta">${escHtml(item.location_found)} &bull; ${formatDate(item.date_found)}</p>
            <div class="score-bar"><div class="score-fill" style="width:${pct}%"></div></div>
            <p class="result-reason">"${escHtml(reason)}"</p>
            <button class="btn-claim"
              onclick="openClaim(${item.id}, ${score}, '${escHtml(item.description)}', '${escHtml(item.location_found)}')">
              This is mine — Claim it
            </button>
          </div>
        </div>`;
    }

    async function openClaim(itemId, score, name, meta) {
      currentItemId = itemId; currentScore = score;
      document.getElementById('modalItemName').textContent = name;
      document.getElementById('modalItemMeta').textContent = meta;
      document.getElementById('modalBody').innerHTML = renderConfirmStep();
      document.getElementById('claimModal').style.display = 'flex';
    }

    function renderConfirmStep() {
      return `
        <p class="modal-desc">You're about to claim this item. Our AI will ask you a verification question to confirm you're the real owner before OSAS releases it.</p>
        <div class="info-box">
          <strong>✦ How it works</strong>
          <p>You'll answer a question only the real owner would know. OSAS staff will review your answer before releasing the item.</p>
        </div>
        <div class="modal-actions">
          <button class="btn-secondary" onclick="closeModal()">Cancel</button>
          <button class="btn-primary" onclick="submitClaim()">Confirm Claim</button>
        </div>`;
    }

    async function submitClaim() {
      document.getElementById('modalBody').innerHTML =
        '<div class="modal-loading"><div class="spinner"></div><p>Generating verification question...</p></div>';
      try {
        const res  = await fetch('<?= APP_URL ?>/api/claims.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'submit', item_id: currentItemId, match_score: currentScore })
        });
        const data = await res.json();
        if (data.error) throw new Error(data.error);
        currentClaimId = data.id;
        document.getElementById('modalBody').innerHTML = renderVerifyStep(data.ai_question);
      } catch (e) {
        document.getElementById('modalBody').innerHTML =
          `<div class="modal-error">${e.message}</div><div class="modal-actions"><button class="btn-secondary" onclick="closeModal()">Close</button></div>`;
      }
    }

    function renderVerifyStep(question) {
      return `
        <div class="ai-question-box">
          <p class="ai-label">✦ AI Verification Question</p>
          <p class="ai-question">${escHtml(question)}</p>
        </div>
        <p class="modal-desc">Answer as specifically as possible. This is compared against OSAS records. Only the real owner can pass.</p>
        <textarea id="verifyAnswer" class="verify-textarea" rows="4" placeholder="Be specific and detailed..."></textarea>
        <div class="modal-actions">
          <button class="btn-secondary" onclick="closeModal()">Cancel</button>
          <button class="btn-primary" onclick="submitAnswer()">Submit Answer</button>
        </div>`;
    }

    async function submitAnswer() {
      const answer = document.getElementById('verifyAnswer').value.trim();
      if (!answer) { alert('Please provide an answer.'); return; }
      document.getElementById('modalBody').innerHTML =
        '<div class="modal-loading"><div class="spinner"></div><p>Submitting your answer...</p></div>';
      try {
        const res  = await fetch('<?= APP_URL ?>/api/claims.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'answer', claim_id: currentClaimId, answer })
        });
        const data = await res.json();
        if (data.error) throw new Error(data.error);
        document.getElementById('modalBody').innerHTML = `
          <div class="success-step">
            <div class="success-icon">✓</div>
            <h3>Claim Submitted!</h3>
            <p>OSAS staff will review your answer and verify your ownership. You'll be notified of their decision.</p>
            <div class="modal-actions" style="justify-content:center;">
              <a href="<?= APP_URL ?>/student/my-claims.php" class="btn-primary">View My Claims</a>
              <button class="btn-secondary" onclick="closeModal()">Done</button>
            </div>
          </div>`;
      } catch (e) {
        document.getElementById('modalBody').innerHTML =
          `<div class="modal-error">${e.message}</div><div class="modal-actions"><button class="btn-secondary" onclick="closeModal()">Close</button></div>`;
      }
    }

    function closeModal() {
      document.getElementById('claimModal').style.display = 'none';
      currentItemId = null; currentClaimId = null;
    }

    function categoryEmoji(cat) {
      const map = {'Bag / Backpack':'[BAG]','Electronics':'[ELC]','Accessories / Keys':'[KEY]','ID / Cards':'[ID]','Clothing':'[CLO]','Other':'[BOX]'};
      return map[cat] || '[BOX]';
    }
    function formatDate(d) {
      return new Date(d).toLocaleDateString('en-PH', { year:'numeric', month:'short', day:'numeric' });
    }
    function escHtml(s) {
      return String(s).replace(/[&<>"']/g, c =>
        ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }
  </script>
</body>
</html>
