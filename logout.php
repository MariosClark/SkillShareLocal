<?php
// logout.php - destroys the session and redirects to login
ini_set('session.cookie_httponly', 1);
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    ini_set('session.cookie_secure', 1);
}
session_start();

// Unset all session variables
$_SESSION = array();

// Delete session cookie (with SameSite if supported)
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    // PHP 7.3+ accepts options array
    if (PHP_VERSION_ID >= 70300) {
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => 'Lax'
        ]);
    } else {
        setcookie(session_name(), '', time() - 42000,
            $params['path'] . '; samesite=Lax', $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
}

// Destroy session
session_destroy();

header('Location: login.php');
exit;
?>
