<?php
// Secure session cookie settings (best set before session_start in all entry points)
ini_set('session.cookie_httponly', 1);
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    ini_set('session.cookie_secure', 1);
}
session_start();
require 'db.php';

$error = '';
$usernameValue = '';
$roleValue = '';

// CSRF token generation
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error = 'Invalid CSRF token';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = trim($_POST['password'] ?? '');
        $role = $_POST['role'] ?? '';
        $usernameValue = htmlspecialchars($username, ENT_QUOTES);
        $roleValue = htmlspecialchars($role, ENT_QUOTES);

        if ($username === '' || $password === '' || $role === '') {
            $error = 'Fill in all fields';
        } else {
                $allowedRoles = ['learner','instructor','admin'];
            if (!in_array($role, $allowedRoles, true)) {
                $error = 'Select a valid role';
            } else {
                $stmt = $conn->prepare("SELECT id, password, suspended FROM users WHERE username = ? AND role = ? LIMIT 1");
                $stmt->bind_param('ss', $username, $role);
                $stmt->execute();
                $stmt->store_result();

                if ($stmt->num_rows > 0) {
                    $stmt->bind_result($id, $hashedPassword, $suspended);
                    $stmt->fetch();
                    if (intval($suspended) === 1) {
                        $error = 'Account suspended. Contact admin.';
                    } elseif (password_verify($password, $hashedPassword)) {
                        session_regenerate_id(true);
                        $_SESSION['user_id'] = $id;
                        $_SESSION['username'] = $username;
                        $_SESSION['role'] = $role;
                        unset($_SESSION['csrf_token']);
                        $stmt->close();
                        if ($role === 'admin') {
                            header('Location: admin.php');
                        } else {
                            header('Location: index.php');
                        }
                        exit;
                    } else {
                        $error = 'Wrong password';
                    }
                } else {
                    $error = 'User not found for selected role';
                }
                $stmt->close();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Login — SkillShareLocal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            background: linear-gradient(135deg,#f8fafc 0%,#e9eef6 100%);
        }
        .login-card {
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
        .show-pass { cursor: pointer; user-select: none; }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-5 col-lg-4">
                <div class="card login-card mt-5">
                    <div class="brand">
                        <h1>SkillShare</h1>
                        <div style="font-size:.85rem;opacity:.9;">Local Portal</div>
                    </div>
                    <div class="form-container">
                        <h4 class="mb-3 text-center">Welcome back</h4>

                        <?php if (!empty($error)): ?>
                            <div class="alert alert-danger" role="alert">
                                <?= htmlspecialchars($error) ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST" autocomplete="on" novalidate>
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                            <div class="mb-3">
                                <label class="form-label">Username</label>
                                <input type="text" name="username" class="form-control" required autofocus value="<?= $usernameValue ?>">
                            </div>

                            <div class="mb-3 position-relative">
                                <label class="form-label">Password</label>
                                <div class="input-group">
                                    <input id="password" type="password" name="password" class="form-control" required aria-describedby="togglePass">
                                    <span class="input-group-text show-pass" id="togglePass" onclick="togglePassword()" title="Show / hide password">👁️</span>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Role</label>
                                <select name="role" class="form-select" required>
                                        <option value="">Choose...</option>
                                        <option value="learner" <?= ($roleValue === 'learner') ? 'selected' : '' ?>>Learner</option>
                                        <option value="instructor" <?= ($roleValue === 'instructor') ? 'selected' : '' ?>>Instructor</option>
                                        <option value="admin" <?= ($roleValue === 'admin') ? 'selected' : '' ?>>Admin</option>
                                    </select>
                            </div>

                            <div class="d-grid mb-2">
                                <button type="submit" class="btn btn-primary">Sign in</button>
                            </div>

                            <div class="d-flex justify-content-between align-items-center small">
                                <a href="register.php">Create account</a>
                                <a href="forgot_password.php" class="text-muted">Forgot password?</a>
                            </div>
                        </form>
                    </div>
                </div>
                <p class="text-center text-muted small mt-3">© <?= date('Y') ?> SkillShareLocal</p>
            </div>
        </div>
    </div>

    <script>
    function togglePassword() {
        const p = document.getElementById('password');
        if (!p) return;
        p.type = (p.type === 'password') ? 'text' : 'password';
    }
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>