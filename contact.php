<?php
/**
 * InvoiceFlow - Contact Us
 * File: InvoiceFlow/contact.php
 */
require_once __DIR__ . '/config/app.php';
$pageTitle  = 'Contact Us';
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
    <h1 style="font-size:2.2rem;">Contact Us</h1>
    <p class="if-subtitle">Questions about a plan, an invoice, or anything else? We're happy to help.</p>
  </div>
</header>

<section class="container my-5" style="max-width:640px;">
  <div class="if-feature-card">
    <div class="row g-4">
      <div class="col-md-6">
        <div class="if-feature-icon"><i class="bi bi-envelope"></i></div>
        <h6 class="fw-bold mb-1">Email</h6>
        <p class="text-muted small mb-0"><a href="mailto:<?= e(COMPANY_EMAIL) ?>"><?= e(COMPANY_EMAIL) ?></a></p>
      </div>
      <div class="col-md-6">
        <div class="if-feature-icon"><i class="bi bi-telephone"></i></div>
        <h6 class="fw-bold mb-1">Phone</h6>
        <p class="text-muted small mb-0"><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', COMPANY_PHONE)) ?>"><?= e(COMPANY_PHONE) ?></a></p>
      </div>
      <div class="col-md-6">
        <div class="if-feature-icon"><i class="bi bi-clock"></i></div>
        <h6 class="fw-bold mb-1">Response Time</h6>
        <p class="text-muted small mb-0">Typically within one business day.</p>
      </div>
      <div class="col-md-6">
        <div class="if-feature-icon"><i class="bi bi-share"></i></div>
        <h6 class="fw-bold mb-1">Follow Us</h6>
        <div class="d-flex gap-3 fs-5">
          <a href="<?= e(COMPANY_INSTAGRAM) ?>" target="_blank" rel="noopener" class="text-muted" title="Instagram"><i class="bi bi-instagram"></i></a>
          <a href="<?= e(COMPANY_FACEBOOK) ?>" target="_blank" rel="noopener" class="text-muted" title="Facebook"><i class="bi bi-facebook"></i></a>
          <a href="<?= e(COMPANY_LINKEDIN) ?>" target="_blank" rel="noopener" class="text-muted" title="LinkedIn"><i class="bi bi-linkedin"></i></a>
          <a href="<?= e(COMPANY_TWITTER) ?>" target="_blank" rel="noopener" class="text-muted" title="Twitter / X"><i class="bi bi-twitter-x"></i></a>
        </div>
      </div>
    </div>
  </div>

  <form class="mt-4" method="POST" action="<?= APP_URL ?>/contact_send.php">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label small fw-semibold">Your Name</label>
        <input type="text" name="name" class="form-control" required>
      </div>
      <div class="col-md-6">
        <label class="form-label small fw-semibold">Your Email</label>
        <input type="email" name="email" class="form-control" required>
      </div>
      <div class="col-md-6">
        <label class="form-label small fw-semibold">Phone Number <span class="text-muted fw-normal">(optional)</span></label>
        <div class="input-group">
          <span class="input-group-text" data-geo="dial" data-geo-group="contact">+__</span>
          <input type="tel" class="form-control" data-geo="phone" data-geo-group="contact" placeholder="20 123 4567">
        </div>
        <input type="hidden" name="phone" data-geo="phone-hidden" data-geo-group="contact">
      </div>
      <div class="col-md-6">
        <label class="form-label small fw-semibold">Country <span class="text-muted fw-normal">(optional)</span></label>
        <select class="form-select" data-geo="country" data-geo-group="contact">
          <option value="">Select your country…</option>
          <?= renderCountrySelectOptions() ?>
        </select>
      </div>
      <div class="col-12">
        <label class="form-label small fw-semibold">Message</label>
        <textarea name="message" class="form-control" rows="5" required></textarea>
      </div>
      <div class="col-12">
        <button type="submit" class="btn if-btn-gradient px-4">Send Message</button>
      </div>
    </div>
  </form>
</section>

<?php require __DIR__ . '/includes/public_footer.php'; ?>
<?= renderGeoDataScript() ?>
<script src="<?= APP_URL ?>/assets/js/geo-fields.js"></script>
</body>
</html>
