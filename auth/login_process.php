<?php
/**
 * InvoiceFlow - Login Form Handler
 * File: InvoiceFlow/auth/login_process.php
 *
 * Pure POST processor for the login overlay modal (see the
 * #loginModal markup in includes/public_footer.php) — no HTML of its
 * own. Replaces the old standalone auth/login.php page: that file
 * rendered a full-page login screen AND handled the POST in one
 * script; the screen is retired now that the modal is the only login
 * UI, but this processing logic is exactly what the modal's form
 * still needs, so it moved here unchanged rather than being deleted
 * with the rest of the page.
 *
 * On any failure, flashes an error and redirects back to wherever the
 * modal was submitted from, so the message shows via the existing
 * getFlash() banner in includes/public_nav.php and the visitor can
 * reopen the modal and retry.
 */
require_once __DIR__ . '/../config/app.php';

// Only reachable by the modal's own form submission.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/index.php');
}

/**
 * Where to send the visitor back to after a failed attempt. Only trusts
 * the referer when it points back at this same app, to avoid an open
 * redirect via a forged Referer header.
 */
function loginReturnPath(): string {
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    if ($referer !== '' && str_starts_with($referer, APP_URL)) {
        $path = substr($referer, strlen(APP_URL));
        return $path !== '' ? $path : '/index.php';
    }
    return '/index.php';
}

if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    setFlash('danger', 'Security token mismatch. Please refresh and try again.');
    redirect(loginReturnPath());
}

$inputEmail = trim($_POST['email']    ?? '');
$password   =      $_POST['password'] ?? '';
$rememberMe = isset($_POST['remember_me']);

if ($inputEmail === '' || $password === '') {
    setFlash('danger', 'Both email and password are required.');
    redirect(loginReturnPath());
}

if (!filter_var($inputEmail, FILTER_VALIDATE_EMAIL)) {
    setFlash('danger', 'Please enter a valid email address.');
    redirect(loginReturnPath());
}

$db   = Database::getInstance();
$stmt = $db->prepare(
    "SELECT id, account_id, name, email, password, role, avatar, must_change_password, theme_preference
     FROM   users
     WHERE  email     = :email
       AND  is_active = 1
     LIMIT  1"
);
$stmt->execute([':email' => $inputEmail]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password'])) {
    setFlash('danger', 'Incorrect email or password. Please try again.');
    redirect(loginReturnPath());
}

// Password is correct, but the session isn't authenticated yet — a
// one-time code must be confirmed first (see auth/verify_otp.php).
// user_id/account_id are deliberately NOT set here, so requireLogin()
// keeps blocking access until that second factor passes.
if (!sendLoginOtp((int) $user['id'], $user['email'], $user['name'])) {
    setFlash('danger', 'Could not send your login code. Please try again.');
    redirect(loginReturnPath());
}

$_SESSION['otp_pending'] = [
    'user_id'     => (int) $user['id'],
    'remember_me' => $rememberMe,
];

redirect('/auth/verify_otp.php');
