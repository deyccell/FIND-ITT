<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/middleware/auth.php';
require_once __DIR__ . '/../../src/lib/audit.php';

// Fetch up to 100 recent entries for context logs
$auditLogs = getAuditLogs(100);

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdmin();

$currentUser = getCurrentUser();

// Load full user
if (isset($currentUser['id'])) {
    $userQuery = db()->prepare("SELECT id, name, email, avatar, role FROM users WHERE id = ? LIMIT 1");
    $userQuery->execute([$currentUser['id']]);
    $userData = $userQuery->fetch();
    if ($userData) $currentUser = $userData;
}

$message = ['type' => '', 'text' => ''];

/* =========================
   POST ACTIONS
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // PREAUTHORIZE STAFF
    if ($action === 'preauthorize') {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $domain = substr(strrchr($email, '@'), 1);

        if ($domain !== ALLOWED_EMAIL_DOMAIN) {
            $message = ['type' => 'error', 'text' => 'Invalid email domain.'];
        } else {
            $exists = db()->prepare("SELECT id FROM users WHERE email = ?");
            $exists->execute([$email]);

            if ($exists->fetch()) {
                $message = ['type' => 'error', 'text' => 'Email already exists.'];
            } else {
                db()->prepare("INSERT INTO users (google_id, email, name, role) VALUES (?, ?, 'Pending Registration', 'staff')")
                    ->execute(['pending_' . uniqid(), $email]);

                $message = ['type' => 'success', 'text' => 'Staff pre-authorized.'];
            }
        }
    }

    // UPDATE EMAIL
    if ($action === 'update_email') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $email = strtolower(trim($_POST['email'] ?? ''));

        if ($uid && $uid !== (int)$currentUser['id']) {
            $check = db()->prepare("SELECT name FROM users WHERE id = ?");
            $check->execute([$uid]);
            $userObj = $check->fetch();

            if ($userObj && $userObj['name'] !== 'Pending Registration') {
                $message = ['type' => 'error', 'text' => 'Cannot edit active accounts.'];
            } else {
                db()->prepare("UPDATE users SET email = ? WHERE id = ?")
                    ->execute([$email, $uid]);

                $message = ['type' => 'success', 'text' => 'Email updated.'];
            }
        }
    }

    // SOFT DELETE / TOGGLE DEACTIVATION FOR STAFF
    if ($action === 'delete_user') {
        $uid = (int)($_POST['user_id'] ?? 0);

        if ($uid && $uid !== (int)$currentUser['id']) {
            $target = db()->prepare("SELECT role, name, deleted_at FROM users WHERE id = ?");
            $target->execute([$uid]);
            $t = $target->fetch();

            if (!$t) {
                $message = ['type' => 'error', 'text' => 'User not found.'];
            }
            elseif ($t['role'] === 'admin') {
                $message = ['type' => 'error', 'text' => 'Admin accounts cannot be mutated.'];
            }
            elseif ($t['name'] === 'Pending Registration') {
                db()->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
                $message = ['type' => 'success', 'text' => 'Pending user permanently deleted.'];
            }
            else {
                // If already soft-deleted, restore them. Otherwise, soft-delete them.
                if (!empty($t['deleted_at'])) {
                    db()->prepare("UPDATE users SET deleted_at = NULL WHERE id = ?")->execute([$uid]);
                    $message = ['type' => 'success', 'text' => 'Staff account successfully reactivated.'];
                } else {
                    db()->prepare("UPDATE users SET deleted_at = NOW() WHERE id = ?")->execute([$uid]);
                    $message = ['type' => 'success', 'text' => 'Staff account deactivated (soft delete).'];
                }
            }
        }
    }

    // TOGGLE STUDENT SUSPENSION
    if ($action === 'toggle_suspend') {
        $uid = (int)($_POST['user_id'] ?? 0);

        if ($uid && $uid !== (int)$currentUser['id']) {
            $target = db()->prepare("SELECT status, role FROM users WHERE id = ?");
            $target->execute([$uid]);
            $t = $target->fetch();

            if ($t && $t['role'] === 'student') {
                $newStatus = ($t['status'] === 'suspended') ? 'active' : 'suspended';
                
                db()->prepare("UPDATE users SET status = ? WHERE id = ?")
                    ->execute([$newStatus, $uid]);

                $message = [
                    'type' => 'success', 
                    'text' => 'Student account has been ' . ($newStatus === 'suspended' ? 'suspended.' : 'reactivated.')
                ];
            }
        }
    }
}

/* =========================
   USERS FETCH & STATS
========================= */
$users = db()->query("
    SELECT id, google_id, name, email, role, avatar, status, deleted_at
    FROM users
    ORDER BY FIELD(role,'admin','staff','student'), name ASC
")->fetchAll();

$total = count($users);
$staffActive = count(array_filter($users, fn($u) => $u['role'] === 'staff' && !$u['deleted_at']));
$staffInactive = count(array_filter($users, fn($u) => $u['role'] === 'staff' && $u['deleted_at']));
$studCnt = count(array_filter($users, fn($u) => $u['role'] === 'student' && !$u['deleted_at']));

function initials(string $name): string {
    $parts = explode(' ', trim($name));
    return strtoupper(substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : ''));
}

$avColor = ['admin'=>'av-purple', 'staff'=>'av-green', 'student'=>'av-blue'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Find It — Dashboard</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= APP_URL ?>/css/style.css">
  <style>
    *, *::before, *::after {
        box-sizing: border-box;
        margin: 0;
        padding: 0;
    }

    :root {
        --bg-color: #f4f6f8;
        --card-bg: #ffffff;
        --card-border: #e5e7eb;
        --text-primary: #111827;
        --text-secondary: #6b7280;
        --accent-color: #800000;
        --accent-hover: #cf3333;
        --input-bg: #f9fafb;
        --input-border: #d1d5db;
        --sidebar-width: 260px;
    }

    body {
        font-family: 'Inter', system-ui, sans-serif;
        background: linear-gradient(to bottom right, #f8fafc, #eef2f7);
        color: var(--text-primary);
        min-height: 100vh;
        -webkit-font-smoothing: antialiased;
    }

    /* APP LAYOUT STRUCTURE */
    .app-layout {
        display: flex;
        min-height: 100vh;
    }

    /* SIDE PANEL NAVIGATION */
    .side-panel {
        width: var(--sidebar-width);
        background: #ffffff;
        border-right: 1px solid var(--card-border);
        display: flex;
        flex-direction: column;
        position: fixed;
        height: 100vh;
        left: 0;
        top: 0;
        z-index: 10;
    }

    .panel-brand {
        padding: 24px;
        display: flex;
        align-items: center;
        gap: 12px;
        border-bottom: 1px solid #f1f5f9;
    }

    .brand-icon {
        background: var(--accent-color);
        color: white;
        width: 36px;
        height: 36px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
    }

    .panel-menu {
        padding: 16px 12px;
        display: flex;
        flex-direction: column;
        gap: 6px;
        flex: 1;
    }

    .nav-item {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 16px;
        color: var(--text-secondary);
        text-decoration: none;
        border-radius: 12px;
        font-weight: 500;
        font-size: 14px;
        border: none;
        background: transparent;
        width: 100%;
        text-align: left;
        cursor: pointer;
        transition: .15s;
    }

    .nav-item:hover {
        background: #f3f4f6;
        color: var(--text-primary);
    }

    .nav-item.active {
        background: #fcf2f2;
        color: var(--accent-color);
    }

    .panel-footer {
        padding: 16px;
        border-top: 1px solid #f1f5f9;
    }

    /* MAIN CONTENT VIEWPORT */
    .main-viewport {
        margin-left: var(--sidebar-width);
        flex: 1;
        padding: 40px;
        max-width: 1200px;
    }

    .view-section {
        display: none;
        flex-direction: column;
        gap: 24px;
    }

    .view-section.active {
        display: flex;
    }

    /* TOP SUMMARY HEADER */
    .view-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 8px;
    }

    .user-chip {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 6px 14px 6px 8px;
        border-radius: 999px;
        background: #ffffff;
        border: 1px solid #e5e7eb;
    }

    /* CARDS & UTILITIES */
    .card {
        background: white;
        border: 1px solid #e5e7eb;
        border-radius: 18px;
        padding: 24px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.02);
    }

    .card-title { font-size: 18px; font-weight: 600; }
    .card-desc { color: var(--text-secondary); font-size: 14px; margin-top: 2px; margin-bottom: 16px;}
    .hidden { display: none !important; }

    /* STATS GRID */
    .stat-row {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 16px;
    }
    .stat-card {
        background: white;
        border: 1px solid #e5e7eb;
        border-radius: 16px;
        padding: 20px;
    }
    .stat-label { font-size: 11px; color: var(--text-secondary); text-transform: uppercase; font-weight: 600; margin-bottom: 4px; }
    .stat-num { font-size: 28px; font-weight: 600; }
    .c-blue { color: #2563eb; }
    .c-green { color: #059669; }
    .c-orange { color: #ea580c; }
    .c-purple { color: #7c3aed; }

    /* FORMS & TOOLBARS */
    .preauth-form { display: flex; gap: 12px; margin-top: 8px;}
    .input-wrapper { position: relative; flex: 1; }
    .input-wrapper input, .search-box input, .audit-filters select, .audit-filters input {
        width: 100%; height: 44px; border-radius: 10px; border: 1px solid var(--input-border);
        background: white; padding: 0 16px 0 40px; font-size: 14px; outline: none;
    }
    .input-icon { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #9ca3af; }
    .btn-primary, .btn-save, .btn-signout {
        height: 44px; border: none; background: var(--accent-color); color: white;
        padding: 0 20px; border-radius: 10px; cursor: pointer; font-weight: 500; transition: .15s;
        display: inline-flex; align-items: center; gap: 8px; text-decoration: none; font-size: 14px;
    }
    .btn-primary:hover, .btn-save:hover { background: var(--accent-hover); }
    .btn-signout { background: #1f2937; width: 100%; justify-content: center; }
    .btn-signout:hover { background: #111827; }

    /* TABLE COMMONS */
    .table-toolbar { display: flex; justify-content: space-between; margin-bottom: 16px; gap: 12px; align-items: center; }
    .filter-tabs { display: flex; gap: 6px; }
    .ftab { border: 1px solid #d1d5db; background: white; color: #374151; border-radius: 999px; padding: 6px 14px; cursor: pointer; font-size: 13px; }
    .ftab.active { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .search-box input { width: 240px; }
    .user-table { width: 100%; border-collapse: collapse; text-align: left; }
    .user-table th { padding: 12px 16px; font-size: 12px; color: var(--text-secondary); border-bottom: 1px solid #e5e7eb; text-transform: uppercase; letter-spacing: 0.05em;}
    .user-table td { padding: 14px 16px; border-bottom: 1px solid #f1f5f9; font-size: 14px; }
    .user-table tbody tr:hover td { background: #f8fafc; }

    /* SYSTEM AVATARS & BADGES */
    .user-cell { display: flex; align-items: center; gap: 12px; }
    .av { width: 34px; height: 34px; border-radius: 50%; overflow: hidden; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 600; }
    .av img { width: 100%; height: 100%; object-fit: cover; }
    .av-blue { background: #dbeafe; color: #2563eb; }
    .av-green { background: #d1fae5; color: #059669; }
    .av-purple { background: #ede9fe; color: #7c3aed; }
    .badge { display: inline-flex; align-items: center; padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; }
    .badge-admin { background: #ede9fe; color: #7c3aed; }
    .badge-staff { background: #d1fae5; color: #059669; }
    .badge-student { background: #dbeafe; color: #2563eb; }

    /* ALERTS */
    .alert { display: flex; align-items: center; gap: 10px; padding: 14px 16px; border-radius: 12px; font-size: 14px; margin-bottom: 12px;}
    .alert-success { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
    .alert-error { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }

    /* AUDIT LAYOUT EXTENSIONS */
    .audit-filters { display: flex; gap: 10px; width: 100%; }
    .audit-filters .search-box { flex: 2; }
    .audit-filters select, .audit-filters input[type="date"] { flex: 1; padding-left: 14px; }
    .details-block { font-size: 12px; color: #4b5563; line-height: 1.5; background: #f9fafb; padding: 6px 10px; border-radius: 6px; border: 1px solid #f1f5f9; max-width: 320px; word-break: break-all;}

    /* MODAL */
    .modal-bg { position: fixed; inset: 0; background: rgba(0,0,0,.3); display: none; align-items: center; justify-content: center; z-index: 100; }
    .modal-bg.open { display: flex; }
    .modal { width: 100%; max-width: 400px; background: white; border-radius: 16px; padding: 24px; box-shadow: 0 20px 50px rgba(0,0,0,.1); }
    .modal-head { display: flex; justify-content: space-between; margin-bottom: 16px; font-weight: 600; }
    .modal-close { background: none; border: none; cursor: pointer; font-size: 18px; color: #9ca3af; }
    .modal-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 16px; }

    @media (max-width: 992px) {
        .side-panel { width: 70px; }
        .panel-brand span, .nav-item span, .panel-footer a span { display: none; }
        .main-viewport { margin-left: 70px; padding: 20px; }
        .stat-row { grid-template-columns: repeat(2, 1fr); }
    }
  </style>
</head>
<body>
<div class="app-layout">
  
  <aside class="side-panel">
    <div class="panel-brand" style="display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 32px 20px 24px 20px; gap: 14px;">
      <div class="brand-icon" style="background: #ffffff; width: 80px; height: 80px; min-width: 80px; border-radius: 20px; border: 1px solid #eef2f6; box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.03); overflow: hidden; display: flex; align-items: center; justify-content: center; padding: 14px;">
        <?php if (file_exists(__DIR__ . '/../assets/Logo.png')): ?>
          <img src="<?= APP_URL ?>/assets/Logo.png" alt="Logo" style="width: 100%; height: 100%; object-fit: contain;">
        <?php else: ?>
          <span style="font-size: 36px; color: #7f1d1d; font-weight: bold;">〇</span>
        <?php endif; ?>
      </div>
      
      <div style="display: flex; flex-direction: column; gap: 2px;">
        <span style="font-weight: 700; font-size: 18px; letter-spacing: -0.3px; color: #0f172a; text-transform: uppercase;">FIND IT</span>
        <span style="font-size: 11px; color: #64748b; font-weight: 600; letter-spacing: 0.5px; text-transform: uppercase;">Admin Portal</span>
      </div>
    </div>
    <nav class="panel-menu">
      <button class="nav-item active" id="btn-users" onclick="switchView('users')">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        <span>User Management</span>
      </button>
      
      <button class="nav-item" id="btn-audit" onclick="switchView('audit')">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        <span>System Audit Logs</span>
      </button>
    </nav>
    
    <div class="panel-footer">
      <a href="<?= APP_URL ?>/auth/logout.php" class="btn-signout">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        <span>Sign out</span>
      </a>
    </div>
  </aside>

  <main class="main-viewport">
    
    <div class="view-header">
      <div>
        <h1 style="font-size:22px; font-weight:600;" id="view-title">User Management</h1>
      </div>
      <div class="user-chip">
        <div style="width: 26px; height: 26px; border-radius: 50%; overflow: hidden; background-color: #f0f0f0;">
          <?php if (!empty($currentUser['avatar'])): ?>
            <img src="<?= htmlspecialchars($currentUser['avatar']) ?>?sz=30" style="width:100%; height:100%; object-fit:cover;" alt="">
          <?php else: ?>
            <div style="width:100%; height:100%; background:linear-gradient(135deg, #800000, #cf3333); color:white; font-size:10px; font-weight:600; display:flex; align-items:center; justify-content:center;"><?= isset($currentUser['name']) ? strtoupper(substr($currentUser['name'], 0, 2)) : '??' ?></div>
          <?php endif; ?>
        </div>
        <span style="font-size:13px; font-weight:500; color:var(--text-primary);"><?= htmlspecialchars($currentUser['name'] ?? 'Admin') ?></span>
      </div>
    </div>

    <?php if ($message['text']): ?>
      <div id="alertBox" class="alert alert-<?= $message['type'] ?>">
        <span style="font-weight:bold;"><?= $message['type'] === 'success' ? '✓' : '✕' ?></span>
        <?= htmlspecialchars($message['text']) ?>
      </div>
    <?php endif; ?>

    <!-- SECTION: USER MANAGEMENT -->
    <section id="view-users-section" class="view-section active">
      <div class="stat-row">
        <div class="stat-card">
          <p class="stat-label">Total System Users</p>
          <p class="stat-num c-blue"><?= $total ?></p>
        </div>
        <div class="stat-card">
          <p class="stat-label">Active Accounts</p>
          <p class="stat-num c-green"><?= $staffActive ?></p>
        </div>
        <div class="stat-card">
          <p class="stat-label">Deactivated Accounts</p>
          <p class="stat-num c-orange"><?= $staffInactive ?></p>
        </div>
        <div class="stat-card">
          <p class="stat-label">Registered Students</p>
          <p class="stat-num c-purple"><?= $studCnt ?></p>
        </div>
      </div>

      <div class="card">
        <h2 class="card-title">Pre-authorize staff access</h2>
        <p class="card-desc">Users will be automatically assigned authorized roles on their initial Google auth login session lifecycle.</p>
        <form method="POST" class="preauth-form">
          <input type="hidden" name="action" value="preauthorize">
          <div class="input-wrapper">
            <span class="input-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
            </span>
            <input type="email" name="email" placeholder="username@<?= ALLOWED_EMAIL_DOMAIN ?>" required>
          </div>
          <button type="submit" class="btn-primary">Grant Authorization</button>
        </form>
      </div>

      <div class="card" style="padding: 20px;">
        <div class="table-toolbar">
          <div class="filter-tabs">
            <button class="ftab active" data-role="all" onclick="filterUserTab('all', this)">All Accounts</button>
            <button class="ftab" data-role="admin" onclick="filterUserTab('admin', this)">Admins</button>
            <button class="ftab" data-role="staff" onclick="filterUserTab('staff', this)">Staff</button>
            <button class="ftab" data-role="student" onclick="filterUserTab('student', this)">Students</button>
          </div>
          <div class="search-box">
            <span class="input-icon" style="left:12px;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg></span>
            <input type="text" id="userInputSearch" placeholder="Search accounts..." oninput="applyUserFilter()">
          </div>
        </div>

        <div style="overflow-x: auto;">
          <table class="user-table">
            <thead>
              <tr>
                <th style="width: 40%;">User Profile Identification</th>
                <th style="width: 30%;">Email Destination</th>
                <th style="width: 15%;">Role Profile</th>
                <th style="width: 15%;">Actions</th>
              </tr>
            </thead>
            <tbody id="userTableBody">
              <?php foreach ($users as $u): ?>
                <?php
                  $isMe      = (int)$u['id'] === (int)$currentUser['id'];
                  $isAdmin   = $u['role'] === 'admin';
                  $isPending = $u['name'] === 'Pending Registration';
                  $isDeleted = !empty($u['deleted_at']);
                  $avClass   = $avColor[$u['role']] ?? 'av-blue';
                  $inits     = initials($u['name']);
                ?>
                <tr class="user-row" data-role="<?= htmlspecialchars($u['role']) ?>" data-name="<?= strtolower(htmlspecialchars($u['name'])) ?>" data-email="<?= strtolower(htmlspecialchars($u['email'])) ?>">
                  <td>
                    <div class="user-cell">
                      <div class="av <?= $avClass ?>">
                        <?php if ($u['avatar'] && !$isPending): ?>
                          <img src="<?= htmlspecialchars($u['avatar']) ?>" alt="">
                        <?php else: ?>
                          <?= $isPending ? '?' : $inits ?>
                        <?php endif; ?>
                      </div>
                      <span class="<?= $isPending ? 'uemail' : 'uname' ?>" style="<?= $isPending ? 'font-style: italic;' : '' ?>">
                        <?= htmlspecialchars($u['name']) ?>
                      </span>
                    </div>
                  </td>
                  <td><span class="uemail"><?= htmlspecialchars($u['email']) ?></span></td>
                  <td>
                    <span class="badge badge-<?= $u['role'] ?>"><?= ucfirst($u['role']) ?></span>
                    <?php if (($u['status'] ?? 'active') === 'suspended'): ?>
                      <span style="display:block;color:#d97706;font-size:11px;font-weight:600;margin-top:2px;">Suspended</span>
                    <?php endif; ?>
                    <?php if ($isDeleted): ?>
                      <span style="display:block;color:#dc2626;font-size:11px;font-weight:600;margin-top:2px;">Inactive</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div class="actions" style="display: flex; gap: 8px; align-items: center;">
                      <?php if ($isMe): ?>
                        <span style="font-size:12px; color:var(--text-secondary); font-style:italic;">Current Session</span>
                      <?php else: ?>
                        
                        <?php if ($u['role'] === 'student'): ?>
                          <form method="POST" style="margin:0;">
                            <input type="hidden" name="action" value="toggle_suspend">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            
                            <?php if (($u['status'] ?? 'active') === 'suspended'): ?>
                              <button type="submit" class="ftab" 
                                      style="color:#16a34a; border-color:#bbf7d0; background:#f0fdf4; padding:4px 10px; cursor:pointer; transition: all 0.2s ease;">
                                Reactivate
                              </button>
                            <?php else: ?>
                              <button type="submit" class="ftab" 
                                      style="color:#d97706; border-color:#fef3c7; background:#fffbeb; padding:4px 10px; cursor:pointer; transition: all 0.2s ease;"
                                      onclick="return confirm('Suspend this student from claiming items?')">
                                Suspend
                              </button>
                            <?php endif; ?>
                          </form>
                        
                        <?php else: ?>
                          <?php if ($isPending): ?>
                            <button class="ftab" style="padding:4px 10px;" onclick="openEditModal(<?= $u['id'] ?>, '<?= $u['email'] ?>')">Edit</button>
                          <?php endif; ?>

                          <form method="POST" style="margin:0;">
                            <input type="hidden" name="action" value="delete_user">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            
                            <?php if ($isDeleted): ?>
                              <button type="submit" class="ftab" style="color:#16a34a; border-color:#bbf7d0; background:#f0fdf4; padding:4px 10px; cursor:pointer;">
                                Reactivate
                              </button>
                            <?php else: ?>
                              <button type="submit" class="ftab" style="color:#dc2626; border-color:#fca5a5; background:#fff5f5; padding:4px 10px; cursor:pointer;" onclick="return confirm('Deactivate this staff member account?')">
                                <?= $isPending ? 'Delete' : 'Deactivate' ?>
                              </button>
                            <?php endif; ?>
                          </form>
                        <?php endif; ?>

                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- SECTION: SYSTEM AUDIT LOGS -->
    <section id="view-audit-section" class="view-section">
      <div class="stat-row">
        <div class="stat-card">
          <p class="stat-label">Total Logs</p>
          <p class="stat-num c-purple"><?= count($auditLogs) ?></p>
        </div>
        <div class="stat-card">
          <p class="stat-label">Account Changes</p>
          <p class="stat-num c-blue" id="stat-mutations">0</p>
        </div>
        <div class="stat-card">
          <p class="stat-label">Approvals</p>
          <p class="stat-num c-green" id="stat-approvals">0</p>
        </div>
        <div class="stat-card">
          <p class="stat-label">System Warnings</p>
          <p class="stat-num c-orange" id="stat-failures">0</p>
        </div>
      </div>

      <div class="card" style="padding: 20px;">
        <div class="table-toolbar" style="flex-direction: column; align-items: flex-start; gap: 14px;">
          <div class="audit-filters" style="display: flex; gap: 12px; width: 100%; flex-wrap: wrap;">
            <div class="search-box" style="flex: 1; min-width: 240px;">
              <span class="input-icon" style="left:12px;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg></span>
              <input type="text" id="auditActorSearch" placeholder="Search by name, keywords or description details..." oninput="applyAuditFilters()" style="width: 100%;">
            </div>
            
            <select id="auditActionFilter" onchange="applyAuditFilters()" style="padding: 0 12px; height: 40px; border-radius: 8px; border: 1px solid #e2e8f0; background: #fff; min-width: 200px;">
              <option value="all">All Operations</option>
              <option value="item_logged">New Item Logged</option>
              <option value="claim_submitted">Claim Submitted</option>
              <option value="claim_approved">Claim Approved & Released</option>
              <option value="claim_rejected">Claim Rejected Queue</option>
              <option value="user_suspended">User Suspended</option>
              <option value="user_deactivated">User Deactivated</option>
              <option value="preauth_staff">Pre-authenticated Staff</option>
            </select>

            <input type="date" id="auditDateFilter" onchange="applyAuditFilters()" style="padding: 0 12px; height: 40px; border-radius: 8px; border: 1px solid #e2e8f0; background: #fff;">
          </div>
        </div>

        <div style="overflow-x: auto;">
          <table class="user-table dynamic-audit-table">
            <thead>
              <tr>
                <th style="width: 22%;">Timestamp</th>
                <th style="width: 22%;">Action Lifecycle</th>
                <th style="width: 22%;">Done By</th>
                <th style="width: 34%;">Extra Parameters / Logs Summary</th>
              </tr>
            </thead>
            <tbody id="auditTableBody">
              <?php if (empty($auditLogs)): ?>
                <tr><td colspan="4" style="text-align:center; color:var(--text-secondary);">No history found in the database.</td></tr>
              <?php else: ?>
                <?php foreach ($auditLogs as $log): ?>
                  <tr class="audit-row interactive-row" 
                      data-action="<?= htmlspecialchars($log['action']) ?>" 
                      data-actor="<?= strtolower(htmlspecialchars($log['actor_name'] ?? 'System')) ?>" 
                      data-date="<?= substr($log['created_at'], 0, 10) ?>" 
                      data-details="<?= strtolower(htmlspecialchars($log['details'])) ?>"
                      data-item-id="<?= htmlspecialchars($log['item_id'] ?? '-') ?>"
                      data-claim-id="<?= htmlspecialchars($log['claim_id'] ?? '-') ?>"
                      data-actor-snapshot='<?= htmlspecialchars($log['actor_snapshot'] ?? '{}', ENT_QUOTES, 'UTF-8') ?>'
                      data-item-snapshot='<?= htmlspecialchars($log['item_snapshot'] ?? '{}', ENT_QUOTES, 'UTF-8') ?>'
                      data-claim-snapshot='<?= htmlspecialchars($log['claim_snapshot'] ?? '{}', ENT_QUOTES, 'UTF-8') ?>'
                      onclick="openSnapshotFlyout(this)"
                      style="cursor: pointer;">
                    <td style="font-size:13px; font-variant-numeric: tabular-nums;"><?= htmlspecialchars($log['created_at']) ?></td>
                    <td><span class="badge badge-admin" style="font-family: monospace; font-size:11px;"><?= htmlspecialchars($log['action']) ?></span></td>
                    <td style="font-weight: 500;"><?= htmlspecialchars($log['actor_name'] ?? 'System') ?></td>
                    <td>
                      <div class="details-block" style="max-width: 320px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-size:12px; color: var(--text-secondary);">
                        <?php
                          $details = json_decode($log['details'], true);
                          if ($details && is_array($details)) {
                              $lines = [];
                              foreach ($details as $k => $v) {
                                  $lines[] = $k . ": " . (is_array($v) ? json_encode($v) : $v);
                              }
                              echo htmlspecialchars(implode(', ', $lines));
                          } else {
                              echo htmlspecialchars($log['details'] ?? '{}');
                          }
                        ?>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
              <tr class="empty-row hidden" id="auditEmptyRow"><td colspan="4" style="text-align:center; color:var(--text-secondary);">No logs match your filters.</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

  </main>
</div>

<!-- MODAL: AMEND TARGET ADDRESS ENTRY -->
<div class="modal-bg" id="editModal">
  <div class="modal">
    <div class="modal-head">
      <h3>Amend Target Address Entry</h3>
      <button class="modal-close" onclick="closeModal()">✕</button>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="update_email">
      <input type="hidden" name="user_id" id="modalUserId">
      <div style="margin-bottom:14px;">
        <label style="font-size:12px; font-weight:600; margin-bottom:4px; display:block; color:var(--text-secondary);">Email Address Reference</label>
        <input type="email" name="email" id="modalEmailInput" style="width:100%; height:40px; padding:0 12px; border-radius:8px; border:1px solid #d1d5db;" required>
      </div>
      <div class="modal-actions">
        <button type="button" class="ftab" onclick="closeModal()">Cancel</button>
        <button type="submit" class="btn-primary" style="height:36px;">Save changes</button>
      </div>
    </form>
  </div>
</div>

<!-- SIDE FLYOUT PANE: AUDIT TIMELINE SNAPSHOT LOG DETAILS -->
<div class="flyout-overlay" id="auditFlyout" onclick="closeSnapshotFlyout(event)">
  <div class="flyout-pane" onclick="event.stopPropagation()">
    <div class="flyout-header" style="display:flex; justify-content:space-between; align-items:center; padding: 24px 28px; border-bottom: 1px solid #f1f5f9;">
      <div>
        <span id="flyoutBadge" class="badge badge-admin" style="font-family: monospace; font-size:11px; display:inline-block; margin-bottom:6px;">action_log</span>
        <h3 style="font-size:18px; font-weight:600; color:#0f172a; margin:0;">Transaction Metadata</h3>
      </div>
      <button class="modal-close" onclick="closeSnapshotFlyout(null)" style="background:none; border:none; font-size:20px; cursor:pointer; color:#94a3b8;">✕</button>
    </div>
    
    <div class="flyout-content" style="padding: 28px; display:flex; flex-direction:column; gap:24px; max-height: calc(100vh - 100px); overflow-y:auto;">
      <div>
        <h4 style="font-size:12px; text-transform:uppercase; color:#64748b; letter-spacing:0.5px; margin:0 0 8px 0;">Execution Timestamp</h4>
        <p id="flyoutTime" style="font-size:14px; color:#1e293b; margin:0; font-weight:500;"></p>
      </div>

      <div>
        <h4 style="font-size:12px; text-transform:uppercase; color:#64748b; letter-spacing:0.5px; margin:0 0 8px 0;">Actor Demographics</h4>
        <p id="flyoutActor" style="font-size:14px; color:#1e293b; margin:0; font-weight:500;"></p>
      </div>

      <div style="display:flex; gap:16px;">
        <div style="flex:1;">
          <h4 style="font-size:12px; text-transform:uppercase; color:#64748b; letter-spacing:0.5px; margin:0 0 6px 0;">Target Item ID</h4>
          <span id="flyoutItemId" style="font-family:monospace; font-size:13px; background:#f1f5f9; padding:4px 8px; border-radius:4px; color:#334155;">-</span>
        </div>
        <div style="flex:1;">
          <h4 style="font-size:12px; text-transform:uppercase; color:#64748b; letter-spacing:0.5px; margin:0 0 6px 0;">Target Claim ID</h4>
          <span id="flyoutClaimId" style="font-family:monospace; font-size:13px; background:#f1f5f9; padding:4px 8px; border-radius:4px; color:#334155;">-</span>
        </div>
      </div>

      <div>
        <h4 style="font-size:12px; text-transform:uppercase; color:#64748b; letter-spacing:0.5px; margin:0 0 8px 0;">Extended Payload Logs</h4>
        <pre id="flyoutDetails" style="background:#f8fafc; border:1px solid #e2e8f0; padding:14px; border-radius:8px; font-size:12px; color:#334155; margin:0; white-space:pre-wrap; font-family:monospace;"></pre>
      </div>

      <div>
        <h4 style="font-size:12px; text-transform:uppercase; color:#64748b; letter-spacing:0.5px; margin:0 0 8px 0;">Immutable Point-in-Time State Snapshots</h4>
        <div style="display:flex; flex-direction:column; gap:10px; margin-top:8px;">
          <button class="ftab" onclick="toggleSnapshotSubtree('actor')" style="width:100%; text-align:left; justify-content:space-between; display:flex; padding:10px 14px;">
            <span>Actor Snapshot Profile</span> <span id="arrow-actor">▼</span>
          </button>
          <pre id="snapshot-actor" class="snapshot-json hidden" style="background:#f1f5f9; padding:12px; border-radius:6px; font-size:11px; font-family:monospace; margin:0; overflow-x:auto;"></pre>

          <button class="ftab" onclick="toggleSnapshotSubtree('item')" style="width:100%; text-align:left; justify-content:space-between; display:flex; padding:10px 14px;">
            <span>Asset Item Snapshot State</span> <span id="arrow-item">▼</span>
          </button>
          <pre id="snapshot-item" class="snapshot-json hidden" style="background:#f1f5f9; padding:12px; border-radius:6px; font-size:11px; font-family:monospace; margin:0; overflow-x:auto;"></pre>

          <button class="ftab" onclick="toggleSnapshotSubtree('claim')" style="width:100%; text-align:left; justify-content:space-between; display:flex; padding:10px 14px;">
            <span>Claims Verification Snapshot Matrix</span> <span id="arrow-claim">▼</span>
          </button>
          <pre id="snapshot-claim" class="snapshot-json hidden" style="background:#f1f5f9; padding:12px; border-radius:6px; font-size:11px; font-family:monospace; margin:0; overflow-x:auto;"></pre>
        </div>
      </div>
    </div>
  </div>
</div>

<style>
.flyout-overlay {
    position: fixed;
    top: 0; right: 0; bottom: 0; left: 0;
    background: rgba(15, 23, 42, 0.15);
    backdrop-filter: blur(4px);
    z-index: 2000;
    opacity: 0;
    visibility: hidden;
    transition: opacity 0.25s cubic-bezier(0.4, 0, 0.2, 1), visibility 0.25s;
}
.flyout-overlay.open {
    opacity: 1;
    visibility: visible;
}
.flyout-pane {
    position: fixed;
    top: 0; right: -460px; bottom: 0;
    width: 100%; max-width: 460px;
    background: #ffffff;
    box-shadow: -10px 0 50px -12px rgba(0, 0, 0, 0.12);
    z-index: 2001;
    transition: right 0.25s cubic-bezier(0.4, 0, 0.2, 1);
    display: flex;
    flex-direction: column;
}
.flyout-overlay.open .flyout-pane {
    right: 0;
}
.interactive-row:hover {
    background-color: #f8fafc !important;
}
.snapshot-json {
    white-space: pre-wrap;
    word-break: break-all;
}
.hidden { display: none !important; }
</style>

<script>
function switchView(target) {
    document.querySelectorAll('.view-section').forEach(el => el.classList.remove('active'));
    document.querySelectorAll('.nav-item').forEach(el => el.classList.remove('active'));
    
    document.getElementById(`view-${target}-section`).classList.add('active');
    document.getElementById(`btn-${target}`).classList.add('active');
    
    document.getElementById('view-title').innerText = target === 'users' ? 'User Management' : 'System Activity Audit Log';
}

let currentUserRole = 'all';
function filterUserTab(role, el) {
    currentUserRole = role;
    document.querySelectorAll('.filter-tabs .ftab').forEach(t => t.classList.remove('active'));
    el.classList.add('active');
    applyUserFilter();
}

function applyUserFilter() {
    const query = document.getElementById('userInputSearch').value.toLowerCase();
    const rows = document.querySelectorAll('#userTableBody .user-row');
    
    rows.forEach(row => {
        const roleMatches = (currentUserRole === 'all' || row.dataset.role === currentUserRole);
        const textMatches = (!query || row.dataset.name.includes(query) || row.dataset.email.includes(query));
        const show = roleMatches && textMatches;
        row.classList.toggle('hidden', !show);
    });
}

function applyAuditFilters() {
    const searchVal = document.getElementById('auditActorSearch').value.toLowerCase();
    const actionVal = document.getElementById('auditActionFilter').value;
    const dateVal = document.getElementById('auditDateFilter').value;
    const rows = document.querySelectorAll('#auditTableBody .audit-row');
    let visibleCount = 0;

    rows.forEach(row => {
        const actionMatch = (actionVal === 'all' || row.dataset.action === actionVal);
        const dateMatch = (!dateVal || row.dataset.date === dateVal);
        const textMatch = (!searchVal || row.dataset.actor.includes(searchVal) || row.dataset.details.includes(searchVal));
        
        const show = actionMatch && dateMatch && textMatch;
        row.classList.toggle('hidden', !show);
        if (show) visibleCount++;
    });

    document.getElementById('auditEmptyRow').classList.toggle('hidden', visibleCount > 0);
}

function computeAuditMetrics() {
    const rows = document.querySelectorAll('#auditTableBody .audit-row');
    let mutations = 0, approvals = 0, failures = 0;

    rows.forEach(row => {
        const act = row.dataset.action;
        if (act.includes('deactivated') || act.includes('update') || act.includes('delete') || act.includes('suspend')) mutations++;
        if (act.includes('approve') || act.includes('auth')) approvals++;
        if (act.includes('fail') || act.includes('error') || act.includes('reject')) failures++;
    });

    document.getElementById('stat-mutations').innerText = mutations;
    document.getElementById('stat-approvals').innerText = approvals;
    document.getElementById('stat-failures').innerText = failures;
}

function openSnapshotFlyout(rowElement) {
    document.getElementById('flyoutBadge').innerText = rowElement.dataset.action;
    document.getElementById('flyoutTime').innerText = rowElement.querySelector('td').innerText;
    document.getElementById('flyoutActor').innerText = rowElement.dataset.actor.toUpperCase();
    document.getElementById('flyoutItemId').innerText = rowElement.dataset.itemId;
    document.getElementById('flyoutClaimId').innerText = rowElement.dataset.claimId;

    try {
        const detailsObj = JSON.parse(rowElement.dataset.details);
        document.getElementById('flyoutDetails').innerText = JSON.stringify(detailsObj, null, 4);
    } catch(e) {
        document.getElementById('flyoutDetails').innerText = rowElement.dataset.details;
    }

    parseSnapshotContent('actor', rowElement.dataset.actorSnapshot);
    parseSnapshotContent('item', rowElement.dataset.itemSnapshot);
    parseSnapshotContent('claim', rowElement.dataset.claimSnapshot);

    document.getElementById('auditFlyout').classList.add('open');
}

function parseSnapshotContent(key, rawData) {
    const box = document.getElementById(`snapshot-${key}`);
    const arrow = document.getElementById(`arrow-${key}`);
    box.classList.add('hidden');
    arrow.innerText = '▼';
    
    try {
        const parsed = typeof rawData === 'string' ? JSON.parse(rawData) : rawData;
        if (!parsed || Object.keys(parsed).length === 0) {
            box.innerText = "No point-in-time snapshot ledger tracked for this state.";
        } else {
            box.innerText = JSON.stringify(parsed, null, 4);
        }
    } catch(e) {
        box.innerText = "Empty state.";
    }
}

function toggleSnapshotSubtree(key) {
    const box = document.getElementById(`snapshot-${key}`);
    const arrow = document.getElementById(`arrow-${key}`);
    const isOpen = !box.classList.contains('hidden');
    
    box.classList.toggle('hidden', isOpen);
    arrow.innerText = isOpen ? '▼' : '▲';
}

function closeSnapshotFlyout(event) {
    if (!event || event.target.classList.contains('flyout-overlay') || event.target.innerHTML === '✕') {
        document.getElementById('auditFlyout').classList.remove('open');
    }
}

function openEditModal(userId, currentEmail) {
    document.getElementById('modalUserId').value = userId;
    document.getElementById('modalEmailInput').value = currentEmail;
    document.getElementById('editModal').classList.add('open');
}

function closeModal() {
    document.getElementById('editModal').classList.remove('open');
}

document.addEventListener("DOMContentLoaded", () => {
    computeAuditMetrics();
    
    const alertBox = document.getElementById('alertBox');
    if (alertBox) {
        setTimeout(() => {
            alertBox.style.transition = 'opacity .4s ease';
            alertBox.style.opacity = '0';
            setTimeout(() => alertBox.remove(), 400);
        }, 3000);
    }
});
</script>
</body>
</html>