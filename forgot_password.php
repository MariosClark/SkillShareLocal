<?php
// Secure session cookie settings
ini_set('session.cookie_httponly', 1);
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    ini_set('session.cookie_secure', 1);
}
session_start();
require 'db.php';

$notice = '';
$error = '';

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error = 'Invalid CSRF token';
    } else {
        $username = trim($_POST['username'] ?? '');
        if ($username !== '') {
            $stmt = $conn->prepare("SELECT id, username FROM users WHERE username = ? LIMIT 1");
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $stmt->bind_result($user_id, $uname);
            if ($stmt->fetch()) {
                $token = bin2hex(random_bytes(32));
                $token_hash = hash('sha256', $token);
                $expires = date('Y-m-d H:i:s', time() + 3600); // 1 hour
                $stmt->close();

                $ins = $conn->prepare("INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)");
                $ins->bind_param('iss', $user_id, $token_hash, $expires);
                $ins->execute();
                $ins->close();

                // send email - replace with configured mailer (PHPMailer recommended)
                $resetLink = sprintf('http%s://%s/reset_password.php?uid=%d&token=%s',
                    (!empty($_SERVER['HTTPS']) ? 's' : ''), $_SERVER['HTTP_HOST'], $user_id, $token);
                // For local dev, log the link
                error_log("Password reset link for user {$uname}: {$resetLink}");
            } else {
                $stmt->close();
            }
        }
        $notice = 'If that account exists, a password reset link was sent.';
        // Optionally regenerate CSRF token after action
        unset($_SESSION['csrf_token']);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Forgot password — SkillShareLocal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            background: linear-gradient(135deg,#f8fafc 0%,#e9eef6 100%);
        }
        .card-auth {
            border: 0;
            border-radius: 12px;
            box-shadow: 0 8px 30px rgba(20,30,50,.08);
            overflow: hidden;
        }
        .brand {
            background: linear-gradient(90deg,#4f46e5,#06b6d4);
            color: #fff;
            padding: 1.25rem;
            text-align: center;
        }
        .brand h1 { font-size: 1.25rem; margin: 0; font-weight: 600; }
        .form-container { padding: 1.5rem; }
        .small-note { font-size:.85rem; color:#6b7280; }
    </style>
</head>
<body>
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card card-auth mt-5">
                <div class="brand">
                    <h1>SkillShare</h1>
                    <div style="font-size:.85rem;opacity:.9;">Local Portal</div>
                </div>

                <div class="form-container">
                    <h4 class="mb-3 text-center">Forgot password</h4>

                    <?php if (!empty($error)): ?>
                        <div class="alert alert-danger" role="alert"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>

                    <?php if (!empty($notice)): ?>
                        <div class="alert alert-success" role="alert"><?= htmlspecialchars($notice) ?></div>
                    <?php endif; ?>

                    <form method="post" autocomplete="on" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                        <div class="mb-3">
                            <label class="form-label">Username</label>
                            <input name="username" type="text" class="form-control" placeholder="Enter your username" required autofocus>
                        </div>

                        <div class="d-grid mb-2">
                            <button type="submit" class="btn btn-primary">Send reset link</button>
                        </div>

                        <div class="d-flex justify-content-between align-items-center small">
                            <a href="login.php">Back to sign in</a>
                            <span class="small-note">A link will be sent if the account exists.</span>
                        </div>
                    </form>
                </div>
            </div>

            <p class="text-center text-muted small mt-3">© <?= date('Y') ?> SkillShareLocal</p>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>