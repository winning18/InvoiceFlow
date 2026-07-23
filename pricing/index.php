<?php
/**
 * InvoiceFlow - Pricing
 * File: InvoiceFlow/pricing/index.php
 */
require_once __DIR__ . '/../config/app.php';
$pageTitle = 'Pricing';
$plans     = require __DIR__ . '/../includes/plans.php';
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
<style>
.if-plan-toggle { background:#fff; border-radius:99px; padding:0.3rem; display:inline-flex; box-shadow:0 4px 16px rgba(31,33,48,0.06); }
.if-plan-toggle button { border:none; background:transparent; padding:0.55rem 1.6rem; border-radius:99px; font-weight:600; font-size:0.9rem; color:#5b5d75; transition:all .2s; }
.if-plan-toggle button.active { background:linear-gradient(135deg, var(--if-brand-1), var(--if-brand-2)); color:#fff; }
.if-tier-card { border-radius:1.25rem; background:#fff; border:1px solid rgba(31,33,48,0.07); padding:2rem 1.5rem; text-align:center; height:100%; position:relative; transition:transform .2s, box-shadow .2s; }
.if-tier-card:hover { transform:translateY(-6px); box-shadow:0 18px 40px rgba(55, 48, 163,0.16); }
.if-tier-card.if-best { border:2px solid var(--if-brand-1); }
.if-best-badge { position:absolute; top:-13px; left:50%; transform:translateX(-50%); background:linear-gradient(135deg, var(--if-brand-1), var(--if-brand-2)); color:#fff; font-size:0.68rem; font-weight:700; padding:0.25rem 0.9rem; border-radius:99px; }
.if-tier-price { font-size:2.1rem; font-weight:800; }
.if-tier-price small { font-size:0.85rem; font-weight:500; color:#8688a1; }
.if-plan-panel { display:none; }
.if-plan-panel.active { display:block; }
</style>
</head>
<body class="if-public">
<?php require __DIR__ . '/../includes/public_nav.php'; ?>

<header class="if-hero" style="padding:3.5rem 1rem 2.5rem;">
  <div class="container">
    <h1 style="font-size:2.2rem;">Simple, Transparent Pricing</h1>
    <p class="if-subtitle">All prices in USD. Choose the plan that fits how you invoice.</p>
    <div class="if-plan-toggle mb-2">
      <button type="button" class="active" data-plan="single">Single User</button>
      <button type="button" data-plan="business">Business</button>
    </div>
  </div>
</header>

<section class="container my-4 pb-5">
  <?php foreach ($plans as $key => $plan): ?>
  <div class="if-plan-panel <?= $key === 'single' ? 'active' : '' ?>" id="panel-<?= $key ?>">
    <div class="text-center mb-4">
      <h4 class="fw-bold mb-1"><?= e($plan['label']) ?> Plan</h4>
      <p class="text-muted"><?= e($plan['tagline']) ?></p>
    </div>

    <div class="row g-4 justify-content-center">
      <?php foreach ($plan['tiers'] as $slug => $tier): ?>
      <div class="col-sm-6 col-lg-3">
        <div class="if-tier-card <?= !empty($tier['best']) ? 'if-best' : '' ?>">
          <?php if (!empty($tier['best'])): ?><span class="if-best-badge">Most Popular</span><?php endif; ?>
          <div class="text-muted small fw-semibold text-uppercase mb-2" style="letter-spacing:.05em;"><?= e($tier['label']) ?></div>
          <div class="if-tier-price mb-3">$<?= number_format($tier['price'], 2) ?></div>
          <a href="<?= APP_URL ?>/auth/signup.php?plan=<?= urlencode($slug) ?>"
             class="btn <?= !empty($tier['best']) ? 'if-btn-gradient' : 'if-btn-outline' ?> w-100 mb-3">Choose Plan</a>

          <div class="text-start border-top pt-3 mt-1">
            <div class="text-muted small fw-semibold text-uppercase mb-2" style="letter-spacing:.05em;">What's included</div>
            <ul class="list-unstyled mb-0">
              <li class="d-flex align-items-start gap-2 mb-2 small text-muted">
                <i class="bi bi-check-circle-fill text-success mt-1"></i>
                <span><?= number_format($tier['invoice_limit']) ?> invoices</span>
              </li>
              <li class="d-flex align-items-start gap-2 mb-2 small text-muted">
                <i class="bi bi-check-circle-fill text-success mt-1"></i>
                <span><?= number_format($tier['staff_seats']) ?> <?= $key === 'single' ? 'user' : 'staff user' ?> seat<?= $tier['staff_seats'] > 1 ? 's' : '' ?></span>
              </li>
              <?php foreach ($plan['features'] as $f): ?>
              <li class="d-flex align-items-start gap-2 mb-2 small text-muted">
                <i class="bi bi-check-circle-fill text-success mt-1"></i> <span><?= e($f) ?></span>
              </li>
              <?php endforeach; ?>
            </ul>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endforeach; ?>
</section>

<?php require __DIR__ . '/../includes/public_footer.php'; ?>
<script>
document.querySelectorAll('.if-plan-toggle button').forEach(function (btn) {
  btn.addEventListener('click', function () {
    document.querySelectorAll('.if-plan-toggle button').forEach(function (b) { b.classList.remove('active'); });
    document.querySelectorAll('.if-plan-panel').forEach(function (p) { p.classList.remove('active'); });
    btn.classList.add('active');
    document.getElementById('panel-' + btn.dataset.plan).classList.add('active');
  });
});
</script>
</body>
</html>
