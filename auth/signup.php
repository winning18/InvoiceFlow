<?php
/**
 * InvoiceFlow - Signup (Step 1: Plan Confirmation + Personal Info)
 * File: InvoiceFlow/auth/signup.php
 * Users can only sign up with a subscription — the flow always
 * starts from a chosen plan (from pricing/index.php).
 */
require_once __DIR__ . '/../config/app.php';

$plans     = require __DIR__ . '/../includes/plans.php';
$countries = array_keys(getCountryOptions());

// ── Resolve the chosen plan ─────────────────────────────────────
$planSlug = trim($_GET['plan'] ?? $_POST['plan'] ?? '');
$chosen   = null;
foreach ($plans as $category => $plan) {
    if (isset($plan['tiers'][$planSlug])) {
        $chosen = $plan['tiers'][$planSlug] + ['category' => $plan['label'], 'slug' => $planSlug];
        break;
    }
}

if (!$chosen) {
    setFlash('warning', 'Please choose a plan to get started.');
    redirect('/pricing/index.php');
}

$errors = [];
$old    = ['full_name' => '', 'email' => '', 'phone' => '', 'country' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Security token invalid. Please refresh and try again.';
    } else {
        $old['full_name'] = trim($_POST['full_name'] ?? '');
        $old['email']     = trim($_POST['email']     ?? '');
        $old['phone']     = trim($_POST['phone']      ?? '');
        $old['country']   = trim($_POST['country']    ?? '');
        $agreed           = isset($_POST['agree_terms']);

        if ($old['full_name'] === '')                                      $errors[] = 'Full name is required.';
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL))             $errors[] = 'A valid email address is required.';
        if ($old['phone'] === '')                                          $errors[] = 'Phone number is required.';
        if (!in_array($old['country'], $countries, true))                  $errors[] = 'Please select your country.';
        if (!$agreed)                                                      $errors[] = 'You must agree to the Terms of Use and Privacy Policy.';

        if (empty($errors) && filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
            $emailCheck = Database::getInstance()->prepare("SELECT id FROM users WHERE email = :email");
            $emailCheck->execute([':email' => $old['email']]);
            if ($emailCheck->fetch()) {
                $errors[] = 'An account with this email already exists. Please log in instead.';
            }
        }

        if (empty($errors)) {
            $_SESSION['signup'] = [
                'plan'      => $planSlug,
                'full_name' => $old['full_name'],
                'email'     => $old['email'],
                'phone'     => $old['phone'],
                'country'   => $old['country'],
            ];
            redirect('/auth/signup_payment.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sign Up · <?= APP_NAME ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link href="<?= APP_URL ?>/assets/css/landing.css" rel="stylesheet">
</head>
<body class="if-public">
<?php require __DIR__ . '/../includes/public_nav.php'; ?>

<section class="container my-5" style="max-width:560px;">

  <!-- Step indicator -->
  <div class="d-flex justify-content-center gap-2 mb-4">
    <span class="badge rounded-pill if-btn-gradient px-3 py-2">1. Your Info</span>
    <span class="badge rounded-pill bg-light text-muted px-3 py-2">2. Payment</span>
    <span class="badge rounded-pill bg-light text-muted px-3 py-2">3. Confirm</span>
  </div>

  <div class="if-feature-card">
    <div class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom">
      <div>
        <div class="text-muted small text-uppercase fw-semibold" style="letter-spacing:.05em;"><?= e($chosen['category']) ?> Plan</div>
        <div class="fw-bold fs-5"><?= e($chosen['label']) ?></div>
      </div>
      <div class="text-end">
        <div class="fw-bold fs-4">$<?= number_format($chosen['price'], 2) ?></div>
        <a href="<?= APP_URL ?>/pricing/index.php" class="small">Change plan</a>
      </div>
    </div>

    <?php if (!empty($errors)): ?>
    <div class="alert alert-danger rounded-3">
      <ul class="mb-0 ps-3">
        <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>

    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
      <input type="hidden" name="plan" value="<?= e($planSlug) ?>">

      <div class="mb-3">
        <label class="form-label small fw-semibold">Full Name</label>
        <input type="text" name="full_name" class="form-control" value="<?= e($old['full_name']) ?>" required>
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold">Email Address</label>
        <input type="email" name="email" class="form-control" value="<?= e($old['email']) ?>" required>
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold">Phone Number</label>
        <div class="input-group">
          <span class="input-group-text" data-geo="dial" data-geo-group="signup">+__</span>
          <input type="tel" class="form-control" data-geo="phone" data-geo-group="signup" placeholder="20 123 4567" required>
        </div>
        <input type="hidden" name="phone" data-geo="phone-hidden" data-geo-group="signup" value="<?= e($old['phone']) ?>">
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold">Country</label>
        <select name="country" class="form-select" data-geo="country" data-geo-group="signup" required>
          <option value="">Select your country…</option>
          <?= renderCountrySelectOptions($old['country']) ?>
        </select>
      </div>
      <div class="form-check mb-4">
        <input class="form-check-input" type="checkbox" name="agree_terms" id="agreeTerms" required>
        <label class="form-check-label small text-muted" for="agreeTerms">
          I agree to the <a href="<?= APP_URL ?>/terms.php">Terms of Use</a> and <a href="<?= APP_URL ?>/privacy.php">Privacy Policy</a>.
        </label>
      </div>

      <div class="d-flex justify-content-between">
        <a href="<?= APP_URL ?>/pricing/index.php" class="btn if-btn-outline px-4"><i class="bi bi-arrow-left me-1"></i> Back</a>
        <button type="submit" class="btn if-btn-gradient px-4">Next <i class="bi bi-arrow-right ms-1"></i></button>
      </div>
    </form>
  </div>
</section>

<?php require __DIR__ . '/../includes/public_footer.php'; ?>
<?= renderGeoDataScript() ?>
<script src="<?= APP_URL ?>/assets/js/geo-fields.js"></script>
</body>
</html>
