<?php
/**
 * InvoiceFlow - About Us
 * File: InvoiceFlow/about.php
 */
require_once __DIR__ . '/config/app.php';
$pageTitle = 'About Us';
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

<header class="if-hero" style="padding:3.5rem 1rem 3rem;">
  <div class="container">
    <h1 style="font-size:2.2rem;">About <?= e(APP_NAME) ?></h1>
    <p class="if-subtitle">Invoicing built for freelancers and small teams who just want to get paid.</p>
  </div>
</header>

<section class="container my-5" style="max-width:760px;">
  <p class="text-muted">
    <?= e(APP_NAME) ?> started as a simple idea: creating and sending an invoice shouldn't require
    a learning curve. Whether you're a freelance designer billing your first client or a small
    agency juggling a dozen active projects, we wanted a tool that gets a professional invoice
    in front of your customer in minutes — not hours.
  </p>
  <p class="text-muted">
    You can try the full invoice builder right now with no account at all. When you're ready for
    saved customers, product catalogues, payment links and reporting, a subscription unlocks the
    complete dashboard.
  </p>
  <div class="row g-4 mt-2">
    <div class="col-md-4">
      <div class="if-feature-card">
        <div class="if-feature-icon"><i class="bi bi-lightning-charge"></i></div>
        <h6 class="fw-bold">Fast</h6>
        <p class="text-muted small mb-0">Build and send an invoice in under two minutes.</p>
      </div>
    </div>
    <div class="col-md-4">
      <div class="if-feature-card">
        <div class="if-feature-icon"><i class="bi bi-shield-check"></i></div>
        <h6 class="fw-bold">Reliable</h6>
        <p class="text-muted small mb-0">Secure payments, encrypted at every step.</p>
      </div>
    </div>
    <div class="col-md-4">
      <div class="if-feature-card">
        <div class="if-feature-icon"><i class="bi bi-emoji-smile"></i></div>
        <h6 class="fw-bold">Simple</h6>
        <p class="text-muted small mb-0">No clutter, no confusing settings — just invoices.</p>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/public_footer.php'; ?>
</body>
</html>
