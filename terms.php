<?php
/**
 * InvoiceFlow - Terms of Use
 * File: InvoiceFlow/terms.php
 */
require_once __DIR__ . '/config/app.php';
$pageTitle = 'Terms of Use';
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
  <h1 class="fw-bold mb-4">Terms of Use</h1>
  <p class="text-muted">Last updated: <?= date('F Y') ?></p>
  <p class="text-muted">
    By using <?= e(APP_NAME) ?>, whether as a guest or a subscribed account holder, you agree to use the
    service only for lawful invoicing purposes. Guest sessions are provided temporarily and without
    warranty; data entered during a guest session is automatically deleted after it expires. Subscribed
    accounts are billed in advance for the plan and term selected at signup; subscriptions can be
    cancelled at any time, effective at the end of the current billing period.
  </p>
  <p class="text-muted">
    This is placeholder legal text. Replace it with your reviewed Terms of Use before taking real payments.
  </p>
</section>
<?php require __DIR__ . '/includes/public_footer.php'; ?>
</body>
</html>
