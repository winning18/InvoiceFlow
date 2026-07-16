<?php
/**
 * InvoiceFlow - Guest Invoice Preview
 * File: InvoiceFlow/guest/view.php
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/guest_session.php';

$guest     = getGuestSession();
$db        = Database::getInstance();
$invoiceId = (int) ($_GET['id'] ?? 0);

$stmt = $db->prepare("
    SELECT gi.*, gc.name AS customer_name, gc.email AS customer_email,
           gc.phone AS customer_phone, gc.address AS customer_address
    FROM guest_invoices gi
    JOIN guest_customers gc ON gc.id = gi.guest_customer_id
    WHERE gi.id = :id AND gi.guest_session_id = :sid
");
$stmt->execute([':id' => $invoiceId, ':sid' => $guest['id']]);
$inv = $stmt->fetch();

if (!$inv) {
    setFlash('danger', 'Guest invoice not found (it may have expired).');
    redirect('/index.php');
}

$itemStmt = $db->prepare("SELECT * FROM guest_invoice_items WHERE guest_invoice_id = :id ORDER BY sort_order, id");
$itemStmt->execute([':id' => $invoiceId]);
$items = $itemStmt->fetchAll();

$secondsLeft = guestSessionSecondsLeft($guest);
// Not gmdate('i:s', ...) — that treats $secondsLeft as a timestamp and wraps
// every 3600s, showing "00:00" for a freshly-started (~3600s) timer.
$countdownText = sprintf('%02d:%02d', intdiv($secondsLeft, 60), $secondsLeft % 60);
$pageTitle     = 'Invoice ' . $inv['invoice_number'];

// Guest invoices only ever carry draft/sent — see includes/functions.php's
// getStatusColor() for the single source of truth shared across web + PDF,
// account + guest.
$sc = getStatusColor($inv['status']);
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
<link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
<style>
/* Ported from invoices/view.php so guest and account invoices read as one
   design system — only the data source differs. */
.invoice-paper {
    background: #fff;
    border-radius: 1rem;
    box-shadow: 0 2px 24px rgba(0,0,0,.08);
    padding: 3rem;
    max-width: 860px;
    margin: 0 auto;
    position: relative;
    overflow: hidden;
}
/* Type scale (web column) — role: size/weight
   title 24px/500 · total 20px/500 · heading 16px/500
   body 14px/400 · label 12px/400 · fine print 11px/400
   Mirrored in invoices/view.php and, in pt, in the PDF templates. */
.inv-header-brand {
    font-size: 24px;
    font-weight: 500;
    line-height: 1.3;
    background: linear-gradient(135deg,#3730A3,#4338CA);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}
.inv-number { font-size: 12px; font-weight: 400; color: #64748b; font-variant-numeric: tabular-nums; }
.inv-status-badge {
    display: inline-block;
    padding: .35rem 1rem;
    border-radius: 2rem;
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: .06em;
}
.inv-section-label {
    font-size: 12px;
    font-weight: 400;
    text-transform: uppercase;
    letter-spacing: .1em;
    color: #94a3b8;
    margin-bottom: .4rem;
}
.inv-address {
    font-size: 14px;
    font-weight: 400;
    color: #374151;
    line-height: 1.5;
}
.inv-table { font-variant-numeric: tabular-nums; }
.inv-table thead th {
    font-size: 12px;
    font-weight: 400;
    line-height: 1.3;
    text-transform: uppercase;
    letter-spacing: .07em;
    color: #94a3b8;
    border-bottom: 2px solid #f1f5f9;
    padding: .6rem .75rem;
}
.inv-table tbody td {
    padding: .75rem;
    font-size: 14px;
    font-weight: 400;
    line-height: 1.3;
    border-color: #f8fafc;
    vertical-align: middle;
}
.inv-table tbody tr:last-child td { border-bottom: none; }
.inv-totals-row td {
    padding: .35rem .75rem;
    font-size: 14px;
    font-weight: 400;
    line-height: 1.3;
    font-variant-numeric: tabular-nums;
}
.inv-total-final {
    font-size: 20px;
    font-weight: 500;
    color: #3730A3;
    border-top: 2px solid #e2e8f0 !important;
}
.inv-divider {
    border-color: #f1f5f9;
    margin: 2rem 0;
}
.inv-footer {
    font-size: 11px;
    font-weight: 400;
    color: #94a3b8;
    text-align: center;
    margin-top: 2rem;
    line-height: 1.5;
}
.inv-watermark {
    position: absolute;
    top: 50%; left: 50%;
    transform: translate(-50%,-50%) rotate(-25deg);
    font-size: 7rem;
    font-weight: 800;
    color: var(--if-brand-1);
    opacity: .06;
    white-space: nowrap;
    pointer-events: none;
    z-index: 0;
}
.invoice-paper > * { position: relative; z-index: 1; }
@media print {
    .no-print { display: none !important; }
    body { background: #fff !important; }
    .invoice-paper { box-shadow: none !important; border-radius: 0 !important; }
}
</style>
</head>
<body class="if-public">
<?php require __DIR__ . '/../includes/public_nav.php'; ?>

<section class="container my-4" style="max-width:900px;">
  <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2 no-print">
    <a href="<?= APP_URL ?>/index.php#recent-invoices" class="btn btn-light rounded-3 border">
        <i class="bi bi-arrow-left me-1"></i> Back
    </a>

    <div class="d-flex gap-2 flex-wrap align-items-center">
        <?php if ($secondsLeft > 0): ?>
        <span class="if-session-pill me-2"><i class="bi bi-hourglass-split"></i> Session expires in <?= $countdownText ?></span>
        <?php endif; ?>

        <a href="<?= APP_URL ?>/guest/create.php?id=<?= (int)$inv['id'] ?>" class="btn btn-light rounded-3 border">
            <i class="bi bi-pencil me-1"></i> Edit
        </a>

        <button class="btn btn-light rounded-3 border" onclick="printInvoice()">
            <i class="bi bi-printer me-1"></i> Print
        </button>

        <button type="button" class="btn btn-light rounded-3 border" id="shareInvoiceBtn">
            <i class="bi bi-share me-1"></i> Share
        </button>

        <button type="button" class="btn btn-success rounded-3" data-bs-toggle="modal" data-bs-target="#sendModal">
            <i class="bi bi-envelope me-1"></i> Send
        </button>

        <div class="btn-group">
            <a href="<?= APP_URL ?>/guest/pdf.php?id=<?= (int)$inv['id'] ?>" target="_blank" class="btn btn-primary rounded-start-3">
                <i class="bi bi-eye me-1"></i> View PDF
            </a>
            <a href="<?= APP_URL ?>/guest/pdf.php?id=<?= (int)$inv['id'] ?>&download=1" class="btn btn-primary border-start border-light rounded-end-3">
                <i class="bi bi-download me-1"></i> Download
            </a>
        </div>

        <button type="button" class="btn btn-outline-danger rounded-3" id="deleteBtn">
            <i class="bi bi-trash me-1"></i> Delete
        </button>
    </div>
  </div>

  <div class="invoice-paper-wrap">
    <div class="invoice-paper">
      <div class="inv-watermark">InvoiceFlow</div>

      <div class="row align-items-start mb-4">
          <div class="col d-flex align-items-center gap-3">
              <?php if (!empty($guest['business_logo'])): ?>
              <img src="<?= e(APP_URL . '/' . $guest['business_logo']) ?>" alt="Logo" style="height:48px;max-width:140px;object-fit:contain;">
              <?php endif; ?>
              <div>
                <div class="inv-header-brand"><?= e($guest['business_name'] ?: 'Your Business') ?></div>
                <div class="inv-number mt-1">Invoice #<?= e($inv['invoice_number']) ?></div>
              </div>
          </div>
          <div class="col-auto text-end">
              <span class="inv-status-badge" style="background:<?= $sc['bg'] ?>;color:<?= $sc['text'] ?>;">
                  <?= strtoupper($inv['status']) ?>
              </span>
              <div class="text-muted small mt-2">Issued: <?= formatDate($inv['issue_date']) ?></div>
              <div class="text-muted small">Due: <?= formatDate($inv['due_date']) ?></div>
          </div>
      </div>

      <hr class="inv-divider mt-0">

      <div class="row mb-4">
          <div class="col-12 col-md-6 mb-3 mb-md-0">
              <div class="inv-section-label">From</div>
              <div class="inv-address">
                  <strong><?= e($guest['business_name'] ?: 'Your Business') ?></strong><br>
                  <?php if (!empty($guest['business_address'])): ?><?= e($guest['business_address']) ?><br><?php endif; ?>
                  <?php if (!empty($guest['business_email'])): ?><?= e($guest['business_email']) ?><br><?php endif; ?>
                  <?php if (!empty($guest['business_phone'])): ?><?= e($guest['business_phone']) ?><?php endif; ?>
              </div>
          </div>
          <div class="col-12 col-md-6">
              <div class="inv-section-label">Bill To</div>
              <div class="inv-address">
                  <strong><?= e($inv['customer_name']) ?></strong><br>
                  <?php if (!empty($inv['customer_email'])): ?><?= e($inv['customer_email']) ?><br><?php endif; ?>
                  <?php if (!empty($inv['customer_phone'])): ?><?= e($inv['customer_phone']) ?><br><?php endif; ?>
                  <?php if (!empty($inv['customer_address'])): ?><?= e($inv['customer_address']) ?><?php endif; ?>
              </div>
          </div>
      </div>

      <div class="table-responsive mb-0">
          <table class="table inv-table">
              <thead>
                  <tr>
                      <th style="width:5%">#</th>
                      <th style="width:40%">Description</th>
                      <th style="width:12%">Unit</th>
                      <th style="width:10%">Qty</th>
                      <th style="width:15%">Price</th>
                      <th style="width:18%" class="text-end">Total</th>
                  </tr>
              </thead>
              <tbody>
              <?php foreach ($items as $i => $it): ?>
                  <tr>
                      <td class="text-muted"><?= $i + 1 ?></td>
                      <td><div class="fw-medium"><?= e($it['description']) ?></div></td>
                      <td class="text-muted small"><?= e($it['unit']) ?></td>
                      <td><?= number_format((float)$it['quantity'], 2) ?></td>
                      <td><?= formatCurrency((float)$it['unit_price'], $inv['currency']) ?></td>
                      <td class="text-end fw-semibold"><?= formatCurrency((float)$it['total'], $inv['currency']) ?></td>
                  </tr>
              <?php endforeach; ?>
              </tbody>
          </table>
      </div>

      <div class="row justify-content-end">
          <div class="col-12 col-md-5">
              <table class="table table-borderless mb-0">
                  <tbody>
                      <tr class="inv-totals-row">
                          <td class="text-muted">Subtotal</td>
                          <td class="text-end"><?= formatCurrency((float)$inv['subtotal'], $inv['currency']) ?></td>
                      </tr>
                      <tr class="inv-totals-row">
                          <td class="text-muted">Tax (<?= number_format((float)$inv['tax_rate'], 2) ?>%)</td>
                          <td class="text-end"><?= formatCurrency((float)$inv['tax_amount'], $inv['currency']) ?></td>
                      </tr>
                      <tr class="inv-totals-row inv-total-final">
                          <td><strong>Total</strong></td>
                          <td class="text-end"><?= formatCurrency((float)$inv['total'], $inv['currency']) ?></td>
                      </tr>
                  </tbody>
              </table>
          </div>
      </div>

      <?php if (!empty($inv['notes'])): ?>
      <hr class="inv-divider">
      <div class="row g-4">
          <div class="col-12 col-md-6">
              <div class="inv-section-label">Notes</div>
              <div class="text-muted small" style="line-height:1.7;"><?= nl2br(e($inv['notes'])) ?></div>
          </div>
      </div>
      <?php endif; ?>

      <div class="inv-footer">
          This is a free guest invoice — it carries an InvoiceFlow watermark and will be deleted when your session expires.
      </div>
    </div>
  </div>
</section>

<!-- Send Modal -->
<div class="modal fade" id="sendModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4">
      <div class="modal-header border-0">
        <h6 class="modal-title fw-bold" style="font-size:16px;font-weight:500;">Send Invoice</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <label class="form-label small fw-semibold">Recipient Email</label>
        <input type="email" id="sendToEmail" class="form-control" value="<?= e($inv['customer_email'] ?? '') ?>" required>
      </div>
      <div class="modal-footer border-0">
        <button type="button" class="btn if-btn-gradient w-100" id="sendConfirmBtn">
          <i class="bi bi-send me-1"></i> Send Now
        </button>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/public_footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>
<script>
const APP_URL = '<?= APP_URL ?>';
const INVOICE_ID = <?= (int)$inv['id'] ?>;
const CSRF = '<?= csrfToken() ?>';

document.getElementById('deleteBtn').addEventListener('click', function () {
  Swal.fire({
    icon: 'warning', title: 'Delete this invoice?', text: 'This cannot be undone.',
    showCancelButton: true, confirmButtonText: 'Delete', confirmButtonColor: '#dc3545',
  }).then(function (r) {
    if (!r.isConfirmed) return;
    fetch(APP_URL + '/guest/delete.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'id=' + INVOICE_ID + '&csrf_token=' + encodeURIComponent(CSRF),
    }).then(function () { window.location.href = APP_URL + '/index.php#recent-invoices'; });
  });
});

document.getElementById('sendConfirmBtn').addEventListener('click', function () {
  const email = document.getElementById('sendToEmail').value.trim();
  if (!email) { return; }
  const btn = this;
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Sending...';

  fetch(APP_URL + '/guest/send.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'id=' + INVOICE_ID + '&email=' + encodeURIComponent(email) + '&csrf_token=' + encodeURIComponent(CSRF),
  })
  .then(r => r.json())
  .then(res => {
    btn.disabled = false;
    btn.innerHTML = '<i class="bi bi-send me-1"></i> Send Now';
    const modalEl = document.getElementById('sendModal');
    bootstrap.Modal.getInstance(modalEl)?.hide();
    if (res.success) {
      Swal.fire({ icon: 'success', title: 'Invoice Sent', text: res.message });
    } else {
      Swal.fire({ icon: 'error', title: 'Send Failed', text: res.message || 'Something went wrong.' });
    }
  });
});

function printInvoice() {
  const w = window.open(APP_URL + '/guest/pdf.php?id=' + INVOICE_ID, '_blank', 'width=900,height=700');
  if (!w) return; // popup blocked
  w.addEventListener('load', () => { w.focus(); w.print(); });
}

const shareBtn   = document.getElementById('shareInvoiceBtn');
const shareUrl   = "<?= APP_URL ?>/guest/view.php?id=<?= $invoiceId ?>";
const shareTitle = "Invoice <?= e($inv['invoice_number']) ?>";
const shareText  = "Please review your invoice <?= e($inv['invoice_number']) ?>.";

shareBtn?.addEventListener('click', async () => {
  if (navigator.share) {
    try { await navigator.share({ title: shareTitle, text: shareText, url: shareUrl }); }
    catch (err) { console.error('Share failed or was cancelled', err); }
  } else if (navigator.clipboard) {
    try {
      await navigator.clipboard.writeText(shareUrl);
      Swal.fire({ icon: 'success', title: 'Link copied', text: 'Invoice link copied to clipboard.', timer: 2000, showConfirmButton: false, position: 'top-end', toast: true });
    } catch (err) {
      console.error('Could not copy link', err);
      Swal.fire({ icon: 'error', title: 'Share not supported', text: 'Your browser does not support direct sharing.', confirmButtonColor: '#3730A3' });
    }
  } else {
    Swal.fire({ icon: 'info', title: 'Share not supported', text: 'Please copy the address from your browser to share this invoice.', confirmButtonColor: '#3730A3' });
  }
});
</script>
</body>
</html>
