<?php
/**
 * InvoiceFlow - Reset Password (from emailed link)
 * File: InvoiceFlow/auth/reset_password.php
 */
require_once __DIR__ . '/../config/app.php';

$db    = Database::getInstance();
$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$error = '';

function lookupResetToken(PDO $db, string $token): array|false {
    if ($token === '') return false;
    $hash = hash('sha256', $token);
    $stmt = $db->prepare("
        SELECT pr.id, pr.user_id, u.email
        FROM   password_resets pr
        JOIN   users u ON u.id = pr.user_id
        WHERE  pr.token_hash = :hash
          AND  pr.used_at IS NULL
          AND  pr.expires_at > NOW()
        LIMIT 1
    ");
    $stmt->execute([':hash' => $hash]);
    return $stmt->fetch();
}

$reset = lookupResetToken($db, $token);
if (!$reset) {
    $error = 'This password reset link is invalid or has expired.';
}

$done      = false;
$formError = '';

if ($error === '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $formError = 'Security token invalid. Please try again.';
    } else {
        $new     = $_POST['new_password']     ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        $pwErrors = validatePasswordComplexity($new);

        if (!empty($pwErrors)) {
            $formError = $pwErrors[0];
        } elseif ($new !== $confirm) {
            $formError = 'Passwords do not match.';
        } else {
            $db->prepare("UPDATE users SET password = :p, must_change_password = 0, updated_at = NOW() WHERE id = :id")
               ->execute([':p' => password_hash($new, PASSWORD_DEFAULT), ':id' => $reset['user_id']]);

            $db->prepare("UPDATE password_resets SET used_at = NOW() WHERE id = :id")
               ->execute([':id' => $reset['id']]);
            // Invalidate any other outstanding tokens for this user
            $db->prepare("DELETE FROM password_resets WHERE user_id = :uid AND id != :id AND used_at IS NULL")
               ->execute([':uid' => $reset['user_id'], ':id' => $reset['id']]);

            $done = true;
        }
    }
}

$pageTitle = 'Reset Password';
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

    <?php if ($done): ?>
      <h5 class="fw-bold mb-1">Password updated</h5>
      <p class="text-muted small mb-4">Your password has been changed. You can now sign in with your new password.</p>
      <a href="<?= APP_URL ?>/index.php" class="btn if-btn-gradient px-4">Back to Home</a>

    <?php elseif ($error): ?>
      <h5 class="fw-bold mb-1 text-danger">Link invalid</h5>
      <p class="text-muted small mb-4"><?= e($error) ?></p>
      <a href="<?= APP_URL ?>/auth/forgot_password.php" class="btn if-btn-gradient px-4">Request a New Link</a>

    <?php else: ?>
      <h5 class="fw-bold mb-1">Choose a new password</h5>
      <p class="text-muted small mb-4">Resetting password for <strong><?= e($reset['email']) ?></strong></p>
      <?php if ($formError): ?>
      <div class="alert alert-danger small"><?= e($formError) ?></div>
      <?php endif; ?>
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <div class="mb-3">
          <label class="form-label small fw-semibold">New Password</label>
          <input type="password" name="new_password" class="form-control" required minlength="8" autofocus
                 data-pw="input" data-pw-group="reset">
          <div data-pw="meter" data-pw-group="reset"></div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Confirm New Password</label>
          <input type="password" name="confirm_password" class="form-control" required minlength="8"
                 data-pw="confirm" data-pw-group="reset">
          <div data-pw="confirm-msg" data-pw-group="reset" class="small mt-1"></div>
        </div>
        <button type="submit" class="btn if-btn-gradient w-100 py-2">Update Password</button>
      </form>
    <?php endif; ?>

  </div>
</section>

<?php require __DIR__ . '/../includes/public_footer.php'; ?>
</body>
</html>
