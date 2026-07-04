<?php
/**
 * InvoiceFlow - Payment Cancelled / Failed Page
 * File: InvoiceFlow/pay/cancel.php
 */
require_once __DIR__ . '/../config/app.php';

$token  = trim($_GET['token']  ?? '');
$reason = trim($_GET['reason'] ?? '');

// Human-readable reason messages
$messages = [
    'verification_failed' => 'We could not verify your payment with Paystack. Please try again or use a different payment method.',
    'db_error'            => 'A system error occurred while recording your payment. Please contact support with your Paystack reference.',
    'invalid_token'       => 'This payment link is invalid. Please request a new one.',
    'cancelled'           => 'You cancelled the payment. No money was deducted.',
];

$message = $messages[$reason] ?? 'Your payment did not complete. No money was deducted from your account.';

// Load business contact if token provided
$biz_email = '';
if ($token) {
    try {
        $db   = Database::getInstance();
        $stmt = $db->prepare("
            SELECT s.email AS biz_email
            FROM invoices i
            LEFT JOIN settings s ON 1=1
            WHERE i.payment_token = ? LIMIT 1
        ");
        $stmt->execute([$token]);
        $row = $stmt->fetch();
        $biz_email = $row['biz_email'] ?? '';
    } catch (Exception $e) {
        // Silently fail — don't break the page
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Payment Not Completed</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body { background: #f0f4f8; font-family: 'Segoe UI', sans-serif; }

    .cancel-card {
      max-width: 440px;
      margin: 0 auto;
      border-radius: 16px;
      box-shadow: 0 8px 32px rgba(0,0,0,.10);
    }

    .x-circle {
      width: 80px;
      height: 80px;
      background: #fee2e2;
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 0 auto 20px;
      animation: pop .45s cubic-bezier(.36,1.56,.64,1) both;
    }

    @keyframes pop {
      0%   { transform: scale(0); opacity: 0; }
      70%  { transform: scale(1.12); }
      100% { transform: scale(1); opacity: 1; }
    }
  </style>
</head>
<body class="py-4 py-md-5 d-flex align-items-center min-vh-100">

  <div class="cancel-card card border-0 w-100">
    <div class="card-body p-4 p-md-5 text-center">

      <!-- Animated X -->
      <div class="x-circle">
        <i class="bi bi-x-lg text-danger" style="font-size:2rem;"></i>
      </div>

      <h4 class="fw-bold mb-2">Payment Not Completed</h4>
      <p class="text-muted mb-4"><?= htmlspecialchars($message) ?></p>

      <!-- Try Again -->
      <?php if ($token): ?>
      <a href="<?= APP_URL ?>/pay/?token=<?= urlencode($token) ?>"
         class="btn btn-primary w-100 rounded-3 mb-3">
        <i class="bi bi-arrow-counterclockwise me-2"></i>Try Again
      </a>
      <?php endif; ?>

      <!-- Reassurance note -->
      <div class="text-muted" style="font-size:11px;">
        <i class="bi bi-shield-check text-success me-1"></i>
        No money was deducted from your account
      </div>

      <?php if ($biz_email): ?>
      <div class="text-muted mt-2" style="font-size:11px;">
        Need help? <a href="mailto:<?= htmlspecialchars($biz_email) ?>">
          <?= htmlspecialchars($biz_email) ?>
        </a>
      </div>
      <?php endif; ?>

    </div>
  </div>

</body>
</html>