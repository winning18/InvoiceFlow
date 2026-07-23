<?php
/**
 * InvoiceFlow - Login One-Time Code Verification
 * File: InvoiceFlow/auth/verify_otp.php
 * Second step of login — reached after auth/login_process.php confirms
 * the password and emails a 6-digit code. Session isn't authenticated
 * (no user_id/account_id set) until the code is confirmed here.
 */
require_once __DIR__ . '/../config/app.php';

if (empty($_SESSION['otp_pending']['user_id'])) {
    setFlash('warning', 'Please sign in again.');
    redirect('/index.php');
}

$pendingUserId = (int) $_SESSION['otp_pending']['user_id'];
$rememberMe    = !empty($_SESSION['otp_pending']['remember_me']);
$db            = Database::getInstance();
$error         = '';
$resent        = false;

function loadPendingUser(PDO $db, int $userId): array|false {
    $stmt = $db->prepare("
        SELECT id, account_id, name, email, role, avatar, must_change_password, theme_preference
        FROM   users
        WHERE  id = :id AND is_active = 1
        LIMIT  1
    ");
    $stmt->execute([':id' => $userId]);
    return $stmt->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Security token invalid. Please refresh and try again.';
    } elseif (($_POST['action'] ?? '') === 'resend') {
        $user = loadPendingUser($db, $pendingUserId);
        if ($user && sendLoginOtp($pendingUserId, $user['email'], $user['name'])) {
            $resent = true;
        } else {
            $error = 'Could not resend your code. Please try again.';
        }
    } elseif (($_POST['action'] ?? '') === 'cancel') {
        unset($_SESSION['otp_pending']);
        redirect('/index.php');
    } else {
        $code = trim($_POST['code'] ?? '');

        $stmt = $db->prepare("
            SELECT id, code_hash, attempts
            FROM   login_otps
            WHERE  user_id = :uid AND used_at IS NULL AND expires_at > NOW()
            ORDER  BY id DESC
            LIMIT  1
        ");
        $stmt->execute([':uid' => $pendingUserId]);
        $otp = $stmt->fetch();

        if (!$otp) {
            $error = 'That code has expired. Please request a new one.';
        } elseif ($otp['attempts'] >= 5) {
            $error = 'Too many incorrect attempts. Please request a new code.';
        } elseif (!hash_equals($otp['code_hash'], hash('sha256', $code))) {
            $db->prepare("UPDATE login_otps SET attempts = attempts + 1 WHERE id = :id")
               ->execute([':id' => $otp['id']]);
            $remaining = 4 - $otp['attempts'];
            $error = $remaining > 0
                ? "Incorrect code. {$remaining} attempt" . ($remaining === 1 ? '' : 's') . ' remaining.'
                : 'Too many incorrect attempts. Please request a new code.';
        } else {
            $db->prepare("UPDATE login_otps SET used_at = NOW() WHERE id = :id")
               ->execute([':id' => $otp['id']]);

            $user = loadPendingUser($db, $pendingUserId);
            if (!$user) {
                $error = 'Account not found.';
            } else {
                unset($_SESSION['otp_pending']);
                completeLogin($user, $rememberMe);
            }
        }
    }
}

$pageTitle = 'Verify Login';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?> · <?= APP_NAME ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link href="<?= APP_URL ?>/assets/css/landing.css" rel="stylesheet">
</head>
<body class="if-public">
<?php require __DIR__ . '/../includes/public_nav.php'; ?>

<section class="container my-5" style="max-width:460px;">
  <div class="if-feature-card text-center">
    <i class="bi bi-shield-lock-fill text-primary" style="font-size:2.5rem;"></i>
    <h5 class="fw-bold mt-2 mb-1">Check your email</h5>
    <p class="text-muted small mb-4">
      We sent a 6-digit login code to your email address. It expires in 5 minutes.
    </p>

    <?php if ($resent): ?>
    <div class="alert alert-success small">A new code has been sent.</div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="alert alert-danger small"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" class="text-start">
      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
      <div class="mb-3">
        <label class="form-label small fw-semibold">Verification Code</label>
        <input type="text" name="code" class="form-control text-center"
               style="font-size:1.5rem;letter-spacing:.5rem;"
               inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" required autofocus>
      </div>
      <button type="submit" class="btn if-btn-gradient w-100 py-2 mb-3">Verify &amp; Sign In</button>
    </form>

    <div class="d-flex justify-content-between">
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
        <input type="hidden" name="action" value="resend">
        <button type="submit" class="btn btn-link btn-sm p-0">Resend code</button>
      </form>
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
        <input type="hidden" name="action" value="cancel">
        <button type="submit" class="btn btn-link btn-sm p-0 text-muted">Not you? Cancel</button>
      </form>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/public_footer.php'; ?>
</body>
</html>
