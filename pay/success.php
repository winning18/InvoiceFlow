<?php
/**
 * InvoiceFlow - Payment Success Page
 * File: InvoiceFlow/pay/success.php
 */
require_once __DIR__ . '/../config/app.php';

$db        = Database::getInstance();
$token     = trim($_GET['token'] ?? '');
$reference = trim($_GET['ref']   ?? '');

$inv     = null;
$payment = null;

if ($token) {
    $s = $db->prepare("
        SELECT i.*, c.name AS customer_name
        FROM invoices i
        JOIN customers c ON c.id = i.customer_id
        WHERE i.payment_token = ? LIMIT 1
    ");
    $s->execute([$token]);
    $inv = $s->fetch();
    if ($inv) {
        $invAccountId         = (int) $inv['account_id'];
        $inv['business_name'] = getSetting('business_name', APP_NAME, $invAccountId);
        $inv['logo']          = getSetting('business_logo', '', $invAccountId);
        $inv['biz_email']     = getSetting('business_email', '', $invAccountId);
    }
}

if ($reference) {
    $p = $db->prepare("SELECT * FROM online_payments WHERE reference = ? AND status = 'success' LIMIT 1");
    $p->execute([$reference]);
    $payment = $p->fetch();
}

// If no valid payment found, redirect back
if (!$payment) {
    header('Location: ' . APP_URL);
    exit;
}

$currency = $payment['currency'] ?? 'GHS';
$fmt      = fn($n) => number_format((float)$n, 2);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Payment Successful – <?= htmlspecialchars($inv['invoice_number'] ?? '') ?></title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body { background: #f0f4f8; font-family: 'Segoe UI', sans-serif; }

    .success-card {
      max-width: 480px;
      margin: 0 auto;
      border-radius: 16px;
      box-shadow: 0 8px 32px rgba(0,0,0,.10);
    }

    .check-circle {
      width: 80px;
      height: 80px;
      background: #d1fae5;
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

    .detail-row { border-bottom: 1px solid #f0f0f0; padding: 8px 0; }
    .detail-row:last-child { border-bottom: none; }
  </style>
</head>
<body class="py-4 py-md-5">

  <div class="success-card card border-0">
    <div class="card-body p-4 p-md-5 text-center">

      <!-- Animated checkmark -->
      <div class="check-circle">
        <i class="bi bi-check-lg text-success" style="font-size:2.5rem;"></i>
      </div>

      <h4 class="fw-bold mb-1">Payment Successful!</h4>
      <p class="text-muted mb-4">
        Thank you, <?= htmlspecialchars($inv['customer_name'] ?? 'Customer') ?>!
        A receipt has been sent to your email.
      </p>

      <!-- Payment Details -->
      <div class="bg-light rounded-3 p-3 mb-4 text-start">
        <div class="detail-row d-flex justify-content-between small">
          <span class="text-muted">Amount Paid</span>
          <span class="fw-bold text-success"><?= $currency ?> <?= $fmt($payment['amount']) ?></span>
        </div>
        <div class="detail-row d-flex justify-content-between small">
          <span class="text-muted">Invoice</span>
          <span class="fw-semibold"><?= htmlspecialchars($inv['invoice_number'] ?? '—') ?></span>
        </div>
        <div class="detail-row d-flex justify-content-between small">
          <span class="text-muted">Reference</span>
          <span class="fw-semibold" style="font-size:11px;word-break:break-all;">
            <?= htmlspecialchars($payment['reference']) ?>
          </span>
        </div>
        <div class="detail-row d-flex justify-content-between small">
          <span class="text-muted">Method</span>
          <span class="fw-semibold">
            <?= ucwords(str_replace('_', ' ', $payment['channel'] ?? 'Online')) ?>
          </span>
        </div>
        <div class="detail-row d-flex justify-content-between small">
          <span class="text-muted">Date & Time</span>
          <span class="fw-semibold">
            <?= date('M d, Y · H:i', strtotime($payment['paid_at'] ?? 'now')) ?>
          </span>
        </div>
        <?php if ($inv && (float)$inv['balance_due'] > 0): ?>
        <div class="detail-row d-flex justify-content-between small">
          <span class="text-muted">Remaining Balance</span>
          <span class="fw-bold text-warning">
            <?= $currency ?> <?= $fmt($inv['balance_due']) ?>
          </span>
        </div>
        <?php endif; ?>
      </div>

      <!-- Pay remaining if partial -->
      <?php if ($inv && (float)$inv['balance_due'] > 0): ?>
      <a href="<?= APP_URL ?>/pay/?token=<?= urlencode($token) ?>"
         class="btn btn-primary w-100 rounded-3 mb-3">
        <i class="bi bi-credit-card me-2"></i>
        Pay Remaining <?= $currency ?> <?= $fmt($inv['balance_due']) ?>
      </a>
      <?php endif; ?>

      <!-- Secure note -->
      <div class="text-muted mt-2" style="font-size:11px;">
        <i class="bi bi-shield-check text-success me-1"></i>
        Secured by Paystack &nbsp;·&nbsp; Keep your reference number for records
      </div>

      <?php if (!empty($inv['biz_email'])): ?>
      <div class="text-muted mt-2" style="font-size:11px;">
        Questions? <a href="mailto:<?= htmlspecialchars($inv['biz_email']) ?>">
          <?= htmlspecialchars($inv['biz_email']) ?>
        </a>
      </div>
      <?php endif; ?>

    </div>
  </div>

</body>
</html>