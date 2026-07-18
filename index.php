<?php
/**
 * InvoiceFlow - Public Landing Page
 * File: InvoiceFlow/index.php
 * No login required. Guests get a temporary session (see
 * includes/guest_session.php) to try the invoice builder.
 */
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/guest_session.php';

// Logged-in users belong in the app, not the marketing site
if (!empty($_SESSION['user_id'])) {
    redirect('/dashboard/index.php');
}

$guest = getGuestSession();

$recentStmt = Database::getInstance()->prepare("
    SELECT gi.*, gc.name AS customer_name, gc.email AS customer_email
    FROM guest_invoices gi
    JOIN guest_customers gc ON gc.id = gi.guest_customer_id
    WHERE gi.guest_session_id = :sid
    ORDER BY gi.created_at DESC
");
$recentStmt->execute([':sid' => $guest['id']]);
$recentInvoices = $recentStmt->fetchAll();

$secondsLeft   = guestSessionSecondsLeft($guest);
// Not gmdate('i:s', ...) — that treats $secondsLeft as a timestamp and wraps
// every 3600s, showing "00:00" for a freshly-started (~3600s) timer.
$countdownText = sprintf('%02d:%02d', intdiv($secondsLeft, 60), $secondsLeft % 60);
$invoiceCount  = guestInvoiceCount((int)$guest['id']);
$invoiceLimit  = GUEST_INVOICE_LIMIT;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= APP_NAME ?> · Smart Invoicing Made Simple</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link href="<?= APP_URL ?>/assets/css/landing.css" rel="stylesheet">
</head>
<body class="if-public">

<?php require __DIR__ . '/includes/public_nav.php'; ?>

<!-- ═══════════════════════ HERO ═══════════════════════ -->
<header class="if-hero">
  <div class="container">
    <h1>We help you create smart invoices</h1>
    <p class="if-subtitle">Fast, easy and reliable invoice maker. Get started now.</p>
    <a href="<?= APP_URL ?>/guest/create.php" class="btn if-btn-gradient btn-lg px-4 py-3 mb-5">
      <i class="bi bi-lightning-charge-fill me-2"></i>Create New Invoice
    </a>

    <!-- Invoice lifecycle: Draft → Saved → Paid → Sent (original card design, 4-up) -->
    <div class="if-lifecycle-row" id="lifecycleRow">

      <div class="if-mock-invoice active" data-step="0">
        <div class="if-mock-head">
          <div>
            <div class="fw-bold" style="font-size:1.05rem;">InvoiceFlow Sample</div>
            <div class="text-muted" style="font-size:0.72rem;">sample@invoiceflow.com</div>
          </div>
          <span class="if-mock-badge if-mock-badge-draft">DRAFT</span>
        </div>
        <div class="if-mock-row"><span>Web Design — Homepage</span><span>$1,500.00</span></div>
        <div class="if-mock-row"><span>Logo &amp; Branding</span><span>$450.00</span></div>
        <div class="if-mock-row"><span>SEO Package — Monthly</span><span>$499.00</span></div>
        <div class="if-mock-total">
          <span>Total Due</span>
          <span class="d-flex align-items-center gap-3">$2,449.00 <span class="if-mock-qr"></span></span>
        </div>
      </div>

      <div class="if-mock-invoice" data-step="1">
        <div class="if-mock-head">
          <div>
            <div class="fw-bold" style="font-size:1.05rem;">InvoiceFlow Sample</div>
            <div class="text-muted" style="font-size:0.72rem;">sample@invoiceflow.com</div>
          </div>
          <span class="if-mock-badge if-mock-badge-saved">SAVED</span>
        </div>
        <div class="if-mock-row"><span>Web Design — Homepage</span><span>$1,500.00</span></div>
        <div class="if-mock-row"><span>Logo &amp; Branding</span><span>$450.00</span></div>
        <div class="if-mock-row"><span>SEO Package — Monthly</span><span>$499.00</span></div>
        <div class="if-mock-total">
          <span>Total Due</span>
          <span class="d-flex align-items-center gap-3">$2,449.00 <span class="if-mock-qr"></span></span>
        </div>
      </div>

      <div class="if-mock-invoice" data-step="2">
        <div class="if-mock-head">
          <div>
            <div class="fw-bold" style="font-size:1.05rem;">InvoiceFlow Sample</div>
            <div class="text-muted" style="font-size:0.72rem;">sample@invoiceflow.com</div>
          </div>
          <span class="if-mock-badge if-mock-badge-paid">PAID</span>
        </div>
        <div class="if-mock-row"><span>Web Design — Homepage</span><span>$1,500.00</span></div>
        <div class="if-mock-row"><span>Logo &amp; Branding</span><span>$450.00</span></div>
        <div class="if-mock-row"><span>SEO Package — Monthly</span><span>$499.00</span></div>
        <div class="if-mock-total">
          <span>Total Due</span>
          <span class="d-flex align-items-center gap-3">$2,449.00 <span class="if-mock-qr"></span></span>
        </div>
      </div>

      <div class="if-mock-invoice" data-step="3">
        <div class="if-mock-head">
          <div>
            <div class="fw-bold" style="font-size:1.05rem;">InvoiceFlow Sample</div>
            <div class="text-muted" style="font-size:0.72rem;">sample@invoiceflow.com</div>
          </div>
          <span class="if-mock-badge if-mock-badge-sent">SENT</span>
        </div>
        <div class="if-mock-row"><span>Web Design — Homepage</span><span>$1,500.00</span></div>
        <div class="if-mock-row"><span>Logo &amp; Branding</span><span>$450.00</span></div>
        <div class="if-mock-row"><span>SEO Package — Monthly</span><span>$499.00</span></div>
        <div class="if-mock-total">
          <span>Total Due</span>
          <span class="d-flex align-items-center gap-3">$2,449.00 <span class="if-mock-qr"></span></span>
        </div>
      </div>

    </div>
    <p class="if-lifecycle-caption" id="lifecycleCaption">Every invoice moves through these steps — click a card to see each one.</p>
  </div>
</header>

<!-- ═══════════════════════ FEATURES ═══════════════════════ -->
<section class="container my-5 py-3">
  <div class="row g-4">
    <div class="col-md-4">
      <div class="if-feature-card">
        <div class="if-feature-icon"><i class="bi bi-file-earmark-richtext"></i></div>
        <h5 class="fw-bold mb-2">Professional Invoices</h5>
        <p class="text-muted small mb-0">Build polished, branded invoices in minutes. Line items, taxes, discounts and totals calculated automatically.</p>
      </div>
    </div>
    <div class="col-md-4">
      <div class="if-feature-card">
        <div class="if-feature-icon"><i class="bi bi-send-check"></i></div>
        <h5 class="fw-bold mb-2">Send, Print or Download</h5>
        <p class="text-muted small mb-0">Email a PDF straight to your customer, print it, or download it for your records. All from one place.</p>
      </div>
    </div>
    <div class="col-md-4">
      <div class="if-feature-card">
        <div class="if-feature-icon"><i class="bi bi-graph-up-arrow"></i></div>
        <h5 class="fw-bold mb-2">Built to Scale With You</h5>
        <p class="text-muted small mb-0">Start free with guest invoices, then subscribe for saved customers, reports, payment links and more.</p>
      </div>
    </div>
  </div>
</section>

<!-- ═══════════════════════ RECENT INVOICES (GUEST) ═══════════════════════ -->
<section class="container my-5 py-3" id="recent-invoices">
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
      <h4 class="fw-bold mb-1">Recent Invoices</h4>
      <p class="text-muted small mb-0">Temporary invoices from this browser session are auto-deleted when it expires.</p>
    </div>
    <?php if ($secondsLeft > 0): ?>
    <span class="if-session-pill" id="sessionCountdown" data-seconds="<?= $secondsLeft ?>">
      <i class="bi bi-hourglass-split"></i> Session expires in <span id="countdownText"><?= $countdownText ?></span>
    </span>
    <?php endif; ?>
  </div>

  <div class="if-recent-card p-3 p-md-4">
    <?php if (empty($recentInvoices)): ?>
      <div class="text-center py-5">
        <i class="bi bi-inbox fs-1 text-muted opacity-50 d-block mb-2"></i>
        <p class="text-muted mb-3">No guest invoices yet in this session.</p>
        <a href="<?= APP_URL ?>/guest/create.php" class="btn if-btn-gradient btn-sm px-3">Create your first invoice</a>
      </div>
    <?php else: ?>
      <?php foreach ($recentInvoices as $gi): ?>
      <div class="if-recent-item flex-wrap">
        <div class="flex-shrink-0">
          <span class="if-guest-badge"><?= e($gi['invoice_number']) ?></span>
        </div>
        <div class="flex-grow-1">
          <div class="fw-semibold small"><?= e($gi['customer_name']) ?></div>
          <div class="text-muted" style="font-size:0.75rem;"><?= formatDate($gi['issue_date']) ?> &middot; <?= formatCurrency((float)$gi['total'], $gi['currency']) ?></div>
        </div>
        <div class="d-flex gap-2">
          <a class="if-action-btn" title="Edit" href="<?= APP_URL ?>/guest/create.php?id=<?= (int)$gi['id'] ?>"><i class="bi bi-pencil"></i></a>
          <a class="if-action-btn" title="Download" href="<?= APP_URL ?>/guest/pdf.php?id=<?= (int)$gi['id'] ?>&download=1"><i class="bi bi-download"></i></a>
          <button class="if-action-btn if-send-invoice" title="Send" data-id="<?= (int)$gi['id'] ?>" data-email="<?= e($gi['customer_email'] ?? '') ?>"><i class="bi bi-send"></i></button>
          <a class="if-action-btn" title="Print" href="<?= APP_URL ?>/guest/pdf.php?id=<?= (int)$gi['id'] ?>" target="_blank"><i class="bi bi-printer"></i></a>
          <button class="if-action-btn if-save-drive" title="Save to Google Drive" data-id="<?= (int)$gi['id'] ?>"><i class="bi bi-google"></i></button>
          <button class="if-action-btn if-delete-invoice" title="Delete" data-id="<?= (int)$gi['id'] ?>"><i class="bi bi-trash"></i></button>
        </div>
      </div>
      <?php endforeach; ?>
      <div class="text-center mt-3">
        <small class="text-muted"><?= $invoiceCount ?> of <?= $invoiceLimit ?> guest invoices used this session</small>
      </div>
    <?php endif; ?>
  </div>
</section>

<!-- ═══════════════════════ CTA BAND ═══════════════════════ -->
<section class="container my-5">
  <div class="if-cta-band">
    <h3 class="fw-bold mb-2">Ready for saved customers, reports &amp; payment links?</h3>
    <p class="mb-4" style="opacity:.8;">Subscribe to unlock the full InvoiceFlow dashboard with unlimited invoices, saved customers and products, online payments, and detailed reports.</p>
    <a href="<?= APP_URL ?>/pricing/index.php" class="btn btn-light btn-lg px-4 fw-semibold">View Pricing</a>
  </div>
</section>

<?php require __DIR__ . '/includes/public_footer.php'; ?>
<script>
(function () {
  'use strict';

  // ── Guest session countdown ──────────────────────────────
  var pill = document.getElementById('sessionCountdown');
  if (pill) {
    var left = parseInt(pill.dataset.seconds, 10) || 0;
    var txt  = document.getElementById('countdownText');
    var timer = setInterval(function () {
      left--;
      if (left <= 0) { clearInterval(timer); window.location.reload(); return; }
      var m = Math.floor(left / 60), s = left % 60;
      txt.textContent = String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
    }, 1000);
  }

  // ── Delete guest invoice ──────────────────────────────────
  document.querySelectorAll('.if-delete-invoice').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = btn.dataset.id;
      Swal.fire({
        icon: 'warning', title: 'Delete this invoice?',
        text: 'This cannot be undone.', showCancelButton: true,
        confirmButtonText: 'Delete', confirmButtonColor: '#dc3545',
      }).then(function (r) {
        if (!r.isConfirmed) return;
        fetch('<?= APP_URL ?>/guest/delete.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: 'id=' + encodeURIComponent(id) + '&csrf_token=<?= urlencode(csrfToken()) ?>',
        }).then(function () { window.location.reload(); });
      });
    });
  });

  // ── Send guest invoice by email ────────────────────────────
  document.querySelectorAll('.if-send-invoice').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = btn.dataset.id;
      Swal.fire({
        icon: 'question',
        title: 'Send Invoice',
        input: 'email',
        inputLabel: 'Recipient email',
        inputValue: btn.dataset.email || '',
        inputPlaceholder: 'customer@example.com',
        showCancelButton: true,
        confirmButtonText: 'Send',
        confirmButtonColor: '#3730A3',
        inputValidator: function (value) {
          if (!value) return 'Please enter a recipient email address.';
        },
      }).then(function (r) {
        if (!r.isConfirmed) return;
        fetch('<?= APP_URL ?>/guest/send.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: 'id=' + encodeURIComponent(id) + '&email=' + encodeURIComponent(r.value) + '&csrf_token=<?= urlencode(csrfToken()) ?>',
        })
        .then(function (res) { return res.json(); })
        .then(function (res) {
          Swal.fire({
            icon: res.success ? 'success' : 'error',
            title: res.success ? 'Invoice Sent' : 'Send Failed',
            text: res.message || 'Something went wrong.',
          });
        })
        .catch(function () {
          Swal.fire({ icon: 'error', title: 'Network Error', text: 'Could not reach the server. Please try again.' });
        });
      });
    });
  });

  // ── Save to Google Drive (placeholder — needs Drive API/OAuth) ──
  document.querySelectorAll('.if-save-drive').forEach(function (btn) {
    btn.addEventListener('click', function () {
      Swal.fire({
        icon: 'info', title: 'Coming soon',
        text: 'Google Drive export needs a connected Google account — this will be enabled once Google sign-in is set up.',
      });
    });
  });

  // ── Invoice lifecycle cards: click to focus + auto-cycle ──
  const lifecycleCards   = Array.from(document.querySelectorAll('.if-lifecycle-row .if-mock-invoice'));
  const lifecycleCaption = document.getElementById('lifecycleCaption');
  const captions = [
    'Every invoice starts as a Draft, edit it freely before it goes anywhere.',
    'Saved invoices are stored to your account, ready to send whenever you are.',
    'Once your customer pays, mark the invoice Paid and track it automatically.',
    'Sent invoices go straight to your customer’s inbox as a PDF.',
  ];
  let activeStep = 0;
  let autoTimer  = null;

  function setActiveStep(i, userInitiated) {
    activeStep = i;
    lifecycleCards.forEach((card, idx) => card.classList.toggle('active', idx === i));
    if (lifecycleCaption) lifecycleCaption.textContent = captions[i] || '';
    if (userInitiated) restartAutoCycle();
  }

  function restartAutoCycle() {
    if (autoTimer) clearInterval(autoTimer);
    autoTimer = setInterval(() => {
      setActiveStep((activeStep + 1) % lifecycleCards.length, false);
    }, 2800);
  }

  lifecycleCards.forEach((card, idx) => {
    card.addEventListener('click', () => setActiveStep(idx, true));
  });

  if (lifecycleCards.length) {
    setActiveStep(0, false);
    restartAutoCycle();
  }
})();
</script>
</body>
</html>
