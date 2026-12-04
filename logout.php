<?php
require_once __DIR__ . '/includes/auth.php';

// Wipe the session data, delete the cookie, and destroy the session.
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();

redirect('login.php?logged_out=1');
