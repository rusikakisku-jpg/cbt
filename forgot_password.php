<?php
// forgot_password.php
define('APP_ROOT', __DIR__);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$errors = [];
$success = '';
$email = '';

/**
 * Encrypt reset payload
 */
function encrypt_reset_payload(array $data): string {
    $iv = random_bytes(16);
    $cipher = openssl_encrypt(
        json_encode($data),
        'AES-256-CBC',
        RESET_SECRET_KEY,
        OPENSSL_RAW_DATA,
        $iv
    );
    return rtrim(strtr(base64_encode($iv . $cipher), '+/', '-_'), '=');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if (empty($email)) {
        $errors[] = "Email address bharna zaroori hai.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Sahi email address daaliye.";
    } else {
        try {
            // 🔍 Check if user exists
            $stmt = $pdo->prepare("SELECT id, email FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                $errors[] = "User does not exist.";
            } else {

                // 🔒 RATE LIMIT CHECK (ADDED - DO NOT REMOVE)
                if (!check_forgot_password_rate_limit($pdo, $email)) {
                    $errors[] = "Too many reset attempts. Please try again after 30 minutes.";
                    goto render_page;
                }

                // Remove old tokens
                $pdo->prepare("DELETE FROM password_resets WHERE user_id = ?")
                    ->execute([$user['id']]);

                // Generate token
                $token = bin2hex(random_bytes(32));
                $token_hash = password_hash($token, PASSWORD_DEFAULT);
                $expires = date('Y-m-d H:i:s', strtotime('+30 minutes'));

                // Save token
                $stmt = $pdo->prepare("
                    INSERT INTO password_resets (user_id, token_hash, expires_at)
                    VALUES (?, ?, ?)
                ");
                $stmt->execute([$user['id'], $token_hash, $expires]);

                // 🔐 ENCRYPTED PAYLOAD
                $encrypted_key = encrypt_reset_payload([
                    'email' => $email,
                    'token' => $token,
                    'exp'   => time() + (30 * 60)
                ]);

                // 🔒 Encrypted reset link
                $reset_link = BASE_URL . "/reset_password.php?key=" . urlencode($encrypted_key);

                // Email subject
                $subject = "Reset Your Password";

                // ===============================
                // ✅ HTML EMAIL TEMPLATE
                // ===============================
                $email_html = '
                <!DOCTYPE html>
                <html>
                <head><meta charset="UTF-8"><title>Password Reset</title></head>
                <body style="margin:0;background:#0f161a;font-family:Arial">
                <table width="100%" cellpadding="0" cellspacing="0" style="padding:30px 0;">
                <tr><td align="center">

                <table width="520" style="background:#212834;border-radius:8px;overflow:hidden">
                    <tr>
                        <td style="background:#e71f2d;padding:18px;text-align:center;
                                   color:#fff;font-size:22px;font-weight:bold;">
                            CBTRank
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:30px;color:#fff;font-size:15px;line-height:1.6;">
                            <p>Hello,</p>
                            <p>You requested to reset your password.</p>

                            <p style="text-align:center;margin:30px 0;">
                                <a href="'.$reset_link.'"
                                   style="background:#e71f2d;color:#fff;text-decoration:none;
                                   padding:14px 26px;border-radius:6px;font-weight:bold;">
                                    Reset Password
                                </a>
                            </p>

                            <p>This link is valid for <strong>30 minutes</strong>.</p>
                            <p>If you did not request this, please ignore this email.</p>
                            <p>— CBTRank Team</p>
                        </td>
                    </tr>

                    <tr>
                        <td style="background:#151b22;padding:16px;text-align:center;
                                   font-size:12px;color:#9aa3ad;">
                            © '.date('Y').' CBTRank · India
                        </td>
                    </tr>
                </table>

                </td></tr></table>
                </body></html>';

                // ✅ SEND VIA SENDGRID
                send_email_sendgrid(
                    $email,
                    $email,
                    $subject,
                    $email_html
                );

                $success = "Password reset link has been sent to your registered email.";
            }
        } catch (Exception $e) {
            error_log("Forgot password error: " . $e->getMessage());
            $errors[] = "Kuch gadbad ho gayi. Baad me try karein.";
        }
    }
}

render_page:
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Forgot Password - CBTRank</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>
:root{--bg:#0f161a;--card:#212834;--input:#2d3846;--accent:#e71f2d}
body{margin:0;background:var(--bg);min-height:100vh;display:flex;align-items:center;justify-content:center}
.container{width:420px;background:var(--card);border-radius:6px;padding:34px}
.input{width:100%;padding:14px;border-radius:6px;background:var(--input);border:none;color:#fff;margin-bottom:14px}
.btn{width:100%;padding:12px;border:none;border-radius:6px;background:var(--accent);color:#fff;font-weight:bold}
.error{background:#611010;color:#fff;padding:10px;border-radius:6px;margin-bottom:12px}
.success{background:#1e4a2e;color:#a5e9b3;padding:10px;border-radius:6px;margin-bottom:12px}
</style>
</head>
<body>

<div class="container">
<h1 style="color:#fff;text-align:center">FORGOT PASSWORD</h1>

<?php if ($success): ?><div class="success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="error"><?= htmlspecialchars(implode(' • ', $errors)) ?></div><?php endif; ?>

<form method="post">
    <input class="input" type="email" name="email" placeholder="Enter your email"
           value="<?= htmlspecialchars($email) ?>" required>
    <button class="btn">SEND RESET LINK</button>
</form>
</div>

</body>
</html>
