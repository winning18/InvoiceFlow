<?php
/**
 * InvoiceFlow - Login Page
 * File: InvoiceFlow/auth/login.php
 *
 * Upgrades added:
 *  - Glassmorphism UI
 *  - Remember Me cookie
 *  - SweetAlert2 error messages
 */
require_once __DIR__ . '/../config/app.php';

// Already logged in — go to dashboard
if (!empty($_SESSION['user_id'])) {
    redirect('/dashboard/index.php');
}

// ── Pre-fill email from Remember Me cookie ───────────────────
$rememberedEmail = '';
if (!empty($_COOKIE['remember_email'])) {
    $rememberedEmail = htmlspecialchars(
        strip_tags($_COOKIE['remember_email']),
        ENT_QUOTES, 'UTF-8'
    );
}

// ── Handle POST ──────────────────────────────────────────────
$error      = '';
$inputEmail = $rememberedEmail;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Security token mismatch. Please refresh and try again.';

    } else {
        $inputEmail = trim($_POST['email']    ?? '');
        $password   =      $_POST['password'] ?? '';
        $rememberMe = isset($_POST['remember_me']);

        if ($inputEmail === '' || $password === '') {
            $error = 'Both email and password are required.';

        } elseif (!filter_var($inputEmail, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';

        } else {
            $db   = Database::getInstance();
            $stmt = $db->prepare(
    "SELECT id, name, email, password, role, avatar, must_change_password
     FROM   users
     WHERE  email     = :email
       AND  is_active = 1
     LIMIT  1"
);
            $stmt->execute([':email' => $inputEmail]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {

                // Regenerate session ID — prevent session fixation
                session_regenerate_id(true);

                // Store user in session
                $_SESSION['user_id']    = (int) $user['id'];
                $_SESSION['user_name']  =       $user['name'];
                $_SESSION['user_email'] =       $user['email'];
                $_SESSION['user_role']  =       $user['role'];
                $_SESSION['user_avatar'] = $user['avatar'] ?? null;

                // Force password change on first login if required
if (!empty($user['must_change_password'])) {
    $_SESSION['force_password_change'] = true;
    // Update last_login timestamp
    $db->prepare(
        "UPDATE users SET last_login = NOW() WHERE id = :id"
    )->execute([':id' => $user['id']]);
    redirect('/users/profile.php?change_password=1');
}

                // ── Remember Me ──────────────────────────────
                if ($rememberMe) {
                    // Store email in a secure cookie for 30 days
                    setcookie(
                        'remember_email',
                        $user['email'],
                        [
                            'expires'  => time() + (86400 * 30),
                            'path'     => '/',
                            'httponly' => true,
                            'samesite' => 'Strict',
                        ]
                    );
                } else {
                    // Clear remember me cookie if unchecked
                    setcookie('remember_email', '', time() - 3600, '/');
                }

                // Update last login timestamp
                $db->prepare(
                    "UPDATE users SET last_login = NOW() WHERE id = :id"
                )->execute([':id' => $user['id']]);

                redirect('/dashboard/index.php');

            } else {
                $error = 'Incorrect email or password. Please try again.';
            }
        }
    }
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In · <?= APP_NAME ?></title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- SweetAlert2 -->
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">

    
<style>
    /* ── Base ─────────────────────────────────────────── */
    * { box-sizing: border-box; margin: 0; padding: 0; }

    html, body {
        height: 100%;
    }

    body {
        font-family: 'Inter', sans-serif;
        min-height: 100vh;
        min-height: 100dvh; /* dynamic viewport on mobile */
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 1.5rem;
        background: linear-gradient(135deg, #0f0c29, #302b63, #24243e);
        background-size: 400% 400%;
        animation: gradientShift 12s ease infinite;
        overflow-y: auto;   /* allow scroll if card is taller than screen */
        overflow-x: hidden;
    }

    /* Animated gradient background */
    @keyframes gradientShift {
        0%   { background-position: 0%   50%; }
        50%  { background-position: 100% 50%; }
        100% { background-position: 0%   50%; }
    }

    /* Floating background orbs */
    .orb {
        position: fixed;
        border-radius: 50%;
        filter: blur(80px);
        opacity: 0.35;
        animation: float 8s ease-in-out infinite;
        pointer-events: none;
        z-index: 0;
    }
    .orb-1 {
        width: 400px; height: 400px;
        background: #667eea;
        top: -100px; left: -100px;
        animation-delay: 0s;
    }
    .orb-2 {
        width: 350px; height: 350px;
        background: #764ba2;
        bottom: -80px; right: -80px;
        animation-delay: 3s;
    }
    .orb-3 {
        width: 250px; height: 250px;
        background: #f093fb;
        top: 50%; left: 50%;
        transform: translate(-50%, -50%);
        animation-delay: 5s;
    }
    @keyframes float {
        0%, 100% { transform: translateY(0px) scale(1); }
        50%       { transform: translateY(-30px) scale(1.05); }
    }

    /* ── Glassmorphism Card ───────────────────────────── */
    .glass-card {
        position: relative;
        z-index: 1;
        width: 100%;
        max-width: 440px;
        background: rgba(255, 255, 255, 0.08);
        backdrop-filter: blur(24px);
        -webkit-backdrop-filter: blur(24px);
        border: 1px solid rgba(255, 255, 255, 0.18);
        border-radius: 1.5rem;
        padding: 2.75rem 2.5rem;
        box-shadow:
            0 8px 32px rgba(0, 0, 0, 0.4),
            inset 0 1px 0 rgba(255, 255, 255, 0.2);
        animation: cardIn 0.5s cubic-bezier(0.34, 1.56, 0.64, 1) both;
        margin: auto; /* ensures centering when scrollable */
    }

    @keyframes cardIn {
        from { opacity: 0; transform: translateY(30px) scale(0.96); }
        to   { opacity: 1; transform: translateY(0)    scale(1); }
    }

    /* ── Brand / Logo ─────────────────────────────────── */
    .brand-icon {
        width: 64px; height: 64px;
        background: linear-gradient(135deg, #667eea, #764ba2);
        border-radius: 1.1rem;
        display: flex;
        align-items: center;
        justify-content: center;
        margin: 0 auto 1.25rem;
        box-shadow: 0 8px 24px rgba(102, 126, 234, 0.5);
        animation: iconPulse 3s ease-in-out infinite;
    }
    @keyframes iconPulse {
        0%, 100% { box-shadow: 0 8px 24px rgba(102,126,234,0.5); }
        50%       { box-shadow: 0 8px 40px rgba(102,126,234,0.8); }
    }

    .brand-title {
        font-size: 1.5rem;
        font-weight: 700;
        color: #fff;
        text-align: center;
        margin-bottom: 0.25rem;
    }
    .brand-subtitle {
        font-size: 0.875rem;
        color: rgba(255,255,255,0.55);
        text-align: center;
        margin-bottom: 2rem;
    }

    /* ── Form Labels ──────────────────────────────────── */
    .form-label {
        color: rgba(255,255,255,0.8);
        font-size: 0.8rem;
        font-weight: 500;
        margin-bottom: 0.4rem;
    }

    /* ── Glass Input Group ────────────────────────────── */
    .glass-input-group {
        position: relative;
        display: flex;
        align-items: center;
    }
    .glass-input-group .input-icon {
        position: absolute;
        left: 14px;
        color: rgba(255,255,255,0.45);
        font-size: 1rem;
        z-index: 2;
        pointer-events: none;
    }
    .glass-input {
        width: 100%;
        background: rgba(255,255,255,0.08) !important;
        border: 1px solid rgba(255,255,255,0.15) !important;
        border-radius: 0.75rem !important;
        color: #fff !important;
        padding: 0.7rem 1rem 0.7rem 2.75rem;
        font-size: 0.9rem;
        font-family: 'Inter', sans-serif;
        transition: all 0.25s ease;
        outline: none;
    }
    .glass-input::placeholder { color: rgba(255,255,255,0.3); }
    .glass-input:focus {
        background: rgba(255,255,255,0.13) !important;
        border-color: rgba(102,126,234,0.7) !important;
        box-shadow: 0 0 0 3px rgba(102,126,234,0.2) !important;
        color: #fff !important;
    }
    .glass-input.has-toggle { padding-right: 3rem; }

    /* Password toggle */
    .toggle-pwd {
        position: absolute;
        right: 12px;
        background: none;
        border: none;
        color: rgba(255,255,255,0.45);
        cursor: pointer;
        padding: 0.25rem;
        z-index: 2;
        transition: color 0.2s;
        line-height: 1;
    }
    .toggle-pwd:hover { color: rgba(255,255,255,0.85); }

    /* ── Remember Me ──────────────────────────────────── */
    .remember-row {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        margin: 1.1rem 0 1.5rem;
    }
    .remember-row input[type="checkbox"] {
        width: 16px; height: 16px;
        accent-color: #667eea;
        cursor: pointer;
        flex-shrink: 0;
    }
    .remember-row label {
        color: rgba(255,255,255,0.65);
        font-size: 0.82rem;
        cursor: pointer;
        user-select: none;
    }

    /* ── Sign In Button ───────────────────────────────── */
    .btn-signin {
        width: 100%;
        padding: 0.75rem;
        background: linear-gradient(135deg, #667eea, #764ba2);
        border: none;
        border-radius: 0.75rem;
        color: #fff;
        font-weight: 600;
        font-size: 0.95rem;
        font-family: 'Inter', sans-serif;
        cursor: pointer;
        transition: all 0.25s ease;
        box-shadow: 0 4px 20px rgba(102,126,234,0.45);
        position: relative;
        overflow: hidden;
    }
    .btn-signin::after {
        content: '';
        position: absolute;
        inset: 0;
        background: rgba(255,255,255,0);
        transition: background 0.2s;
    }
    .btn-signin:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 28px rgba(102,126,234,0.6);
    }
    .btn-signin:hover::after { background: rgba(255,255,255,0.08); }
    .btn-signin:active { transform: translateY(0); }

    /* ── Footer hint ──────────────────────────────────── */
    .login-hint {
        text-align: center;
        margin-top: 1.5rem;
        color: rgba(255,255,255,0.3);
        font-size: 0.72rem;
    }
    .login-hint code {
        color: rgba(255,255,255,0.5);
        background: rgba(255,255,255,0.08);
        padding: 0.1rem 0.35rem;
        border-radius: 4px;
    }

    /* ── Responsive ───────────────────────────────────── */
    @media (max-width: 480px) {
        .glass-card {
            padding: 2rem 1.25rem;
            border-radius: 1.1rem;
        }
    }

    @media (max-width: 768px) {
        body {
            align-items: flex-start;
            padding-top: 2rem;
            padding-bottom: 2rem;
        }
    }
</style>



</head>
<body>

    <!-- Background Orbs -->
    <div class="orb orb-1"></div>
    <div class="orb orb-2"></div>
    <div class="orb orb-3"></div>

    <!-- Glass Card -->
    <div class="glass-card">

        <!-- Brand -->
        <div class="brand-icon">
            <i class="bi bi-receipt-cutoff text-white fs-3"></i>
        </div>
        <h1 class="brand-title">Welcome back</h1>
        <p class="brand-subtitle">Sign in to <?= APP_NAME ?></p>

        <!-- Login Form -->
        <form method="POST" id="loginForm" novalidate autocomplete="on">
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

            <!-- Email -->
            <div class="mb-3">
                <label class="form-label" for="email">Email address</label>
                <div class="glass-input-group">
                    <i class="bi bi-envelope input-icon"></i>
                    <input type="email"
                           id="email"
                           name="email"
                           class="glass-input"
                           placeholder="admin@invoiceflow.com"
                           value="<?= e($inputEmail) ?>"
                           required
                           autocomplete="email">
                </div>
            </div>

            <!-- Password -->
            <div class="mb-0">
                <label class="form-label" for="password">Password</label>
                <div class="glass-input-group">
                    <i class="bi bi-lock input-icon"></i>
                    <input type="password"
                           id="password"
                           name="password"
                           class="glass-input has-toggle"
                           placeholder="••••••••"
                           required
                           autocomplete="current-password">
                    <button type="button" class="toggle-pwd" id="togglePwd" tabindex="-1">
                        <i class="bi bi-eye" id="eyeIcon"></i>
                    </button>
                </div>
            </div>

            <!-- Remember Me -->
            <div class="remember-row">
                <input type="checkbox"
                       id="remember_me"
                       name="remember_me"
                       <?= !empty($rememberedEmail) ? 'checked' : '' ?>>
                <label for="remember_me">Remember me for 30 days</label>
            </div>

            <!-- Submit -->
            <button type="submit" class="btn-signin">
                <i class="bi bi-box-arrow-in-right me-2"></i> Sign In
            </button>

        </form>

        <!-- Default credentials hint -->
        <p class="login-hint">
            <code>admin@invoiceflow.com</code> &nbsp;/&nbsp; <code>Admin@1234</code>
        </p>

    </div>

<!-- ── Scripts ─────────────────────────────────────────────── -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>

<script>
(function () {
    'use strict';

    /* ── Show SweetAlert2 if PHP returned an error ────────── */
    <?php if ($error !== ''): ?>
    Swal.fire({
        icon: 'error',
        title: 'Login Failed',
        text: <?= json_encode($error) ?>,
        background: 'rgba(20, 18, 40, 0.95)',
        color: '#fff',
        iconColor: '#ff6b6b',
        confirmButtonColor: '#667eea',
        confirmButtonText: 'Try Again',
        borderRadius: '1rem',
        backdrop: 'rgba(0,0,0,0.6)',
        customClass: {
            popup:            'swal-glass',
            confirmButton:    'swal-btn',
        }
    });
    <?php endif; ?>

    /* ── Password show/hide toggle ────────────────────────── */
    const pwdInput = document.getElementById('password');
    const eyeIcon  = document.getElementById('eyeIcon');

    document.getElementById('togglePwd').addEventListener('click', function () {
        const show = pwdInput.type === 'password';
        pwdInput.type      = show ? 'text' : 'password';
        eyeIcon.className  = show ? 'bi bi-eye-slash' : 'bi bi-eye';
    });

    /* ── Client-side form validation before submit ─────────── */
    document.getElementById('loginForm').addEventListener('submit', function (e) {
        const email = document.getElementById('email').value.trim();
        const pwd   = document.getElementById('password').value.trim();

        if (!email || !pwd) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Missing Fields',
                text: 'Please enter both your email and password.',
                background: 'rgba(20, 18, 40, 0.95)',
                color: '#fff',
                iconColor: '#ffc107',
                confirmButtonColor: '#667eea',
                confirmButtonText: 'OK',
            });
            return;
        }

        // Basic email format check
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!emailRegex.test(email)) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Invalid Email',
                text: 'Please enter a valid email address.',
                background: 'rgba(20, 18, 40, 0.95)',
                color: '#fff',
                iconColor: '#ffc107',
                confirmButtonColor: '#667eea',
                confirmButtonText: 'OK',
            });
        }
    });

})();
</script>
</body>
</html>