<?php
/**
 * InvoiceFlow - How-To Guide (interactive)
 * File: InvoiceFlow/guides/index.php
 * Walks a first-time guest through the real guest invoice builder
 * (guest/create.php) step by step, mirroring its actual UI.
 */
require_once __DIR__ . '/../config/app.php';
$pageTitle = 'How-To Guide';

$steps = [
    [
        'title' => 'Start Your Free Session',
        'body'  => 'Click "Create New Invoice" from the homepage — no account, no email, no password. InvoiceFlow gives you a temporary session that lasts 1 hour, shown as a countdown in the corner. You can create up to 3 invoices per session.',
    ],
    [
        'title' => 'Add Your Business Info',
        'body'  => 'Enter your business name, email, phone and address. This is saved for the rest of your session, so you only fill it in once — every invoice you create afterward reuses it automatically.',
    ],
    [
        'title' => 'Choose or Add a Customer',
        'body'  => 'Pick an existing customer from this session, or select "+ Add New Customer" to enter their name, email, phone and address inline. Once added, they\'ll appear in the dropdown for your next invoice too.',
    ],
    [
        'title' => 'Add Products or Services',
        'body'  => 'Add a line for each product or service: pick one you\'ve already used this session, or type a new name, unit price, unit (e.g. "hr", "project") and quantity. The line total updates instantly.',
    ],
    [
        'title' => 'Set Dates, Tax &amp; Notes',
        'body'  => 'Set the issue date, due date and an overall tax rate — the subtotal, tax and grand total are calculated live in the summary panel. Add any notes your customer should see.',
    ],
    [
        'title' => 'Save &amp; Preview',
        'body'  => 'Save your invoice as a Draft or mark it Sent. Guest invoices carry a small InvoiceFlow watermark and don\'t include a payment link — both come with a paid subscription.',
    ],
    [
        'title' => 'Download, Print or Send',
        'body'  => 'From the invoice preview: download the PDF, print it, email it straight to your customer, or delete it. Everything you create is listed under "Recent Invoices" on the homepage until your session expires.',
    ],
];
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
.if-stepper { display:flex; align-items:flex-start; gap:0; margin-bottom:2.5rem; overflow-x:auto; padding-bottom:.5rem; }
.if-step-dot {
  flex-shrink:0; width:34px; height:34px; border-radius:50%; display:flex; align-items:center; justify-content:center;
  font-weight:700; font-size:.85rem; background:#eef0fb; color:#8688a1; border:2px solid transparent;
  cursor:pointer; transition:all .2s; position:relative; z-index:1;
}
.if-step-dot.done { background:var(--if-brand-1); color:#fff; }
.if-step-dot.active { background:#fff; color:var(--if-brand-1); border-color:var(--if-brand-1); box-shadow:0 0 0 4px rgba(55, 48, 163,.15); }
.if-step-line { flex:1; height:2px; background:#e5e7f0; margin-top:16px; min-width:24px; }
.if-step-line.done { background:var(--if-brand-1); }
.if-guide-panel { display:none; }
.if-guide-panel.active { display:block; animation: ifFadeIn .3s ease; }
@keyframes ifFadeIn { from { opacity:0; transform:translateY(6px); } to { opacity:1; transform:translateY(0); } }

/* ── Mock UI snippets, mirroring guest/create.php's real look ── */
.if-mock-ui { background:#fff; border-radius:1rem; box-shadow:0 4px 24px rgba(0,0,0,.06); padding:1.5rem; }
.if-mock-field label { font-size:.72rem; font-weight:600; color:#8688a1; text-transform:uppercase; letter-spacing:.04em; display:block; margin-bottom:.3rem; }
.if-mock-field .box { background:#f8f9ff; border:1px solid #e5e7f0; border-radius:.55rem; padding:.5rem .75rem; font-size:.85rem; color:#33344a; }
.if-mock-row { display:flex; gap:.6rem; align-items:center; padding:.5rem 0; border-bottom:1px solid #f3f3fa; font-size:.82rem; }
.if-mock-row:last-child { border-bottom:none; }
.if-mock-badge-session { display:inline-flex; align-items:center; gap:.35rem; background:#fff3cd; color:#856404; font-size:.72rem; font-weight:700; padding:.3rem .8rem; border-radius:99px; }
.if-mock-total-box { background:#f8f9ff; border:1px solid #e8eaf6; border-radius:.7rem; padding:1rem 1.2rem; }
.if-mock-watermark { position:absolute; top:35%; left:50%; transform:translate(-50%,-50%) rotate(-22deg); font-size:2.4rem; font-weight:800; color:var(--if-brand-1); opacity:.08; white-space:nowrap; pointer-events:none; }
</style>
</head>
<body class="if-public">
<?php require __DIR__ . '/../includes/public_nav.php'; ?>

<header class="if-hero" style="padding:3.5rem 1rem 2rem;">
  <div class="container">
    <h1 style="font-size:2.1rem;">How to Create Your First Invoice</h1>
    <p class="if-subtitle">A step-by-step walkthrough of the guest invoice builder — no account required.</p>
  </div>
</header>

<section class="container my-4 pb-5" style="max-width:820px;">

  <div class="if-stepper" id="ifStepper">
    <?php foreach ($steps as $i => $s): ?>
      <div class="if-step-dot <?= $i === 0 ? 'active' : '' ?>" data-step="<?= $i ?>" title="<?= e($s['title']) ?>"><?= $i + 1 ?></div>
      <?php if ($i < count($steps) - 1): ?><div class="if-step-line" data-line="<?= $i ?>"></div><?php endif; ?>
    <?php endforeach; ?>
  </div>

  <?php foreach ($steps as $i => $s): ?>
  <div class="if-guide-panel <?= $i === 0 ? 'active' : '' ?>" id="panel-<?= $i ?>">
    <div class="row g-4 align-items-center">
      <div class="col-md-6">
        <div class="text-muted small fw-semibold text-uppercase mb-2" style="letter-spacing:.05em;">Step <?= $i + 1 ?> of <?= count($steps) ?></div>
        <h4 class="fw-bold mb-3"><?= $s['title'] ?></h4>
        <p class="text-muted"><?= $s['body'] ?></p>
      </div>
      <div class="col-md-6">
        <?php
        // ── Per-step mock visual, mirroring the real guest builder UI ──
        switch ($i):
        case 0: ?>
          <div class="if-mock-ui text-center">
            <span class="if-mock-badge-session"><i class="bi bi-hourglass-split"></i> Session expires in 59:47</span>
            <div class="mt-3">
              <a class="btn if-btn-gradient w-100"><i class="bi bi-lightning-charge-fill me-2"></i>Create New Invoice</a>
            </div>
            <div class="text-muted small mt-2">3 of 3 guest invoices remaining</div>
          </div>
        <?php break; case 1: ?>
          <div class="if-mock-ui">
            <div class="if-mock-field mb-2"><label>Business Name</label><div class="box">Acme Studio</div></div>
            <div class="if-mock-field mb-2"><label>Business Email</label><div class="box">hello@acmestudio.com</div></div>
            <div class="if-mock-field"><label>Business Phone</label><div class="box">+1 202-555-0148</div></div>
          </div>
        <?php break; case 2: ?>
          <div class="if-mock-ui">
            <div class="if-mock-field mb-2"><label>Customer</label><div class="box d-flex justify-content-between">James Carter <i class="bi bi-chevron-down text-muted"></i></div></div>
            <div class="if-mock-field"><label>+ Add New Customer</label>
              <div class="box text-muted">Name, email, phone, address…</div>
            </div>
          </div>
        <?php break; case 3: ?>
          <div class="if-mock-ui">
            <div class="if-mock-row fw-semibold text-muted"><span style="flex:2;">Product</span><span style="flex:1;">Price</span><span style="flex:1;">Qty</span><span style="flex:1;">Total</span></div>
            <div class="if-mock-row"><span style="flex:2;">Web Design</span><span style="flex:1;">$500</span><span style="flex:1;">1</span><span style="flex:1;">$500</span></div>
            <div class="if-mock-row"><span style="flex:2;">Logo &amp; Branding</span><span style="flex:1;">$150</span><span style="flex:1;">2</span><span style="flex:1;">$300</span></div>
            <a class="btn btn-sm w-100 mt-2" style="border:2px dashed #c7d2fe;color:var(--if-brand-1);background:#f5f3ff;">+ Add Product / Service</a>
          </div>
        <?php break; case 4: ?>
          <div class="if-mock-ui">
            <div class="row g-2">
              <div class="col-6 if-mock-field"><label>Issue Date</label><div class="box">Jul 16, 2026</div></div>
              <div class="col-6 if-mock-field"><label>Due Date</label><div class="box">Jul 30, 2026</div></div>
              <div class="col-6 if-mock-field mt-2"><label>Tax Rate</label><div class="box">10%</div></div>
              <div class="col-12 if-mock-field mt-2"><label>Notes</label><div class="box text-muted">Thank you for your business!</div></div>
            </div>
          </div>
        <?php break; case 5: ?>
          <div class="if-mock-ui">
            <div class="if-mock-total-box">
              <div class="d-flex justify-content-between small text-muted"><span>Subtotal</span><span>$800.00</span></div>
              <div class="d-flex justify-content-between small text-muted mt-1"><span>Tax (10%)</span><span>$80.00</span></div>
              <div class="d-flex justify-content-between fw-bold fs-5 mt-2 pt-2 border-top"><span>Total</span><span>$880.00</span></div>
            </div>
            <a class="btn if-btn-gradient w-100 mt-3"><i class="bi bi-floppy me-1"></i> Save &amp; Preview</a>
          </div>
        <?php break; case 6: ?>
          <div class="if-mock-ui position-relative overflow-hidden">
            <div class="if-mock-watermark">InvoiceFlow</div>
            <div class="d-flex gap-2 flex-wrap position-relative">
              <span class="btn btn-sm if-btn-outline"><i class="bi bi-pencil me-1"></i>Edit</span>
              <span class="btn btn-sm if-btn-outline"><i class="bi bi-download me-1"></i>Download</span>
              <span class="btn btn-sm if-btn-outline"><i class="bi bi-printer me-1"></i>Print</span>
              <span class="btn btn-sm if-btn-gradient"><i class="bi bi-send me-1"></i>Send</span>
              <span class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1"></i>Delete</span>
            </div>
          </div>
        <?php endswitch; ?>
      </div>
    </div>
  </div>
  <?php endforeach; ?>

  <div class="d-flex justify-content-between mt-4 pt-3 border-top">
    <button type="button" class="btn if-btn-outline px-4" id="guideBackBtn"><i class="bi bi-arrow-left me-1"></i> Back</button>
    <button type="button" class="btn if-btn-gradient px-4" id="guideNextBtn">Next <i class="bi bi-arrow-right ms-1"></i></button>
  </div>

  <div class="text-center mt-5 pt-4 border-top" id="guideFinalCta" style="display:none;">
    <h5 class="fw-bold mb-2">Ready to try it yourself?</h5>
    <p class="text-muted mb-3">No account needed — your first invoice is a click away.</p>
    <a href="<?= APP_URL ?>/guest/create.php" class="btn if-btn-gradient btn-lg px-4">
      <i class="bi bi-lightning-charge-fill me-2"></i>Create New Invoice
    </a>
  </div>

</section>

<?php require __DIR__ . '/../includes/public_footer.php'; ?>
<script>
const TOTAL_STEPS = <?= count($steps) ?>;
let current = 0;

function render() {
  document.querySelectorAll('.if-guide-panel').forEach((el, i) => el.classList.toggle('active', i === current));
  document.querySelectorAll('.if-step-dot').forEach((el, i) => {
    el.classList.toggle('active', i === current);
    el.classList.toggle('done', i < current);
  });
  document.querySelectorAll('.if-step-line').forEach((el, i) => el.classList.toggle('done', i < current));

  document.getElementById('guideBackBtn').disabled = current === 0;
  const nextBtn = document.getElementById('guideNextBtn');
  const isLast = current === TOTAL_STEPS - 1;
  nextBtn.innerHTML = isLast ? 'Finish <i class="bi bi-check-lg ms-1"></i>' : 'Next <i class="bi bi-arrow-right ms-1"></i>';
  document.getElementById('guideFinalCta').style.display = isLast ? 'block' : 'none';
}

document.getElementById('guideNextBtn').addEventListener('click', () => {
  if (current < TOTAL_STEPS - 1) { current++; render(); window.scrollTo({top: document.getElementById('ifStepper').offsetTop - 100, behavior:'smooth'}); }
});
document.getElementById('guideBackBtn').addEventListener('click', () => {
  if (current > 0) { current--; render(); }
});
document.querySelectorAll('.if-step-dot').forEach(dot => {
  dot.addEventListener('click', () => { current = parseInt(dot.dataset.step, 10); render(); });
});

render();
</script>
</body>
</html>
