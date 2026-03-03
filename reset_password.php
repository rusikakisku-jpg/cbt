<?php
// reset_password.php
define('APP_ROOT', __DIR__);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$errors = [];
$success = '';
$token_valid = false;
$user_id = null;

/* -------------------------------------------------
   🔐 STEP 0: Decrypt encrypted reset key (FIXED)
-------------------------------------------------- */
$email = '';
$token = '';

if (!empty($_GET['key'])) {
    try {
        $decoded = base64_decode(strtr($_GET['key'], '-_', '+/'));
        if ($decoded !== false && strlen($decoded) > 16) {

            // ✅ SAME IV jo encrypt time pe add hua tha
            $iv     = substr($decoded, 0, 16);
            $cipher = substr($decoded, 16);

            $json = openssl_decrypt(
                $cipher,
                'AES-256-CBC',
                RESET_SECRET_KEY,
                OPENSSL_RAW_DATA,
                $iv
            );

            if ($json !== false) {
                $data = json_decode($json, true);
                if (is_array($data)) {
                    $email = trim($data['email'] ?? '');
                    $token = trim($data['token'] ?? '');
                }
            }
        }
    } catch (Exception $e) {
        error_log("Reset decrypt error: " . $e->getMessage());
    }
}

/* -------------------------------------------------
   🔁 BACKWARD COMPATIBILITY (OLD LINK SUPPORT)
-------------------------------------------------- */
if (!$email && !$token) {
    $email = trim($_GET['email'] ?? '');
    $token = trim($_GET['token'] ?? '');
}

/* -------------------------------------------------
   STEP 1: Validate token + email
-------------------------------------------------- */
if ($email && $token) {
    try {
        $stmt = $pdo->prepare("
            SELECT pr.user_id, pr.token_hash, pr.expires_at
            FROM password_resets pr
            JOIN users u ON u.id = pr.user_id
            WHERE u.email = ?
            LIMIT 1
        ");
        $stmt->execute([$email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            if (strtotime($row['expires_at']) < time()) {
                $errors[] = "Reset link expire ho chuka hai.";
            } elseif (!password_verify($token, $row['token_hash'])) {
                $errors[] = "Invalid reset token.";
            } else {
                $token_valid = true;
                $user_id = (int)$row['user_id'];
            }
        } else {
            $errors[] = "Invalid reset request.";
        }
    } catch (Exception $e) {
        error_log("Reset token verify error: " . $e->getMessage());
        $errors[] = "Kuch gadbad ho gayi. Baad me try karein.";
    }
} else {
    $errors[] = "Invalid or missing reset link.";
}

/* -------------------------------------------------
   STEP 2: Handle new password submit
-------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $token_valid) {
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if (strlen($password) < 6) {
        $errors[] = "Password kam se kam 6 characters ka hona chahiye.";
    } elseif ($password !== $confirm) {
        $errors[] = "Password aur confirm password match nahi kar rahe.";
    } else {
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")
                ->execute([$hash, $user_id]);

            // IMPORTANT: delete token after use
            $pdo->prepare("DELETE FROM password_resets WHERE user_id = ?")
                ->execute([$user_id]);

            $success = "Password successfully reset ho gaya hai.";
            $token_valid = false;
        } catch (Exception $e) {
            error_log("Password reset error: " . $e->getMessage());
            $errors[] = "Password reset nahi ho paya. Try again.";
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Reset Password - CBTRank</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>
:root{--bg:#0f161a;--card:#212834;--input:#2d3846;--muted:#9aa3ad;--accent:#e71f2d}
*{box-sizing:border-box;font-family:Inter,system-ui,Segoe UI,Roboto,'Helvetica Neue',Arial}
body{margin:0;background:var(--bg);min-height:100vh;display:flex;align-items:center;justify-content:center;flex-direction:column}
.logo{display:flex;align-items:center;gap:12px;margin-bottom:22px;color:#fff;font-weight:700}
.container{width:420px;background:var(--card);border-radius:6px;padding:34px;box-shadow:0 6px 18px rgba(0,0,0,.6)}
h1{color:#fff;text-align:center;margin:0 0 18px;font-size:26px;letter-spacing:1px}
.input{width:100%;padding:14px;border-radius:6px;border:none;background:var(--input);color:#fff;margin-bottom:14px;outline:none}
.btn{display:block;width:100%;padding:12px;border-radius:6px;border:none;background:var(--accent);color:#fff;font-weight:700;cursor:pointer}
.error{background:#611010;color:#fff;padding:10px;border-radius:6px;margin-bottom:12px}
.success{background:#1e4a2e;color:#a5e9b3;padding:10px;border-radius:6px;margin-bottom:12px}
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
    <h1>RESET PASSWORD</h1>

    <?php if ($success): ?>
        <div class="success"><?= htmlspecialchars($success) ?></div>
        <div class="footer-lock">
            <a class="link" href="login.php">Go to Login</a>
        </div>
    <?php else: ?>

        <?php if (!empty($errors)): ?>
            <div class="error"><?= htmlspecialchars(implode(' • ', $errors)) ?></div>
        <?php endif; ?>

        <?php if ($token_valid): ?>
        <form method="post">
            <input class="input" type="password" name="password"
                   placeholder="New Password" required autocomplete="new-password">

            <input class="input" type="password" name="confirm_password"
                   placeholder="Confirm Password" required autocomplete="new-password">

            <button class="btn" type="submit">RESET PASSWORD</button>
        </form>
        <?php endif; ?>

        <div class="footer-lock">
            <span style="font-size:16px">🔐</span>
            <a class="link" href="login.php">Back to Login</a>
        </div>

    <?php endif; ?>
</div>

</body>
</html>
