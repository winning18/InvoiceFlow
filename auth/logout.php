<?php
/**
 * InvoiceFlow - Logout
 * File: InvoiceFlow/auth/logout.php
 */
require_once __DIR__ . '/../config/app.php';

// Wipe session data
$_SESSION = [];

// Expire session cookie
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(
        session_name(), '', time() - 42000,
        $p['path'], $p['domain'],
        $p['secure'], $p['httponly']
    );
}

// Clear Remember Me cookie
setcookie('remember_email', '', time() - 3600, '/');

session_destroy();
redirect('/auth/login.php');