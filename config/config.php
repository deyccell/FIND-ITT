<?php
// ─── Load Environment Variables ───────────────────────────────────────────────
function loadEnv($path = __DIR__ . '/../.env') {
    if (!file_exists($path)) {
        throw new Exception(".env file not found. Please copy .env.example to .env and configure it.");
    }
    
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos($line, '#') === 0 || strpos($line, '=') === false) {
            continue;
        }
        list($key, $value) = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if (!empty($key) && !array_key_exists($key, $_SERVER)) {
            putenv("$key=$value");
        }
    }
}

loadEnv();

// ─── Database ────────────────────────────────────────────────────────────────
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'findit');
define('DB_USER', getenv('DB_USER') ?: 'root');       
define('DB_PASS', getenv('DB_PASS') ?: '');          
define('DB_CHARSET', 'utf8mb4');

// ─── Google OAuth ────────────────────────────────────────────────────────────
// Get these from https://console.cloud.google.com
// Create a project → APIs & Services → Credentials → OAuth 2.0 Client ID
define('GOOGLE_CLIENT_ID',     getenv('GOOGLE_CLIENT_ID'));
define('GOOGLE_CLIENT_SECRET', getenv('GOOGLE_CLIENT_SECRET'));
define('GOOGLE_REDIRECT_URI',  getenv('GOOGLE_REDIRECT_URI'));

// Restrict login to this domain only
define('ALLOWED_EMAIL_DOMAIN', getenv('ALLOWED_EMAIL_DOMAIN') ?: 'fbc.ph.education');

// ─── Groq AI ─────────────────────────────────────────────────────────────────
define('GROQ_API_KEY', getenv('GROQ_API_KEY'));

// ─── App ─────────────────────────────────────────────────────────────────────
define('BASE_URL', getenv('BASE_URL') ?: 'http://localhost/find-itt');
define('APP_URL', BASE_URL . '/public');

define('UPLOAD_DIR', __DIR__ . '/../public/uploads/');
define('UPLOAD_URL', BASE_URL . '/public/uploads/');

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}