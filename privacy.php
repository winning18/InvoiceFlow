<?php
/**
 * InvoiceFlow - Privacy Policy
 * File: InvoiceFlow/privacy.php
 */
require_once __DIR__ . '/config/app.php';
$pageTitle = 'Privacy Policy';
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
<?php require __DIR__ . '/includes/public_nav.php'; ?>
<section class="container my-5" style="max-width:720px;">
  <h1 class="fw-bold mb-4">Privacy Policy</h1>
  <p class="text-muted">Last updated: <?= date('F Y') ?></p>
  <p class="text-muted">
    Guest session data (business info, customers, products and invoices you enter without an account)
    is stored only for the duration of the session — up to 1 hour — and is permanently deleted
    afterward. We do not sell personal data. Payment card details are handled directly by our
    payment processor (Paystack) and are never stored on <?= e(APP_NAME) ?> servers.
  </p>
  <p class="text-muted">
    This is placeholder legal text. Replace it with your reviewed Privacy Policy before taking real payments.
  </p>
</section>
<?php require __DIR__ . '/includes/public_footer.php'; ?>
</body>
</html>
