<?php
// logout.php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

// Clear remember-me token if user is logged in
if (isset($_SESSION['user_id'])) {
    clear_remember_me($pdo, $_SESSION['user_id']);
}

// Clear all session data
$_SESSION = [];

// Destroy session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Completely destroy the session
session_destroy();

// Also clear remember-me cookie (extra safety)
setcookie('rememberme', '', time() - 3600, '/', '', false, true);

// Optional: Add cache-control headers to prevent back-button access
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// Redirect to login
header('Location: login.php');
exit;