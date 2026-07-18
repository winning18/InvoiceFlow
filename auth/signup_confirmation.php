<?php
/**
 * InvoiceFlow - Signup (Step 3: Order Confirmation)
 * File: InvoiceFlow/auth/signup_confirmation.php
 * Shown right after a successful payment, before password creation, so the
 * customer sees what they were charged before doing anything else.
 * Requires $_SESSION['pending_account_id'] set by auth/signup_verify.php.
 */
require_once __DIR__ . '/../config/app.php';

if (empty($_SESSION['pending_account_id']) || empty($_SESSION['signup'])) {
    setFlash('warning', 'Please complete payment first.');
    redirect('/pricing/index.php');
}

$signup = $_SESSION['signup'];
$plans  = require __DIR__ . '/../includes/plans.php';

$chosen   = null;
$category = null;
foreach ($plans as $plan) {
    if (isset($plan['tiers'][$signup['plan']])) {
        $chosen   = $plan['tiers'][$signup['plan']];
        $category = $plan['label'];
        break;
    }
}

$amount         = (float) ($signup['amount']   ?? ($chosen['price'] ?? 0));
$currency       = $signup['currency']          ?? 'USD';
$currencySymbol = getCurrencySymbol($currency);
$reference      = $signup['reference']         ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Order Confirmed · <?= APP_NAME ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link href="<?= APP_URL ?>/assets/css/landing.css" rel="stylesheet">
</head>
<body class="if-public">
<?php require __DIR__ . '/../includes/public_nav.php'; ?>

<section class="container my-5" style="max-width:520px;">
  <div class="d-flex justify-content-center gap-2 mb-4">
    <span class="badge rounded-pill if-btn-gradient px-3 py-2">1. Your Info</span>
    <span class="badge rounded-pill if-btn-gradient px-3 py-2">2. Payment</span>
    <span class="badge rounded-pill if-btn-gradient px-3 py-2">3. Confirm</span>
  </div>

  <div class="if-feature-card text-center">
    <i class="bi bi-check-circle-fill text-success" style="font-size:2.5rem;"></i>
    <h4 class="fw-bold mt-2 mb-1">Payment Successful!</h4>
    <p class="text-muted small mb-4">Here's a summary of your order. A confirmation email is on its way to <?= e($signup['email']) ?>.</p>

    <div class="if-order-summary text-start mb-4" style="background:#f8f9ff; border-radius:.85rem; padding:1.1rem 1.4rem; border:1px solid #e8eaf6;">
      <div class="d-flex justify-content-between small mb-2">
        <span class="text-muted">Plan</span>
        <span class="fw-semibold"><?= e($category) ?> — <?= e($chosen['label'] ?? '') ?></span>
      </div>
      <div class="d-flex justify-content-between small mb-2">
        <span class="text-muted">Amount Charged</span>
        <span class="fw-semibold"><?= e($currencySymbol) ?><?= number_format($amount, 2) ?> <?= e($currency) ?></span>
      </div>
      <?php if ($reference): ?>
      <div class="d-flex justify-content-between small mb-2">
        <span class="text-muted">Reference</span>
        <span class="fw-semibold"><?= e($reference) ?></span>
      </div>
      <?php endif; ?>
      <div class="d-flex justify-content-between small">
        <span class="text-muted">Billing Email</span>
        <span class="fw-semibold"><?= e($signup['email']) ?></span>
      </div>
    </div>

    <a href="<?= APP_URL ?>/auth/signup_password.php" class="btn if-btn-gradient w-100 py-2">
      Continue to Create Password <i class="bi bi-arrow-right ms-1"></i>
    </a>
  </div>
</section>

<?php require __DIR__ . '/../includes/public_footer.php'; ?>
</body>
</html>
