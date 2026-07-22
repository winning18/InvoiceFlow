<?php
/**
 * InvoiceFlow - Signup (Step 3: Create Password)
 * File: InvoiceFlow/auth/signup_password.php
 * Requires a successful payment (signup_verify.php sets pending_account_id).
 */
require_once __DIR__ . '/../config/app.php';

if (empty($_SESSION['pending_account_id']) || empty($_SESSION['signup'])) {
    setFlash('warning', 'Please complete payment first.');
    redirect('/pricing/index.php');
}

$signup    = $_SESSION['signup'];
$accountId = (int) $_SESSION['pending_account_id'];
$errors    = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Security token invalid. Please refresh and try again.';
    } else {
        $password = $_POST['password'] ?? '';
        $confirm  = $_POST['confirm_password'] ?? '';
        $newsletter = isset($_POST['newsletter']) ? 1 : 0;

        $errors = array_merge($errors, validatePasswordComplexity($password));
        if ($password !== $confirm)       $errors[] = 'Passwords do not match.';

        if (empty($errors)) {
            $db = Database::getInstance();

            $emailCheck = $db->prepare("SELECT id FROM users WHERE email = :email");
            $emailCheck->execute([':email' => $signup['email']]);
            if ($emailCheck->fetch()) {
                $errors[] = 'An account with this email already exists. Please log in instead, or use a different email.';
            }
        }

        if (empty($errors)) {
            $stmt = $db->prepare("
                INSERT INTO users (account_id, name, email, password, role, is_active, newsletter_opt_in)
                VALUES (:aid, :name, :email, :pwd, 'admin', 1, :newsletter)
            ");
            $stmt->execute([
                ':aid'        => $accountId,
                ':name'       => $signup['full_name'],
                ':email'      => $signup['email'],
                ':pwd'        => password_hash($password, PASSWORD_DEFAULT),
                ':newsletter' => $newsletter,
            ]);
            $userId = (int) $db->lastInsertId();

            // Log the new subscriber straight into their fresh account
            session_regenerate_id(true);
            $_SESSION['user_id']    = $userId;
            $_SESSION['account_id'] = $accountId;
            $_SESSION['user_name']  = $signup['full_name'];
            $_SESSION['user_email'] = $signup['email'];
            $_SESSION['user_role']  = 'admin';
            $_SESSION['user_avatar'] = null;

            unset($_SESSION['signup'], $_SESSION['pending_account_id']);

            setFlash('success', 'Welcome to ' . APP_NAME . '! Your subscription is active.');
            redirect('/dashboard/index.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Create Your Account · <?= APP_NAME ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link href="<?= APP_URL ?>/assets/css/landing.css" rel="stylesheet">
</head>
<body class="if-public">
<?php require __DIR__ . '/../includes/public_nav.php'; ?>

<section class="container my-5" style="max-width:480px;">
  <div class="d-flex justify-content-center gap-2 mb-4">
    <span class="badge rounded-pill if-btn-gradient px-3 py-2">1. Your Info</span>
    <span class="badge rounded-pill if-btn-gradient px-3 py-2">2. Payment</span>
    <span class="badge rounded-pill if-btn-gradient px-3 py-2">3. Confirm</span>
  </div>

  <div class="if-feature-card text-center">
    <i class="bi bi-shield-lock-fill text-primary" style="font-size:2.5rem;"></i>
    <h4 class="fw-bold mt-2 mb-1">Create Your Password</h4>
    <p class="text-muted small mb-4">Last step — set a password to finish setting up your account.</p>

    <?php if (!empty($errors)): ?>
    <div class="alert alert-danger rounded-3 text-start">
      <ul class="mb-0 ps-3"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
    </div>
    <?php endif; ?>

    <form method="POST" class="text-start">
      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
      <div class="mb-3">
        <label class="form-label small fw-semibold">Email</label>
        <input type="email" class="form-control" value="<?= e($signup['email']) ?>" disabled>
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold">Password</label>
        <div class="input-group">
          <input type="password" name="password" id="signupPassword" class="form-control" minlength="8" required
                 data-pw="input" data-pw-group="signup">
          <button type="button" class="btn btn-outline-secondary" onclick="togglePwd('signupPassword')" tabindex="-1">
            <i class="bi bi-eye" id="signupPasswordIcon"></i>
          </button>
        </div>
        <div data-pw="meter" data-pw-group="signup"></div>
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold">Confirm Password</label>
        <div class="input-group">
          <input type="password" name="confirm_password" id="signupConfirmPassword" class="form-control" minlength="8" required
                 data-pw="confirm" data-pw-group="signup">
          <button type="button" class="btn btn-outline-secondary" onclick="togglePwd('signupConfirmPassword')" tabindex="-1">
            <i class="bi bi-eye" id="signupConfirmPasswordIcon"></i>
          </button>
        </div>
        <div data-pw="confirm-msg" data-pw-group="signup" class="small mt-1"></div>
      </div>
      <div class="form-check mb-4">
        <input class="form-check-input" type="checkbox" name="newsletter" id="newsletterCheck" checked>
        <label class="form-check-label small text-muted" for="newsletterCheck">
          Send me product updates and tips
        </label>
      </div>
      <button type="submit" class="btn if-btn-gradient w-100 py-2">
        <i class="bi bi-check-lg me-1"></i> Create Account &amp; Go to Dashboard
      </button>
    </form>
  </div>
</section>

<?php require __DIR__ . '/../includes/public_footer.php'; ?>
</body>
</html>
