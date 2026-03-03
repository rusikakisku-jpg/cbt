<?php
// functions.php
require_once __DIR__ . '/config.php';

/**
 * Attempt auto-login using remember-me cookie
 */
function try_remember_login(PDO $pdo): void
{
    if (isset($_SESSION['user_id'])) {
        return;
    }
    if (empty($_COOKIE['rememberme'])) {
        return;
    }
    $parts = explode(':', $_COOKIE['rememberme']);
    if (count($parts) !== 2) {
        setcookie('rememberme', '', time() - 3600, '/');
        return;
    }
    [$userId, $token] = $parts;
    if (!ctype_digit($userId)) {
        setcookie('rememberme', '', time() - 3600, '/');
        return;
    }
    $stmt = $pdo->prepare("SELECT id, email, role, remember_token, name
                           FROM users
                           WHERE id = ? LIMIT 1");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if ($user && !empty($user['remember_token']) && hash_equals($user['remember_token'], $token)) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['name'] = $user['name'] ?? '';
    } else {
        setcookie('rememberme', '', time() - 3600, '/');
    }
}

/**
 * Create remember-me token and set cookie + database
 */
function create_remember_me(PDO $pdo, int $userId): void
{
    $token = bin2hex(random_bytes(32));
    $stmt = $pdo->prepare("UPDATE users SET remember_token = ? WHERE id = ?");
    $stmt->execute([$token, $userId]);
    $cookieValue = $userId . ':' . $token;
    setcookie('rememberme', $cookieValue, time() + (86400 * 30), '/', '', false, true);
}

/**
 * Clear remember-me token from database and cookie
 */
function clear_remember_me(PDO $pdo, ?int $userId = null): void
{
    if ($userId !== null) {
        $stmt = $pdo->prepare("UPDATE users SET remember_token = NULL WHERE id = ?");
        $stmt->execute([$userId]);
    }
    setcookie('rememberme', '', time() - 3600, '/', '', false, true);
}

/**
 * Send email using SendGrid v3 API
 */
function send_email_sendgrid(string $toEmail, string $toName, string $subject, string $htmlContent): bool
{
    if (SENDGRID_API_KEY === 'YOUR_SENDGRID_API_KEY') {
        return false;
    }
    $payload = [
        "personalizations" => [[
            "to" => [["email" => $toEmail, "name" => $toName]],
            "subject" => $subject
        ]],
        "from" => ["email" => FROM_EMAIL, "name" => FROM_NAME],
        "content" => [[
            "type" => "text/html",
            "value" => $htmlContent
        ]]
    ];
    $ch = curl_init('https://api.sendgrid.com/v3/mail/send');
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . SENDGRID_API_KEY,
            'Content-Type: application/json'
        ],
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15
    ]);
    curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($httpCode >= 200 && $httpCode < 300);
}

/*
 * Authentication & Authorization Helpers
 */
function require_login(): void
{
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit;
    }
}
function require_role(string $role): void
{
    require_login();
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== $role) {
        http_response_code(403);
        echo "<h2 style='color:red;text-align:center;margin-top:60px;'>Access Denied</h2>";
        exit;
    }
}
function require_roles(array $roles): void
{
    require_login();
    if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $roles)) {
        http_response_code(403);
        echo "<h2 style='color:red;text-align:center;margin-top:60px;'>Access Denied</h2>";
        exit;
    }
}

/**
 * Get a setting value from the database
 */
function get_setting(string $key, $default = '') {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1");
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        return $row ? $row['setting_value'] : $default;
    } catch (PDOException $e) {
        return $default;
    }
}

/**
 * Save or update a setting value
 */
function save_setting(string $key, $value): bool {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            INSERT INTO settings (setting_key, setting_value)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = ?
        ");
        return $stmt->execute([$key, $value, $value]);
    } catch (PDOException $e) {
        return false;
    }
}

/* =========================================================
   🔒 FORGOT PASSWORD RATE LIMIT (NEW – DO NOT REMOVE)
========================================================= */
function check_forgot_password_rate_limit(PDO $pdo, string $email): bool
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $windowMinutes = 30;
    $maxAttempts = 3;

    $stmt = $pdo->prepare("
        SELECT attempts, last_attempt
        FROM password_reset_limits
        WHERE email = ? AND ip_address = ?
        LIMIT 1
    ");
    $stmt->execute([$email, $ip]);
    $row = $stmt->fetch();

    if ($row) {
        $last = strtotime($row['last_attempt']);
        if ($last > strtotime("-{$windowMinutes} minutes")) {
            if ($row['attempts'] >= $maxAttempts) {
                return false;
            }
            $pdo->prepare("
                UPDATE password_reset_limits
                SET attempts = attempts + 1, last_attempt = NOW()
                WHERE email = ? AND ip_address = ?
            ")->execute([$email, $ip]);
        } else {
            $pdo->prepare("
                UPDATE password_reset_limits
                SET attempts = 1, last_attempt = NOW()
                WHERE email = ? AND ip_address = ?
            ")->execute([$email, $ip]);
        }
    } else {
        $pdo->prepare("
            INSERT INTO password_reset_limits (email, ip_address, attempts, last_attempt)
            VALUES (?, ?, 1, NOW())
        ")->execute([$email, $ip]);
    }

    return true;
}
