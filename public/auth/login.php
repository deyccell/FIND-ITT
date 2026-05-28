<?php
require_once __DIR__ . '/../../config/config.php';

if (isset($_SESSION['user'])) {
    $role = $_SESSION['user']['role'];
    if ($role === 'admin') {
        header('Location: ' . APP_URL . '/admin/dashboard.php');
    } elseif ($role === 'staff') {
        header('Location: ' . APP_URL . '/staff/dashboard.php');
    } else {
        header('Location: ' . APP_URL . '/student/search.php');
    }
    exit;
}

$googleAuthUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
    'client_id'     => GOOGLE_CLIENT_ID,
    'redirect_uri'  => GOOGLE_REDIRECT_URI,
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'hd'            => ALLOWED_EMAIL_DOMAIN,
    'state'         => bin2hex(random_bytes(16)),
    'access_type'   => 'online',
    'prompt'        => 'select_account',
]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Find It — Login</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= APP_URL ?>/css/style.css">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    body {
      font-family: 'Inter', system-ui, sans-serif;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      background: #f3cd0f;
      padding: 1rem;
    }

    .login-wrap {
      display: flex;
      width: 100%;
      max-width: 900px;
      min-height: 540px;
      border-radius: 24px;
      overflow: hidden;
      box-shadow: 0 20px 60px rgba(0,0,0,0.3);
      backdrop-filter: blur(10px);
      animation: slideUp 0.6s cubic-bezier(0.34, 1.56, 0.64, 1);
    }

    @keyframes slideUp {
      from {
        opacity: 0;
        transform: translateY(20px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    /* ── Left brand panel ── */
    .login-brand {
      width: 48%;
      background: linear-gradient(135deg, #8b0000 0%, #a52a2a 50%, #7c0a0a 100%);
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 3rem 2.5rem;
      position: relative;
      overflow: hidden;
      flex-shrink: 0;
    }
    
    .login-brand::before {
      content: '';
      position: absolute;
      width: 400px; height: 400px;
      border-radius: 50%;
      background: radial-gradient(circle, rgba(255,255,255,0.15) 0%, transparent 70%);
      top: -150px; right: -150px;
      animation: float 6s ease-in-out infinite;
    }
    
    .login-brand::after {
      content: '';
      position: absolute;
      width: 250px; height: 250px;
      border-radius: 50%;
      background: radial-gradient(circle, rgba(255,255,255,0.08) 0%, transparent 70%);
      bottom: -80px; left: -80px;
      animation: float 8s ease-in-out infinite reverse;
    }

    @keyframes float {
      0%, 100% { transform: translateY(0px); }
      50% { transform: translateY(15px); }
    }

    .brand-inner { position: relative; z-index: 1; text-align: center; }

    .brand-logo-box {
      width: 140px; height: 140px;
      border-radius: 32px;
      background: rgba(255,255,255,0.12);
      border: 2px solid rgba(255,255,255,0.3);
      display: flex; align-items: center; justify-content: center;
      margin: 0 auto 1.75rem;
      box-shadow: 0 8px 32px rgba(0,0,0,0.2);
      animation: logoFloat 3s ease-in-out infinite;
    }

    @keyframes logoFloat {
      0%, 100% { transform: translateY(0px); }
      50% { transform: translateY(-12px); }
    }

    .brand-logo-box img {
      width: 100px; height: 100px;
      object-fit: contain;
    }

    .brand-logo-box .logo-emoji { font-size: 60px; line-height: 1; }

    .brand-name {
      font-size: 2.25rem; font-weight: 700;
      color: #fff; letter-spacing: 0.08em;
      margin-bottom: 0.5rem;
      text-shadow: 0 2px 10px rgba(0,0,0,0.2);
    }
    
    .brand-tagline {
      font-size: 0.95rem;
      color: rgba(255,255,255,0.75);
      font-style: italic;
      margin-bottom: 2.75rem;
      letter-spacing: 0.02em;
    }
    
    .brand-badge {
      display: inline-flex; align-items: center; gap: 8px;
      background: rgba(255,255,255,0.15);
      border: 1.5px solid rgba(255,255,255,0.3);
      border-radius: 50px;
      padding: 8px 18px;
      font-size: 0.8rem;
      color: rgba(255,255,255,0.9);
      font-weight: 500;
      backdrop-filter: blur(10px);
    }
    
    .badge-dot {
      width: 8px; height: 8px;
      border-radius: 50%;
      background: #f3cd0f;
      flex-shrink: 0;
      box-shadow: 0 0 8px rgba(74, 222, 128, 0.5);
    }

    /* ── Right form panel ── */
    .login-form-panel {
      flex: 1;
      background: #ffffff;
      display: flex;
      flex-direction: column;
      justify-content: center;
      padding: 3.5rem 3rem;
    }

    .form-eyebrow {
      font-size: 0.75rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.12em;
      color: #8b0000;
      margin-bottom: 0.875rem;
    }
    
    .form-title {
      font-size: 1.75rem;
      font-weight: 700;
      color: #0f172a;
      margin-bottom: 0.75rem;
      letter-spacing: -0.02em;
    }
    
    .form-desc {
      font-size: 0.9375rem;
      color: #6b7280;
      line-height: 1.7;
      margin-bottom: 2rem;
    }

    .domain-pill {
      display: inline-flex; align-items: center; gap: 7px;
      background: linear-gradient(135deg, #fff5f5 0%, #ffe0e0 100%);
      border: 1.5px solid #ffb3b3;
      border-radius: 10px;
      padding: 7px 14px;
      font-size: 0.8125rem;
      color: #8b0000;
      margin-bottom: 2rem;
      font-weight: 500;
    }
    
    .domain-pill svg { opacity: 0.8; }

    .btn-google {
      display: flex; align-items: center; justify-content: center; gap: 12px;
      width: 100%;
      padding: 1rem 1.25rem;
      border: 1.5px solid #e5e7eb;
      border-radius: 12px;
      background: #ffffff;
      font-family: 'Inter', sans-serif;
      font-size: 1rem;
      font-weight: 600;
      color: #111827;
      cursor: pointer;
      text-decoration: none;
      transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
      box-shadow: 0 2px 8px rgba(0,0,0,0.06);
      position: relative;
    }
    
    .btn-google:hover {
      border-color: #8b0000;
      background: linear-gradient(135deg, #ffe0e0 0%, #fff5f5 100%);
      box-shadow: 0 10px 25px rgba(139, 0, 0, 0.18);
      transform: translateY(-2px);
    }
    
    .btn-google:active {
      transform: translateY(0);
    }
    
    .btn-google svg { flex-shrink: 0; }

    .trust-divider {
      display: flex; align-items: center; gap: 12px;
      margin: 2rem 0 1.5rem;
    }
    
    .trust-divider-line { flex: 1; height: 1.5px; background: linear-gradient(90deg, #f3f4f6 0%, #e5e7eb 50%, #f3f4f6 100%); }
    .trust-divider-text { font-size: 0.75rem; color: #d1d5db; font-weight: 500; text-transform: uppercase; letter-spacing: 0.05em; }

    .trust-list { display: flex; flex-direction: column; gap: 10px; }
    
    .trust-item {
      display: flex; align-items: center; gap: 10px;
      font-size: 0.8625rem; color: #6b7280;
      font-weight: 500;
    }
    
    .trust-item svg { flex-shrink: 0; color: #8b0000; width: 18px; height: 18px; }

    .login-error {
      background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
      border: 1.5px solid #fca5a5;
      border-radius: 12px;
      padding: 1rem 1.125rem;
      font-size: 0.9rem;
      color: #7f1d1d;
      display: flex; align-items: center; gap: 10px;
      margin-bottom: 1.5rem;
      animation: shake 0.4s cubic-bezier(0.36, 0, 0.66, -0.56);
    }

    @keyframes shake {
      0%, 100% { transform: translateX(0); }
      10%, 30%, 50%, 70%, 90% { transform: translateX(-4px); }
      20%, 40%, 60%, 80% { transform: translateX(4px); }
    }

    @media (max-width: 600px) {
      .login-brand { display: none; }
      .login-form-panel { padding: 2.5rem 1.75rem; }
      .login-wrap { min-height: auto; }
    }
  </style>
</head>
<body>
  <div class="login-wrap">

    <!-- Left: Brand -->
    <div class="login-brand">
      <div class="brand-inner">
        <div class="brand-logo-box">
          <?php if (file_exists(__DIR__ . '/../assets/Logo.png')): ?>
            <img src="<?= APP_URL ?>/assets/Logo.png" alt="Find It Logo">
          <?php else: ?>
            <span class="logo-emoji">●</span>
          <?php endif; ?>
        </div>
        <p class="brand-name">FIND IT</p>
        <p class="brand-tagline">Where lost can be found.</p>
        <div class="brand-badge">
          <span class="badge-dot"></span>
          OSAS Lost &amp; Found
        </div>
      </div>
    </div>

    <!-- Right: Sign-in -->
    <div class="login-form-panel">
      <p class="form-eyebrow">Student &amp; Staff Portal</p>
      <h1 class="form-title">Welcome</h1>
      <p class="form-desc">Sign in with your school Google account to search for lost items.</p>

      <div class="domain-pill">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
        @fbc.ph.education accounts only
      </div>

      <?php if (isset($_GET['error'])): ?>
        <div class="login-error">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          <?php if ($_GET['error'] === 'domain'): ?>
            Only <strong>@fbc.ph.education</strong> accounts are allowed.
          <?php else: ?>
            Sign-in failed. Please try again.
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <a href="<?= htmlspecialchars($googleAuthUrl) ?>" class="btn-google">
        <svg width="20" height="20" viewBox="0 0 18 18" xmlns="http://www.w3.org/2000/svg">
          <path d="M17.64 9.2c0-.637-.057-1.251-.164-1.84H9v3.481h4.844c-.209 1.125-.843 2.078-1.796 2.717v2.258h2.908c1.702-1.567 2.684-3.875 2.684-6.615z" fill="#4285F4"/>
          <path d="M9 18c2.43 0 4.467-.806 5.956-2.18l-2.908-2.259c-.806.54-1.837.86-3.048.86-2.344 0-4.328-1.584-5.036-3.711H.957v2.332C2.438 15.983 5.482 18 9 18z" fill="#34A853"/>
          <path d="M3.964 10.71A5.41 5.41 0 0 1 3.682 9c0-.593.102-1.17.282-1.71V4.958H.957A8.996 8.996 0 0 0 0 9c0 1.452.348 2.827.957 4.042l3.007-2.332z" fill="#FBBC05"/>
          <path d="M9 3.58c1.321 0 2.508.454 3.44 1.345l2.582-2.58C13.463.891 11.426 0 9 0 5.482 0 2.438 2.017.957 4.958L3.964 6.29C4.672 4.163 6.656 3.58 9 3.58z" fill="#EA4335"/>
        </svg>
        Sign in with Google
      </a>
      </div>
      </div>
    </div>

  </div>
</body>
</html>