<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../src/middleware/auth.php';

if (session_status() === PHP_SESSION_NONE) session_start();
requireAdmin();

$currentUser = getCurrentUser();

// Fetch complete user data including avatar from database
if (isset($currentUser['id'])) {
    $userQuery = db()->prepare("SELECT id, name, email, avatar, role FROM users WHERE id = ? LIMIT 1");
    $userQuery->execute([$currentUser['id']]);
    $userData = $userQuery->fetch();
    if ($userData) {
        $currentUser = $userData; // Replace with complete data from DB
    }
}
$message = ['type' => '', 'text' => ''];

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'preauthorize') {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $domain = substr(strrchr($email, '@'), 1);
        if ($domain !== ALLOWED_EMAIL_DOMAIN) {
            $message = ['type' => 'error', 'text' => 'Only @' . ALLOWED_EMAIL_DOMAIN . ' emails are allowed.'];
        } else {
            $exists = db()->prepare("SELECT id FROM users WHERE email = ?");
            $exists->execute([$email]);
            if ($exists->fetch()) {
                $message = ['type' => 'error', 'text' => 'This email is already registered in the system.'];
            } else {
                db()->prepare("INSERT INTO users (google_id, email, name, role) VALUES (?, ?, 'Pending Registration', 'staff')")
                    ->execute(['pending_' . uniqid(), $email]);
                $message = ['type' => 'success', 'text' => 'Staff access pre-authorized for ' . htmlspecialchars($email) . '.'];
            }
        }
    }

    if ($action === 'update_email') {
        $uid   = (int)($_POST['user_id'] ?? 0);
        $email = strtolower(trim($_POST['email'] ?? ''));
        $domain = substr(strrchr($email, '@'), 1);

        if ($uid && $uid !== (int)$currentUser['id']) {
            // Guard: Check if user is actually still pending registration to allow typo correction safely
            $check = db()->prepare("SELECT name, email FROM users WHERE id = ?");
            $check->execute([$uid]);
            $userObj = $check->fetch();

            if ($userObj && $userObj['name'] !== 'Pending Registration') {
                $message = ['type' => 'error', 'text' => 'Cannot edit emails for accounts that have already completed active registration.'];
            } elseif ($domain !== ALLOWED_EMAIL_DOMAIN) {
                $message = ['type' => 'error', 'text' => 'Only @' . ALLOWED_EMAIL_DOMAIN . ' emails are allowed.'];
            } else {
                // Ensure target typo email isn't conflicting with another user
                $dup = db()->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $dup->execute([$email, $uid]);
                if ($dup->fetch()) {
                    $message = ['type' => 'error', 'text' => 'This email is already in use by another account.'];
                } else {
                    db()->prepare("UPDATE users SET email = ? WHERE id = ?")->execute([$email, $uid]);
                    $message = ['type' => 'success', 'text' => 'Email address corrected successfully.'];
                }
            }
        }
    }

    if ($action === 'delete_user') {
        $uid = (int)($_POST['user_id'] ?? 0);
        if ($uid && $uid !== (int)$currentUser['id']) {
            $target = db()->prepare("SELECT role FROM users WHERE id = ?");
            $target->execute([$uid]);
            $t = $target->fetch();
            if ($t && $t['role'] === 'admin') {
                $message = ['type' => 'error', 'text' => 'Admin accounts cannot be deleted.'];
            } else {
                db()->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
                $message = ['type' => 'success', 'text' => 'User removed successfully.'];
            }
        }
    }
}

// Fetch all users
$users      = db()->query("SELECT id, google_id, name, email, role, avatar FROM users ORDER BY FIELD(role,'admin','staff','student'), name ASC")->fetchAll();
$total      = count($users);
$staffCnt   = count(array_filter($users, fn($u) => $u['role'] === 'staff' && $u['name'] !== 'Pending Registration'));
$pendingCnt = count(array_filter($users, fn($u) => $u['name'] === 'Pending Registration'));
$studCnt    = count(array_filter($users, fn($u) => $u['role'] === 'student'));
$adminCnt   = count(array_filter($users, fn($u) => $u['role'] === 'admin'));

function initials(string $name): string {
    $parts = explode(' ', trim($name));
    return strtoupper(substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : ''));
}
$avColor = ['admin' => 'av-purple', 'staff' => 'av-green', 'student' => 'av-blue'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Find It — User Management</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= APP_URL ?>/css/style.css">
  <style>
*,
*::before,
*::after {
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
}

body {
    font-family: 'Inter', system-ui, sans-serif;
    background: linear-gradient(to bottom right, #f8fafc, #eef2f7);
    color: var(--text-primary);
    padding: 24px;
    min-height: 100vh;
    -webkit-font-smoothing: antialiased;
}

.container {
    max-width: 1100px;
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    gap: 20px;
}

/* UTILITIES */
.hidden {
    display: none !important;
}

/* HEADER */

.header-bar {
    background: var(--card-bg);
    border: 1px solid var(--card-border);
    border-radius: 18px;
    padding: 18px 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    box-shadow: 0 4px 10px rgba(0,0,0,0.03);
}

.brand-section {
    display: flex;
    align-items: center;
    gap: 14px;
}

.logo-box {
    width: 54px;
    height: 54px;
    background: #ffffff;
    border: 1px solid #e5e7eb;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
}

.logo-box img {
    width: 40px;
    height: 40px;
    object-fit: contain;
}

.brand-title {
    font-size: 20px;
    font-weight: 600;
}

.user-section {
    display: flex;
    align-items: center;
    gap: 12px;
}

.user-chip {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 6px 14px 6px 8px;
    border-radius: 999px;
    background: #f9fafb;
    border: 1px solid #e5e7eb;
}

.user-chip-avatar,
.user-chip-fallback {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    flex-shrink: 0;
}

.user-chip-avatar {
    object-fit: cover;
    display: block;
}

.user-chip-fallback {
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, #800000, #cf3333);
    color: white;
    font-size: 12px;
    font-weight: 600;
}

.btn-signout {
    border: 1px solid #0b0b0b;
    background: maroon;
    color: #fdf9f9;
    text-decoration: none;
    padding: 10px 18px;
    border-radius: 999px;
    font-size: 13px;
    transition: .2s;
}

.btn-signout:hover {
    background: #cf3333;
}

/* ALERTS */

.alert {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 15px 18px;
    border-radius: 14px;
    font-size: 14px;
    animation: fadeIn .3s ease;
}

.alert-success {
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    color: #065f46;
}

.alert-error {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #991b1b;
}

@keyframes fadeIn {
    from {
        opacity: 0;
        transform: translateY(-6px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* STATS */

.stat-row {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
}

.stat-card,
.card {
    background: white;
    border: 1px solid #e5e7eb;
    border-radius: 18px;
    box-shadow: 0 3px 10px rgba(0,0,0,0.04);
}

.stat-card {
    padding: 22px;
}

.stat-label {
    font-size: 12px;
    color: var(--text-secondary);
    margin-bottom: 8px;
    text-transform: uppercase;
    font-weight: 600;
}

.stat-num {
    font-size: 34px;
    font-weight: 600;
}

.c-blue { color: #2563eb; }
.c-green { color: #059669; }
.c-orange { color: #ea580c; }

.card {
    padding: 24px;
}

.card-title {
    font-size: 18px;
    font-weight: 600;
}

.card-desc {
    margin-top: 4px;
    color: var(--text-secondary);
    font-size: 14px;
}

/* FORMS */

.preauth-form {
    margin-top: 18px;
    display: flex;
    gap: 12px;
}

.input-wrapper {
    position: relative;
    flex: 1;
}

.input-wrapper input,
.search-box input,
.modal input[type="email"] {
    width: 100%;
    height: 46px;
    border-radius: 12px;
    border: 1px solid var(--input-border);
    background: white;
    padding: 0 16px 0 44px;
    font-size: 14px;
    outline: none;
    box-shadow: inset 0 1px 2px rgba(0,0,0,0.03);
}

.input-wrapper input:focus,
.search-box input:focus,
.modal input[type="email"]:focus {
    border-color: var(--accent-color);
    box-shadow: 0 0 0 4px rgba(37,99,235,.12);
}

.input-icon {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #9ca3af;
}

.btn-primary,
.btn-save {
    height: 46px;
    border: none;
    background: var(--accent-color);
    color: white;
    padding: 0 20px;
    border-radius: 12px;
    cursor: pointer;
    font-weight: 500;
    transition: .2s;
}

.btn-primary:hover,
.btn-save:hover {
    background: var(--accent-hover);
}

/* TABLE */

.table-toolbar {
    display: flex;
    justify-content: space-between;
    margin-bottom: 20px;
    gap: 12px;
    flex-wrap: wrap;
}

.filter-tabs {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.ftab {
    border: 1px solid #d1d5db;
    background: white;
    color: #374151;
    border-radius: 999px;
    padding: 8px 14px;
    cursor: pointer;
    font-size: 13px;
}

.ftab.active {
    background: #800008;
    color: white;
    border-color: #000000;
}

.search-box {
    position: relative;
}

.search-box svg {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #9ca3af;
}

.search-box input {
    width: 250px;
    padding-left: 36px;
}

.user-table {
    width: 100%;
    border-collapse: collapse;
}

.user-table th {
    text-align: left;
    padding: 14px 16px;
    font-size: 12px;
    color: var(--text-secondary);
    border-bottom: 1px solid #e5e7eb;
}

.user-table td {
    padding: 16px;
    border-bottom: 1px solid #f1f5f9;
}

.user-table tbody tr:hover td {
    background: #f8fafc;
}

.user-cell {
    display: flex;
    align-items: center;
    gap: 12px;
}

.av {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
    font-weight: 600;
}

.av img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.av-blue {
    background: #dbeafe;
    color: #2563eb;
}

.av-green {
    background: #d1fae5;
    color: #059669;
}

.av-purple {
    background: #ede9fe;
    color: #7c3aed;
}

.uname {
    font-weight: 500;
}

.uemail {
    color: #6b7280;
}

.badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 12px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 600;
}

.badge-admin {
    background: #ede9fe;
    color: #7c3aed;
}

.badge-staff {
    background: #d1fae5;
    color: #059669;
}

.badge-student {
    background: #dbeafe;
    color: #2563eb;
}

.actions {
    display: flex;
    gap: 8px;
}

.btn-edit,
.btn-remove,
.btn-cancel {
    border: none;
    border-radius: 10px;
    padding: 8px 14px;
    cursor: pointer;
    font-size: 13px;
    transition: .2s;
}

.btn-edit {
    background: #eff6ff;
    color: #2563eb;
}

.btn-edit:hover {
    background: #dbeafe;
}

.btn-remove {
    background: #fef2f2;
    color: #dc2626;
}

.btn-remove:hover {
    background: #fee2e2;
}

.btn-cancel {
    background: #f3f4f6;
    color: #374151;
}

/* MODAL */

.modal-bg {
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,.35);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 100;
}

.modal-bg.open {
    display: flex;
}

.modal {
    width: 100%;
    max-width: 420px;
    background: white;
    border-radius: 20px;
    padding: 24px;
    box-shadow: 0 20px 60px rgba(0,0,0,.18);
}

.modal-head {
    display: flex;
    justify-content: space-between;
    margin-bottom: 20px;
}

.modal-close {
    background: none;
    border: none;
    cursor: pointer;
    font-size: 20px;
    color: #6b7280;
}

.modal-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 18px;
}

/* MOBILE */

@media (max-width: 768px) {

    .header-bar {
        flex-direction: column;
        align-items: flex-start;
    }

    .stat-row {
        grid-template-columns: 1fr;
    }

    .preauth-form {
        flex-direction: column;
    }

    .table-toolbar {
        flex-direction: column;
    }

    .search-box input {
        width: 100%;
    }

    .user-table {
        min-width: 760px;
    }
}
</style>
</head>
<body>
<div class="container">

  <header class="header-bar">
    <div class="brand-section">
      <div class="logo-box">
        <?php if (file_exists(__DIR__ . '/../assets/Logo.png')): ?>
          <img src="<?= APP_URL ?>/assets/Logo.png" alt="Logo">
        <?php else: ?>
          <span class="logo-box-fallback">〇</span>
        <?php endif; ?>
      </div>
      <span class="brand-title">FIND IT — Admin</span>
    </div>
    <div class="user-section">
      <div class="user-chip">
        <div style="width: 30px; height: 30px; border-radius: 50%; flex-shrink: 0; overflow: hidden; display: flex; align-items: center; justify-content: center; background-color: #f0f0f0;">
          <?php if (!empty($currentUser['avatar'])): ?>
            <img src="<?= htmlspecialchars($currentUser['avatar']) ?>?sz=30" style="width: 100%; height: 100%; object-fit: cover; display: block;" alt="">
          <?php else: ?>
            <div style="width: 100%; height: 100%; background: linear-gradient(135deg, #800000, #cf3333); color: white; font-size: 12px; font-weight: 600; display: flex; align-items: center; justify-content: center;"><?= isset($currentUser['name']) ? strtoupper(substr($currentUser['name'], 0, 2)) : '?' ?></div>
          <?php endif; ?>
        </div>
        <span class="user-chip-name"><?= htmlspecialchars($currentUser['name'] ?? 'User') ?></span>
      </div>
      <a href="<?= APP_URL ?>/auth/logout.php" class="btn-signout">Sign out</a>
    </div>
  </header>

  <?php if ($message['text']): ?>
    <div id="alertBox" class="alert alert-<?= $message['type'] ?>">
      <span style="font-size: 16px; font-weight: bold; margin-right: 4px;"><?= $message['type'] === 'success' ? '✓' : '✕' ?></span>
      <?= htmlspecialchars($message['text']) ?>
    </div>
  <?php endif; ?>

  <div class="stat-row">
    <div class="stat-card">
      <p class="stat-label">All users</p>
      <p class="stat-num c-blue"><?= $total ?></p>
    </div>
    <div class="stat-card">
      <p class="stat-label">Active Staff</p>
      <p class="stat-num c-green"><?= $staffCnt ?></p>
    </div>
    <div class="stat-card">
      <p class="stat-label">Pending Staff</p>
      <p class="stat-num c-orange"><?= $pendingCnt ?></p>
    </div>
    <div class="stat-card">
      <p class="stat-label">Students</p>
      <p class="stat-num c-blue"><?= $studCnt ?></p>
    </div>
  </div>

  <div class="card">
    <div class="card-head">
      <h2 class="card-title">Pre-authorize staff access</h2>
      <p class="card-desc">When this person first logs in via Google, they'll be assigned the staff role automatically.</p>
    </div>
    <form method="POST" class="preauth-form">
      <input type="hidden" name="action" value="preauthorize">
      <div class="input-wrapper">
        <span class="input-icon">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
        </span>
        <input type="email" name="email" placeholder="example@<?= ALLOWED_EMAIL_DOMAIN ?>" required>
      </div>
      <button type="submit" class="btn-primary">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
        Authorise
      </button>
    </form>
  </div>

  <div class="card" style="padding: 20px;">
    <div class="table-toolbar">
      <div class="filter-tabs">
        <button class="ftab active" data-role="all" onclick="filterTab('all', this)">All</button>
        <button class="ftab" data-role="admin" onclick="filterTab('admin', this)">Admin</button>
        <button class="ftab" data-role="staff" onclick="filterTab('staff', this)">Staff</button>
        <button class="ftab" data-role="student" onclick="filterTab('student', this)">Students</button>
      </div>
      <div class="search-box">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        <input type="text" id="searchInput" placeholder="Search name or email..." oninput="applyFilter()">
      </div>
    </div>

    <div style="overflow-x: auto;">
      <table class="user-table">
        <thead>
          <tr>
            <th style="width: 32%;">Name</th>
            <th style="width: 32%;">Email</th>
            <th style="width: 14%;">Role</th>
            <th style="width: 22%;">Actions</th>
          </tr>
        </thead>
        <tbody id="userTable">
          <?php foreach ($users as $u): ?>
            <?php
              $isMe      = (int)$u['id'] === (int)$currentUser['id'];
              $isAdmin   = $u['role'] === 'admin';
              $isPending = $u['name'] === 'Pending Registration';
              $avClass   = $avColor[$u['role']] ?? 'av-blue';
              $inits     = initials($u['name']);
            ?>
            <tr class="user-row"
                data-role="<?= htmlspecialchars($u['role']) ?>"
                data-name="<?= strtolower(htmlspecialchars($u['name'])) ?>"
                data-email="<?= strtolower(htmlspecialchars($u['email'])) ?>">
              <td>
                <div class="user-cell">
                  <div class="av <?= $avClass ?>">
                    <?php if ($u['avatar'] && !$isPending): ?>
                      <img src="<?= htmlspecialchars($u['avatar']) ?>" alt="">
                    <?php else: ?>
                      <?= $isPending ? '?' : $inits ?>
                    <?php endif; ?>
                  </div>
                  <?php if ($isPending): ?>
                    <span class="upending">Pending registration</span>
                  <?php else: ?>
                    <span class="uname"><?= htmlspecialchars($u['name']) ?></span>
                  <?php endif; ?>
                </div>
              </td>
              <td><span class="uemail"><?= htmlspecialchars($u['email']) ?></span></td>
              <td>
                <span class="badge badge-<?= $u['role'] ?>">
                  <?php if ($u['role'] === 'admin'): ?>
                    <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 3px; display: inline-block; vertical-align: middle;"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                  <?php endif; ?>
                  <?= ucfirst($u['role']) ?>
                </span>
              </td>
              <td>
                <?php if ($isMe): ?>
                  <span class="protected">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    Current Session
                  </span>
                <?php else: ?>
                  <div class="actions">
                    <?php if ($isPending): ?>
                      <button class="btn-edit" onclick="openEditModal(<?= $u['id'] ?>, '<?= $u['email'] ?>')">
                        Edit
                      </button>
                    <?php else: ?>
                      <span class="protected" title="Active accounts are linked directly to Google IDs and cannot have their emails manually altered.">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        Linked
                      </span>
                    <?php endif; ?>

                    <?php if (!$isAdmin): ?>
                      <form method="POST" style="margin:0;" onsubmit="return confirm('Remove <?= addslashes($u['email']) ?> from the system?')">
                        <input type="hidden" name="action" value="delete_user">
                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                        <button type="submit" class="btn-remove">Remove</button>
                      </form>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <tr class="empty-row hidden" id="emptyRow">
            <td colspan="4">No users found.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="modal-bg" id="editModal">
  <div class="modal">
    <div class="modal-head">
      <h3>Edit</h3>
      <button class="modal-close" onclick="closeModal()">✕</button>
    </div>
    <form method="POST">
      <div class="modal-body">
        <input type="hidden" name="action" value="update_email">
        <input type="hidden" name="user_id" id="modalUserId">
        
        <div>
          <span class="modal-label">Email Address</span>
          <input type="email" name="email" id="modalEmailInput" required>
        </div>

        <div class="modal-actions">
          <button type="button" class="btn-cancel" onclick="closeModal()">Cancel</button>
          <button type="submit" class="btn-save">Save changes</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
let currentRole = 'all';

function filterTab(role, el) {
  currentRole = role;
  document.querySelectorAll('.ftab').forEach(t => t.classList.remove('active'));
  el.classList.add('active');
  applyFilter();
}

function applyFilter() {
  const q = document.getElementById('searchInput').value.toLowerCase();
  const rows = document.querySelectorAll('.user-row');
  let visible = 0;
  rows.forEach(row => {
    const roleOk   = currentRole === 'all' || row.dataset.role === currentRole;
    const searchOk = !q || row.dataset.name.includes(q) || row.dataset.email.includes(q);
    const show = roleOk && searchOk;
    row.classList.toggle('hidden', !show);
    if (show) visible++;
  });
  document.getElementById('emptyRow').classList.toggle('hidden', visible > 0);
}

function openEditModal(userId, currentEmail) {
  document.getElementById('modalUserId').value = userId;
  document.getElementById('modalEmailInput').value = currentEmail;
  document.getElementById('editModal').classList.add('open');
}

function closeModal() {
  document.getElementById('editModal').classList.remove('open');
}

document.getElementById('editModal').addEventListener('click', function(e) {
  if (e.target === this) closeModal();
})

// AUTO DISMISS ALERTS
const alertBox = document.getElementById('alertBox');

if (alertBox) {
    setTimeout(() => {
        alertBox.style.transition = 'opacity .4s ease';
        alertBox.style.opacity = '0';
        setTimeout(() => {
            alertBox.remove();
        }, 400);
    }, 2500);
}
</script>
</body>
</html>