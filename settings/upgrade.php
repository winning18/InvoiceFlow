<?php
/**
 * InvoiceFlow - Upgrade / Change Plan
 * File: InvoiceFlow/settings/upgrade.php
 *
 * In-app equivalent of the signup payment step (auth/signup_payment.php)
 * for an EXISTING, logged-in account — picks a new tier and charges it,
 * then settings/upgrade_verify.php updates the account in place instead
 * of creating a new one. Deliberately reuses the same Paystack
 * inline-JS + test-mode-simulate pattern as signup, rather than a new
 * payment integration.
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();
requireAdmin(); // billing is admin-only, same as the rest of the Subscription tab

$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];

$acctStmt = $db->prepare("SELECT plan_slug, country_code FROM accounts WHERE id = :id");
$acctStmt->execute([':id' => $accountId]);
$account = $acctStmt->fetch();

$plans  = require __DIR__ . '/../includes/plans.php';
$payCfg = require __DIR__ . '/../config/payment.php';

$countryCode      = $account['country_code'] ?? detectCountryCodeFromIp($_SERVER['REMOTE_ADDR'] ?? null);
$detectedCurrency = getCurrencyFromCountryCode($countryCode);
$chargeCurrency   = in_array($detectedCurrency, $payCfg['supported_currencies'], true) ? $detectedCurrency : 'USD';
// getExchangeRate() (and so convertFromUsd()) fails uniformly per
// currency, not per amount — checked once here rather than per tier,
// same fallback signup_payment.php uses when no cached FX rate exists.
if ($chargeCurrency !== 'USD' && convertFromUsd(1.0, $chargeCurrency) === null) {
    $chargeCurrency = 'USD';
}
$currencySymbol   = getCurrencySymbol($chargeCurrency);
$testMode         = str_contains($payCfg['paystack_public_key'], 'REPLACE');

$pageTitle = 'Upgrade Plan';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex align-items-center gap-2 mb-4">
  <a href="<?= APP_URL ?>/settings/index.php#tabSubscription" class="btn btn-light rounded-3 border">
    <i class="bi bi-arrow-left me-1"></i> Back
  </a>
  <div>
    <h4 class="mb-0 fw-bold">Upgrade / Change Plan</h4>
    <p class="text-muted small mb-0">Choose a new plan — your account switches over as soon as payment is confirmed.</p>
  </div>
</div>

<?php if ($testMode): ?>
<div class="alert alert-warning small">
  <i class="bi bi-cone-striped me-1"></i>
  Test Mode — no real Paystack keys configured yet. Each plan's "Simulate Payment" button lets you try the flow.
</div>
<?php endif; ?>

<div id="upgradeError" class="alert alert-danger rounded-3 d-none"></div>

<?php foreach ($plans as $groupSlug => $plan): ?>
<h6 class="fw-bold mt-4 mb-3"><?= e($plan['label']) ?></h6>
<div class="row g-3 mb-2">
  <?php foreach ($plan['tiers'] as $tierSlug => $tier):
      $isCurrent = $account['plan_slug'] === $tierSlug;
      $amount    = $chargeCurrency === 'USD' ? $tier['price'] : convertFromUsd($tier['price'], $chargeCurrency);
  ?>
  <div class="col-md-4">
    <div class="card border-0 shadow-sm rounded-4 h-100 <?= $isCurrent ? 'border border-primary' : '' ?>">
      <div class="card-body text-center d-flex flex-column">
        <?php if ($isCurrent): ?>
        <span class="badge bg-primary rounded-pill mb-2 align-self-center">Current Plan</span>
        <?php endif; ?>
        <div class="fw-semibold text-uppercase small text-muted"><?= e($tier['label']) ?></div>
        <div class="fs-3 fw-bold mb-1"><?= e($currencySymbol) ?><?= number_format($amount, 2) ?></div>
        <div class="text-muted small mb-3">
          <?= number_format($tier['invoice_limit']) ?> invoices · <?= number_format($tier['staff_seats']) ?> seat<?= $tier['staff_seats'] > 1 ? 's' : '' ?>
        </div>
        <div class="mt-auto">
          <?php if ($isCurrent): ?>
          <button class="btn btn-outline-secondary w-100" disabled>Current Plan</button>
          <?php else: ?>
          <button type="button" class="btn btn-primary w-100 upgrade-btn"
                  data-tier="<?= e($tierSlug) ?>"
                  data-amount-cents="<?= (int) round($amount * 100) ?>"
                  data-label="<?= e($plan['label'] . ' — ' . $tier['label']) ?>">
            <?= $testMode ? 'Simulate Payment' : 'Pay & Switch' ?>
          </button>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endforeach; ?>

<!-- Processing Overlay -->
<div class="position-fixed top-0 start-0 w-100 h-100 d-none align-items-center justify-content-center flex-column text-white"
     id="upgradeProcessing" style="background:rgba(15,12,41,0.92); z-index:2000;">
  <div class="spinner-border text-light mb-3" role="status"></div>
  <div class="fw-bold fs-5">Processing your upgrade…</div>
</div>

<script src="https://js.paystack.co/v1/inline.js"></script>
<script>
(function () {
  'use strict';
  var TEST_MODE = <?= $testMode ? 'true' : 'false' ?>;
  var PUB_KEY   = '<?= e($payCfg['paystack_public_key']) ?>';
  var CURRENCY  = '<?= e($chargeCurrency) ?>';
  var EMAIL     = '<?= e($_SESSION['user_email'] ?? '') ?>';
  var CSRF      = document.querySelector('meta[name="csrf-token"]').content;
  var APP_ROOT  = document.querySelector('meta[name="app-url"]').content.replace(/\/+$/, '');

  function showError(msg) {
    var el = document.getElementById('upgradeError');
    el.textContent = msg;
    el.classList.remove('d-none');
  }

  function verifyOnServer(tier, reference, simulateResult) {
    var body = new URLSearchParams({ csrf_token: CSRF, plan_slug: tier, reference: reference });
    if (simulateResult) body.append('simulate_result', simulateResult);

    fetch(APP_ROOT + '/settings/upgrade_verify.php', { method: 'POST', body: body })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        document.getElementById('upgradeProcessing').classList.add('d-none');
        document.getElementById('upgradeProcessing').classList.remove('d-flex');
        if (res.success) {
          window.location.href = APP_ROOT + '/settings/index.php#tabSubscription';
        } else {
          showError(res.message || 'Payment could not be completed. Please try again.');
        }
      })
      .catch(function () {
        document.getElementById('upgradeProcessing').classList.add('d-none');
        document.getElementById('upgradeProcessing').classList.remove('d-flex');
        showError('Network error — please try again.');
      });
  }

  document.querySelectorAll('.upgrade-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var tier   = btn.dataset.tier;
      var amount = parseInt(btn.dataset.amountCents, 10);
      var overlay = document.getElementById('upgradeProcessing');

      if (TEST_MODE) {
        overlay.classList.remove('d-none');
        overlay.classList.add('d-flex');
        verifyOnServer(tier, 'UPGRADE-' + tier + '-' + Date.now(), 'success');
        return;
      }

      var handler = PaystackPop.setup({
        key: PUB_KEY,
        email: EMAIL,
        amount: amount,
        currency: CURRENCY,
        ref: 'UPGRADE-' + tier + '-' + Date.now(),
        callback: function (response) {
          overlay.classList.remove('d-none');
          overlay.classList.add('d-flex');
          verifyOnServer(tier, response.reference, null);
        },
        onClose: function () {},
      });
      handler.openIframe();
    });
  });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
