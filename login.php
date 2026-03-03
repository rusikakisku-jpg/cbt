<?php
// login.php
define('APP_ROOT', __DIR__);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

// Ensure session is started (very important for header redirect to work)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Important: NO output (echo, space, warning) should happen before header()
// That's why we keep everything clean before any redirect

// Try auto-login using remember-me cookie
try_remember_login($pdo);

if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['role'] ?? 'user';
    
    // All roles go to dashboard.php (single dashboard approach)
    header('Location: dashboard.php');
    exit;  // Must have exit after header
}

$errors = [];
$email = '';
$remember = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);

    if (empty($email) || empty($password)) {
        $errors[] = "Email aur password dono bharna zaroori hai.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Sahi email address daaliye.";
    } else {
        try {
            $stmt = $pdo->prepare("SELECT id, password, name, role FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                // Login successful
                session_regenerate_id(true); // Prevent session fixation

                $_SESSION['user_id'] = $user['id'];
                $_SESSION['email']   = $email;
                $_SESSION['name']    = $user['name'] ?? '';
                $_SESSION['role']    = $user['role'] ?? 'user';

                if ($remember) {
                    create_remember_me($pdo, $user['id']);
                } else {
                    clear_remember_me($pdo, $user['id']);
                }

                // Redirect to dashboard - very important: nothing should be output before this
                header('Location: index.php');
                exit;
            } else {
                $errors[] = "Email ya password galat hai.";
            }
        } catch (PDOException $e) {
            // Log error instead of showing to user (security)
            error_log("Login database error: " . $e->getMessage());
            $errors[] = "Kuch gadbad ho gayi. Thodi der baad try karein.";
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Sign In - CBTRank</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>
:root{--bg:#0f161a;--card:#212834;--input:#2d3846;--muted:#9aa3ad;--accent:#e71f2d}
*{box-sizing:border-box;font-family:Inter,system-ui,Segoe UI,Roboto,'Helvetica Neue',Arial}
body{margin:0;background:var(--bg);min-height:100vh;display:flex;align-items:center;justify-content:center;flex-direction:column}
.logo{display:flex;align-items:center;gap:12px;margin-bottom:22px;color:#fff;font-weight:700}
.container{width:420px;background:var(--card);border-radius:6px;padding:34px;box-shadow:0 6px 18px rgba(0,0,0,.6)}
h1{color:#fff;text-align:center;margin:0 0 18px;font-size:26px;letter-spacing:1px}
.input{width:100%;padding:14px;border-radius:6px;border:none;background:var(--input);color:#fff;margin-bottom:14px;outline:none}
.checkbox{display:flex;align-items:center;gap:10px;color:#ddd;margin-bottom:18px}
.btn{display:block;width:100%;padding:12px;border-radius:6px;border:none;background:var(--accent);color:#fff;font-weight:700;cursor:pointer}
.small{color:#9aa3ad;text-align:center;margin-top:14px}
.error{background:#611010;color:#fff;padding:10px;border-radius:6px;margin-bottom:12px}
.link{color:#9aa3ad;text-decoration:none}
.footer-lock{display:flex;justify-content:center;gap:8px;align-items:center;margin-top:8px;color:#9aa3ad}
</style>
</head>
<body>
<div class="logo">
    <img src="https://cbtrank.com/assets/logo.webp"
     alt="CBTRank Logo"
     style="height:80px;width:auto;">
    <div style="color:#fff;font-size:18px">CBTRank</div>
</div>
<div class="container" role="main">
    <h1>SIGN IN</h1>
    <?php if (!empty($errors)): ?>
        <div class="error">
            <?= htmlspecialchars(implode(' • ', $errors)) ?>
        </div>
    <?php endif; ?>
    <form method="post" action="">
        <input class="input" type="email" name="email" placeholder="Email" required
               value="<?= htmlspecialchars($email) ?>" autofocus autocomplete="email">
       
        <input class="input" type="password" name="password" placeholder="Password" required
               autocomplete="current-password">
       
        <label class="checkbox">
            <input type="checkbox" name="remember" <?= $remember ? 'checked' : '' ?>>
            Remember me
        </label>
       
        <button class="btn" type="submit">LOGIN</button>
    </form>
    <div class="footer-lock">
        <span style="font-size:16px">🔒</span>
        <a class="link" href="forgot_password.php">Forgot your password?</a>
    </div>
</div>
</body>
</html>