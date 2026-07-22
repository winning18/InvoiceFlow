<?php
/**
 * InvoiceFlow - Signup (Step 2: Payment)
 * File: InvoiceFlow/auth/signup_payment.php
 * Requires $_SESSION['signup'] set by auth/signup.php (step 1).
 */
require_once __DIR__ . '/../config/app.php';

$plans  = require __DIR__ . '/../includes/plans.php';
$payCfg = require __DIR__ . '/../config/payment.php';

if (empty($_SESSION['signup']['plan'])) {
    setFlash('warning', 'Please choose a plan to get started.');
    redirect('/pricing/index.php');
}

$planSlug = $_SESSION['signup']['plan'];
$chosen   = null;
foreach ($plans as $plan) {
    if (isset($plan['tiers'][$planSlug])) {
        $chosen = $plan['tiers'][$planSlug];
        break;
    }
}
if (!$chosen) {
    setFlash('warning', 'That plan is no longer available. Please choose again.');
    redirect('/pricing/index.php');
}

// Placeholder keys mean Paystack isn't configured yet — fall back to a
// clearly-labelled test mode so the rest of the flow can still be verified.
$testMode = str_contains($payCfg['paystack_public_key'], 'REPLACE');
$reference = 'SIGNUP-' . strtoupper(bin2hex(random_bytes(8)));

// Detected once here (not in signup_verify.php) because this is where the
// Paystack charge actually fires — the charged currency and the currency
// saved to the account must match. signup_verify.php reuses these values.
$countryCode      = $_SESSION['signup']['country_code']      ?? detectCountryCodeFromIp($_SERVER['REMOTE_ADDR'] ?? null);
$detectedCurrency = $_SESSION['signup']['detected_currency'] ?? getCurrencyFromCountryCode($countryCode);
$_SESSION['signup']['country_code']      = $countryCode;
$_SESSION['signup']['detected_currency'] = $detectedCurrency;

// Paystack (per config/payment.php's supported_currencies) can only charge
// in a fixed set of currencies — anything else falls back to USD rather
// than attempting a charge the gateway would reject.
$chargeCurrency = in_array($detectedCurrency, $payCfg['supported_currencies'], true) ? $detectedCurrency : 'USD';

// plans.php prices are quoted in config/fx.php's base_currency (USD).
$chargeAmount = $chargeCurrency === 'USD' ? $chosen['price'] : convertFromUsd($chosen['price'], $chargeCurrency);
if ($chargeAmount === null) {
    // No cached FX rate yet (cron hasn't run / API not configured) — bill
    // in USD rather than charge an unconverted amount under the wrong
    // currency label.
    $chargeCurrency = 'USD';
    $chargeAmount   = $chosen['price'];
}

$_SESSION['signup']['currency'] = $chargeCurrency; // what will actually be charged
$_SESSION['signup']['amount']   = $chargeAmount;    // for the confirmation page + emails

$amountCents = (int) round($chargeAmount * 100);

$currencySymbol = getCurrencySymbol($chargeCurrency);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Payment · <?= APP_NAME ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link href="<?= APP_URL ?>/assets/css/landing.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
<style>
.if-order-summary { background:#f8f9ff; border-radius:.85rem; padding:1.1rem 1.4rem; border:1px solid #e8eaf6; }
.if-test-banner { background:#fff3cd; color:#856404; border-radius:.65rem; padding:.6rem 1rem; font-size:.82rem; font-weight:600; }
.if-processing-overlay {
  position:fixed; inset:0; background:rgba(15,12,41,0.92); z-index:2000;
  display:none; align-items:center; justify-content:center; flex-direction:column; color:#fff; text-align:center;
}
.if-processing-overlay.active { display:flex; }
.if-spinner { width:56px; height:56px; border:4px solid rgba(255,255,255,0.2); border-top-color:var(--if-brand-1); border-radius:50%; animation: ifspin 0.9s linear infinite; margin-bottom:1.5rem; }
@keyframes ifspin { to { transform: rotate(360deg); } }
.if-processing-step { font-size:.85rem; opacity:.6; margin:.15rem 0; }
.if-processing-step.active { opacity:1; color:var(--if-brand-1); font-weight:600; }
.if-processing-step.done { opacity:.85; }
.if-processing-step.done i { color:#22c55e; }
</style>
</head>
<body class="if-public">
<?php require __DIR__ . '/../includes/public_nav.php'; ?>

<section class="container my-5" style="max-width:560px;">

  <div class="d-flex justify-content-center gap-2 mb-4">
    <span class="badge rounded-pill if-btn-gradient px-3 py-2">1. Your Info</span>
    <span class="badge rounded-pill if-btn-gradient px-3 py-2">2. Payment</span>
    <span class="badge rounded-pill bg-light text-muted px-3 py-2">3. Confirm</span>
  </div>

  <?php if ($testMode): ?>
  <div class="if-test-banner mb-3 text-center">
    <i class="bi bi-cone-striped me-1"></i>
    Test Mode — no real Paystack keys configured yet. Use "Simulate Payment" below to try the flow.
  </div>
  <?php endif; ?>

  <div class="if-feature-card">
    <div class="if-order-summary mb-4">
      <div class="d-flex justify-content-between align-items-center">
        <div>
          <div class="text-muted small">Order Summary</div>
          <div class="fw-bold"><?= e($chosen['label']) ?> Plan</div>
        </div>
        <div class="fw-bold fs-4"><?= e($currencySymbol) ?><?= number_format($chargeAmount, 2) ?> <span class="fs-6 text-muted"><?= e($chargeCurrency) ?></span></div>
      </div>
    </div>

    <div id="paymentError" class="alert alert-danger rounded-3 d-none"></div>

    <form id="billingForm">
      <p class="if-section-title text-muted small fw-semibold text-uppercase mb-2">Business Address</p>
      <div class="row g-3 mb-3">
        <div class="col-12">
          <label class="form-label small fw-semibold">Phone Number</label>
          <div class="input-group">
            <span class="input-group-text" data-geo="dial" data-geo-group="billing">+__</span>
            <input type="tel" id="billing_phone" class="form-control" data-geo="phone" data-geo-group="billing" placeholder="20 123 4567" required>
          </div>
          <input type="hidden" id="billing_phone_hidden" data-geo="phone-hidden" data-geo-group="billing">
        </div>
        <div class="col-12">
          <label class="form-label small fw-semibold">Address</label>
          <input type="text" id="billing_address" class="form-control" required>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">City</label>
          <input type="text" id="billing_city" class="form-control" required>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">State / Province</label>
          <select id="billing_state_select" class="form-select" data-geo="state-select" data-geo-group="billing" style="display:none"></select>
          <input type="text" id="billing_state" class="form-control" data-geo="state-input" data-geo-group="billing" placeholder="State / Province">
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">ZIP / Postal Code</label>
          <input type="text" id="billing_zip" class="form-control" data-geo="zip" data-geo-group="billing" required>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Country</label>
          <select id="billing_country" class="form-select" data-geo="country" data-geo-group="billing" required>
            <?= renderCountrySelectOptions($_SESSION['signup']['country'] ?? '') ?>
          </select>
        </div>
      </div>

      <p class="if-section-title text-muted small fw-semibold text-uppercase mb-2">Card Details</p>
      <p class="text-muted small">
        <i class="bi bi-shield-lock-fill text-success me-1"></i>
        Your card is entered securely via Paystack — InvoiceFlow never sees or stores your card number.
      </p>

      <div class="d-flex justify-content-between mt-4">
        <a href="<?= APP_URL ?>/auth/signup.php?plan=<?= urlencode($planSlug) ?>" class="btn if-btn-outline px-4">
          <i class="bi bi-arrow-left me-1"></i> Back
        </a>
        <?php if ($testMode): ?>
        <div class="d-flex gap-2">
          <button type="button" id="simFailBtn" class="btn btn-outline-danger px-3">Simulate Failure</button>
          <button type="button" id="simSuccessBtn" class="btn if-btn-gradient px-3">Simulate Success</button>
        </div>
        <?php else: ?>
        <button type="button" id="payBtn" class="btn if-btn-gradient px-4">
          <i class="bi bi-lock-fill me-1"></i> Pay <?= e($currencySymbol) ?><?= number_format($chargeAmount, 2) ?> <?= e($chargeCurrency) ?>
        </button>
        <?php endif; ?>
      </div>
    </form>
  </div>
</section>

<!-- Order Processing Overlay -->
<div class="if-processing-overlay" id="processingOverlay">
  <div class="if-spinner"></div>
  <div class="fw-bold fs-5 mb-3">Processing your order…</div>
  <div id="step1" class="if-processing-step">Verifying card details…</div>
  <div id="step2" class="if-processing-step">Contacting payment processor…</div>
  <div id="step3" class="if-processing-step">Confirming your subscription…</div>
</div>

<?php require __DIR__ . '/../includes/public_footer.php'; ?>
<?= renderGeoDataScript() ?>
<script src="<?= APP_URL ?>/assets/js/geo-fields.js"></script>
<script src="https://js.paystack.co/v1/inline.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>
<script>
const APP_URL     = '<?= APP_URL ?>';
const TEST_MODE   = <?= $testMode ? 'true' : 'false' ?>;
const REFERENCE   = '<?= $reference ?>';
const PUB_KEY     = '<?= e($payCfg['paystack_public_key']) ?>';
const AMOUNT_CENTS= <?= $amountCents ?>;
const CURRENCY    = '<?= e($chargeCurrency) ?>';
const EMAIL       = '<?= e($_SESSION['signup']['email']) ?>';
const CSRF        = '<?= csrfToken() ?>';

function billingValid() {
  return document.getElementById('billing_phone').value.trim()
      && document.getElementById('billing_address').value.trim()
      && document.getElementById('billing_city').value.trim()
      && document.getElementById('billing_zip').value.trim()
      && document.getElementById('billing_country').value.trim();
}

function showError(msg) {
  const el = document.getElementById('paymentError');
  el.textContent = msg;
  el.classList.remove('d-none');
}

function runProcessingSteps(cb) {
  const overlay = document.getElementById('processingOverlay');
  overlay.classList.add('active');
  const steps = ['step1', 'step2', 'step3'];
  let i = 0;
  function next() {
    if (i > 0) document.getElementById(steps[i - 1]).classList.add('done');
    if (i < steps.length) {
      document.getElementById(steps[i]).classList.add('active');
      i++;
      setTimeout(next, 600);
    } else {
      cb();
    }
  }
  next();
}

function verifyOnServer(reference, simulateResult) {
  const stateSelect = document.getElementById('billing_state_select');
  const stateInput  = document.getElementById('billing_state');
  const billingState = (stateSelect && stateSelect.offsetParent !== null) ? stateSelect.value : stateInput.value;

  const body = new URLSearchParams({
    csrf_token: CSRF,
    reference: reference,
    billing_phone: document.getElementById('billing_phone_hidden').value.trim(),
    billing_address: document.getElementById('billing_address').value.trim(),
    billing_city: document.getElementById('billing_city').value.trim(),
    billing_state: billingState.trim(),
    billing_zip: document.getElementById('billing_zip').value.trim(),
    billing_country: document.getElementById('billing_country').value.trim(),
  });
  if (simulateResult) body.append('simulate_result', simulateResult);

  fetch(APP_URL + '/auth/signup_verify.php', { method: 'POST', body: body })
    .then(r => r.json())
    .then(res => {
      document.getElementById('processingOverlay').classList.remove('active');
      if (res.success) {
        window.location.href = APP_URL + '/auth/signup_confirmation.php';
      } else {
        showError(res.message || 'Payment could not be completed. Please try again.');
      }
    })
    .catch(() => {
      document.getElementById('processingOverlay').classList.remove('active');
      showError('Network error — please try again.');
    });
}

document.getElementById('payBtn')?.addEventListener('click', function () {
  if (!billingValid()) { showError('Please fill in your billing address.'); return; }
  const handler = PaystackPop.setup({
    key: PUB_KEY,
    email: EMAIL,
    amount: AMOUNT_CENTS,
    currency: CURRENCY,
    ref: REFERENCE,
    callback: function (response) {
      runProcessingSteps(() => verifyOnServer(response.reference, null));
    },
    onClose: function () {},
  });
  handler.openIframe();
});

document.getElementById('simSuccessBtn')?.addEventListener('click', function () {
  if (!billingValid()) { showError('Please fill in your billing address.'); return; }
  runProcessingSteps(() => verifyOnServer(REFERENCE, 'success'));
});

document.getElementById('simFailBtn')?.addEventListener('click', function () {
  if (!billingValid()) { showError('Please fill in your billing address.'); return; }
  runProcessingSteps(() => verifyOnServer(REFERENCE, 'fail'));
});
</script>
</body>
</html>
