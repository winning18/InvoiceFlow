<?php
/**
 * InvoiceFlow - Forgot Password (request a reset link)
 * File: InvoiceFlow/auth/forgot_password.php
 */
require_once __DIR__ . '/../config/app.php';

$sent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security token invalid. Please try again.');
        redirect('/auth/forgot_password.php');
    }

    $email = trim($_POST['email'] ?? '');

    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $db   = Database::getInstance();
        $stmt = $db->prepare("SELECT id FROM users WHERE email = :email AND is_active = 1");
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if ($user) {
            $token     = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);

            // Invalidate any previous outstanding tokens for this user
            $db->prepare("DELETE FROM password_resets WHERE user_id = :uid AND used_at IS NULL")
               ->execute([':uid' => $user['id']]);

            $db->prepare("
                INSERT INTO password_resets (user_id, token_hash, expires_at)
                VALUES (:uid, :hash, DATE_ADD(NOW(), INTERVAL 1 HOUR))
            ")->execute([':uid' => $user['id'], ':hash' => $tokenHash]);

            $resetUrl = APP_URL . '/auth/reset_password.php?token=' . urlencode($token);

            require_once __DIR__ . '/../config/mail.php';
            require_once __DIR__ . '/../vendor/autoload.php';

            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host        = MAIL_HOST;
                $mail->SMTPAuth    = true;
                $mail->Username    = MAIL_USERNAME;
                $mail->Password    = MAIL_PASSWORD;
                $mail->SMTPSecure  = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
                $mail->Port        = 465;
                $mail->CharSet     = 'UTF-8';
                $mail->SMTPOptions = [
                    'ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true],
                ];
                $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
                $mail->addAddress($email);
                $mail->Subject = 'Reset your ' . APP_NAME . ' password';
                $mail->Body    = "We received a request to reset your password.\n\n"
                                . "Click the link below to choose a new one. This link expires in 1 hour:\n"
                                . $resetUrl . "\n\n"
                                . "If you didn't request this, you can safely ignore this email.";
                $mail->send();
            } catch (\Exception $e) {
                error_log('[InvoiceFlow][ForgotPassword] Send failed: ' . $mail->ErrorInfo);
            }
        }
    }

    // Always show the same generic confirmation, whether or not the
    // email matched an account, so this form can't be used to check
    // which addresses have accounts.
    $sent = true;
}

$pageTitle = 'Forgot Password';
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
  <div class="if-feature-card">
    <h5 class="fw-bold mb-1">Forgot your password?</h5>

    <?php if ($sent): ?>
      <p class="text-muted small mb-4">
        If an account exists for that email address, we've sent a link to reset your password.
        It expires in 1 hour.
      </p>
      <a href="<?= APP_URL ?>/index.php" class="btn if-btn-gradient px-4">Back to Home</a>
    <?php else: ?>
      <p class="text-muted small mb-4">Enter your email address and we'll send you a link to reset your password.</p>
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Email Address</label>
          <input type="email" name="email" class="form-control" required autofocus>
        </div>
        <button type="submit" class="btn if-btn-gradient w-100 py-2">Send Reset Link</button>
      </form>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/../includes/public_footer.php'; ?>
</body>
</html>
