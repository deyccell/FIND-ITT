<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/db.php';

if (!isset($_GET['code'])) {
    header('Location: ' . APP_URL . '/auth/login.php?error=no_code');
    exit;
}

// Exchange code for access token
$tokenRes = file_get_contents('https://oauth2.googleapis.com/token', false, stream_context_create([
    'http' => [
        'method'  => 'POST',
        'header'  => 'Content-Type: application/x-www-form-urlencoded',
        'content' => http_build_query([
            'code'          => $_GET['code'],
            'client_id'     => GOOGLE_CLIENT_ID,
            'client_secret' => GOOGLE_CLIENT_SECRET,
            'redirect_uri'  => GOOGLE_REDIRECT_URI,
            'grant_type'    => 'authorization_code',
        ]),
    ]
]));

$tokenData = json_decode($tokenRes, true);
if (!isset($tokenData['access_token'])) {
    header('Location: ' . APP_URL . '/auth/login.php?error=token_failed');
    exit;
}

// Get user info from Google
$userRes = file_get_contents('https://www.googleapis.com/oauth2/v3/userinfo', false, stream_context_create([
    'http' => ['header' => 'Authorization: Bearer ' . $tokenData['access_token']]
]));
$googleUser = json_decode($userRes, true);

// Enforce school domain
$emailDomain = substr(strrchr($googleUser['email'], '@'), 1);
if ($emailDomain !== ALLOWED_EMAIL_DOMAIN) {
    session_destroy();
    header('Location: ' . APP_URL . '/auth/login.php?error=domain');
    exit;
}

// --- UPDATED WORKFLOW: Search by google_id OR email (for pre-registered staff) ---
$stmt = db()->prepare("SELECT * FROM users WHERE google_id = ? OR email = ?");
$stmt->execute([$googleUser['sub'], $googleUser['email']]);
$user = $stmt->fetch();

if ($user) {
    // Existing user or Pre-registered Staff match found!
    // Update their account details, linking their Google ID and replacing placeholder details
    $stmt = db()->prepare("UPDATE users SET google_id = ?, name = ?, avatar = ? WHERE id = ?");
    $stmt->execute([$googleUser['sub'], $googleUser['name'], $googleUser['picture'] ?? null, $user['id']]);
    
    // Refresh user array data instance
    $stmt = db()->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user['id']]);
    $user = $stmt->fetch();
} else {
    // New user — register as student by default
    $stmt = db()->prepare("INSERT INTO users (google_id, email, name, avatar, role) VALUES (?, ?, ?, ?, 'student')");
    $stmt->execute([$googleUser['sub'], $googleUser['email'], $googleUser['name'], $googleUser['picture'] ?? null]);
    
    $stmt = db()->prepare("SELECT * FROM users WHERE google_id = ?");
    $stmt->execute([$googleUser['sub']]);
    $user = $stmt->fetch();
}
// --- END OF UPDATED WORKFLOW ---

// Store in session
$_SESSION['user'] = [
    'id'     => $user['id'],
    'name'   => $user['name'],
    'email'  => $user['email'],
    'avatar' => $user['avatar'],
    'role'   => $user['role'],
];

// Redirect based on role
// Redirect based on role
if ($user['role'] === 'admin') {
    header('Location: ' . APP_URL . '/admin/dashboard.php');
} elseif ($user['role'] === 'staff') {
    header('Location: ' . APP_URL . '/staff/dashboard.php');
} else {
    header('Location: ' . APP_URL . '/student/search.php');
}
exit;