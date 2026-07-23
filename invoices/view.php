<?php
/**
 * InvoiceFlow - View Invoice
 * File: InvoiceFlow/invoices/view.php
 */

require_once __DIR__ . '/../config/app.php';
requireLogin();

$invoiceId = (int)($_GET['id'] ?? 0);
if ($invoiceId <= 0) {
    redirect('/invoices/index.php');
}

$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];

// ── Fetch Invoice ─────────────────────────────────────────────
$stmt = $db->prepare("
    SELECT i.*,
           c.name      AS customer_name,
           c.company   AS customer_company,
           c.email     AS customer_email,
           c.phone     AS customer_phone,
           c.address   AS customer_address,
           c.city      AS customer_city,
           c.state     AS customer_state,
           c.zip       AS customer_zip,
           c.country   AS customer_country
      FROM invoices i
      JOIN customers c ON c.id = i.customer_id
     WHERE i.id = :id AND i.account_id = :aid
");
$stmt->execute([':id' => $invoiceId, ':aid' => $accountId]);
$inv = $stmt->fetch();

if (!$inv) {
    setFlash('danger', 'Invoice not found.');
    redirect('/invoices/index.php');
}

// ── Fetch Line Items ──────────────────────────────────────────
$items = $db->prepare("
    SELECT ii.*,
           p.name AS product_name,
           p.unit
      FROM invoice_items ii
      LEFT JOIN products p ON p.id = ii.product_id
     WHERE ii.invoice_id = :id
  ORDER BY ii.id ASC
");
$items->execute([':id' => $invoiceId]);
$lineItems = $items->fetchAll();

$pageTitle = 'Invoice ' . $inv['invoice_number'];

// Allowed next statuses
$nextStatuses = [
    'draft'     => ['sent', 'cancelled'],
    'sent'      => ['paid', 'partial', 'overdue', 'cancelled'],
    'partial'   => ['paid', 'overdue', 'cancelled', 'voided'],
    'overdue'   => ['paid', 'partial', 'cancelled', 'voided'],
    'paid'      => [],
    'voided'    => [],
    'cancelled' => [],
];

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.invoice-paper {
    background: #fff;
    border-radius: 1rem;
    box-shadow: 0 2px 24px rgba(0,0,0,.08);
    padding: 3rem;
    max-width: 860px;
    margin: 0 auto;
}
/* Type scale (web column) — role: size/weight
   title 24px/500 · total 20px/500 · heading 16px/500
   body 14px/400 · label 12px/400 · fine print 11px/400
   Mirrored in guest/view.php and, in pt, in the PDF templates. */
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
@media print {
    .no-print { display: none !important; }
    body { background: #fff !important; }
    .invoice-paper {
        box-shadow: none !important;
        border-radius: 0 !important;
        padding: 1.5rem !important;
        max-width: 100% !important;
    }
    .sidebar, .topbar, .footer,
    #appWrapper > .main-wrapper > .topbar,
    .content-area > *:not(.invoice-paper-wrap) {
        display: none !important;
    }
    .content-area { padding: 0 !important; }
    .invoice-paper-wrap { display: block !important; }
}
</style>

<div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2 no-print">
    <a href="<?= APP_URL ?>/invoices/index.php" class="btn btn-light rounded-3 border">
        <i class="bi bi-arrow-left me-1"></i> Back
    </a>

    <div class="d-flex gap-2 flex-wrap">
        <?php if (!in_array($inv['status'], ['cancelled', 'voided'], true)): ?>
        <div class="dropdown">
            <button class="btn btn-light rounded-3 border dropdown-toggle" data-bs-toggle="dropdown">
                <i class="bi bi-arrow-repeat me-1"></i> Status
            </button>
            <ul class="dropdown-menu shadow border-0 rounded-3">
                <?php foreach (($nextStatuses[$inv['status']] ?? []) as $ns): ?>
                <li>
                    <a class="dropdown-item small py-2" href="#"
                       onclick="changeStatus(<?= $invoiceId ?>, '<?= $ns ?>'); return false;">
                        <?= ucfirst($ns) ?>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <?php if (!in_array($inv['status'], ['paid', 'cancelled', 'voided'], true)): ?>
        <a href="<?= APP_URL ?>/invoices/edit.php?id=<?= $invoiceId ?>" class="btn btn-light rounded-3 border">
            <i class="bi bi-pencil me-1"></i> Edit
        </a>
        <?php endif; ?>

        <button class="btn btn-light rounded-3 border" onclick="printInvoice()">
            <i class="bi bi-printer me-1"></i> Print
        </button>

        <!-- Share (system share) -->
        <button type="button"
                class="btn btn-light rounded-3 border"
                id="shareInvoiceBtn">
          <i class="bi bi-share me-1"></i> Share
        </button>

        <?php if (!in_array($inv['status'], ['cancelled', 'voided'], true)): ?>
        <button class="btn btn-success rounded-3" data-bs-toggle="modal" data-bs-target="#emailModal">
            <i class="bi bi-envelope me-1"></i> Email Invoice
        </button>
        <?php endif; ?>

        <?php if (!in_array($inv['status'], ['paid', 'cancelled', 'draft', 'voided'], true)): ?>
        <button class="btn btn-warning btn-sm" id="sendReminderBtn">
            <i class="bi bi-bell me-1"></i> Send Reminder
        </button>
        <?php endif; ?>

        <div class="btn-group">
            <a href="<?= APP_URL ?>/invoices/pdf.php?id=<?= $invoiceId ?>" target="_blank" class="btn btn-primary rounded-start-3">
                <i class="bi bi-eye me-1"></i> View PDF
            </a>
            <a href="<?= APP_URL ?>/invoices/pdf.php?id=<?= $invoiceId ?>&download=1" class="btn btn-primary border-start border-light rounded-end-3">
                <i class="bi bi-download me-1"></i> Download
            </a>
        </div>
    </div>
</div>

<div class="invoice-paper-wrap">
  <div class="invoice-paper">

    <div class="row align-items-start mb-4">
        <div class="col d-flex align-items-center gap-3">
            <?php if (getSetting('business_logo')): ?>
            <span class="logo-plate">
                <img src="<?= e(APP_URL . '/' . getSetting('business_logo')) ?>" alt="Logo" style="height:48px;max-width:140px;object-fit:contain;">
            </span>
            <?php endif; ?>
            <div>
                <div class="inv-header-brand"><?= e(getSetting('business_name', APP_NAME)) ?></div>
                <div class="inv-number mt-1">Invoice #<?= e($inv['invoice_number']) ?></div>
            </div>
        </div>
        <div class="col-auto text-end">
            <?php
                // .inv-status-badge's sizing/padding/uppercase is this
                // page's own bespoke treatment (defined above) — kept
                // as-is; only the color source changes, via the same
                // status-badge--X tokens used elsewhere (see
                // includes/functions.php's getStatusMeta()).
                $statusMeta  = getStatusMeta($inv['status']);
                $statusLabel = strtoupper($statusMeta['label']);
                if ($inv['status'] === 'partial' && (float)$inv['total'] > 0) {
                    $statusLabel = 'PARTIAL — ' . formatCurrency((float)$inv['amount_paid'], $inv['currency'])
                                 . ' OF ' . formatCurrency((float)$inv['total'], $inv['currency']);
                }
            ?>
            <span class="inv-status-badge status-badge-display status-badge--<?= e($statusMeta['class']) ?>">
                <?= e($statusLabel) ?>
            </span>
            <div class="text-muted small mt-2">
                Issued: <?= formatDate($inv['issue_date']) ?>
            </div>
            <div class="text-muted small">
                Due:
                <strong class="<?= (strtotime($inv['due_date']) < time()
                                    && !in_array($inv['status'], ['paid', 'cancelled', 'voided'], true))
                                   ? 'text-danger' : '' ?>">
                    <?= formatDate($inv['due_date']) ?>
                </strong>
            </div>
        </div>
    </div>

    <hr class="inv-divider mt-0">

    <div class="row mb-4">
        <div class="col-12 col-md-6 mb-3 mb-md-0">
            <div class="inv-section-label">From</div>
            <div class="inv-address">
                <strong><?= e(getSetting('business_name', APP_NAME)) ?></strong><br>
                <?php if (getSetting('business_address')): ?>
                    <?= e(getSetting('business_address')) ?><br>
                <?php endif; ?>
                <?php
                    $cityLine = trim(
                        getSetting('business_city') .
                        (getSetting('business_state') ? ', ' . getSetting('business_state') : '') .
                        (getSetting('business_zip') ? ' ' . getSetting('business_zip') : '')
                    );
                    if ($cityLine) echo e($cityLine) . '<br>';
                ?>
                <?php if (getSetting('business_country')): ?>
                    <?= e(getSetting('business_country')) ?><br>
                <?php endif; ?>
                <?php if (getSetting('business_email')): ?>
                    <?= e(getSetting('business_email')) ?><br>
                <?php endif; ?>
                <?php if (getSetting('business_phone')): ?>
                    <?= e(getSetting('business_phone')) ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-12 col-md-6">
            <div class="inv-section-label">Bill To</div>
            <div class="inv-address">
                <strong><?= e($inv['customer_name']) ?></strong><br>
                <?php if ($inv['customer_company']): ?>
                    <?= e($inv['customer_company']) ?><br>
                <?php endif; ?>
                <?= e($inv['customer_email']) ?><br>
                <?php if ($inv['customer_phone']): ?>
                    <?= e($inv['customer_phone']) ?><br>
                <?php endif; ?>
                <?php
                    $addrParts = array_filter([
                        $inv['customer_address'],
                        $inv['customer_city'],
                        $inv['customer_state'],
                        $inv['customer_zip'],
                        $inv['customer_country'],
                    ]);
                    if ($addrParts) echo e(implode(', ', $addrParts));
                ?>
            </div>
        </div>
    </div>

    <div class="table-responsive mb-0">
        <table class="table inv-table">
            <thead>
                <tr>
                    <th style="width:5%">#</th>
                    <th style="width:40%">Description</th>
                    <th style="width:10%">Unit</th>
                    <th style="width:10%">Qty</th>
                    <th style="width:15%">Unit Price</th>
                    <th style="width:8%">Discount</th>
                    <th style="width:12%" class="text-end">Amount</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($lineItems as $i => $item): ?>
                <tr>
                    <td class="text-muted"><?= $i + 1 ?></td>
                    <td>
                        <div class="fw-medium"><?= e($item['product_name'] ?? 'Item') ?></div>
                        <?php if (!empty($item['description'])): ?>
                            <div class="text-muted x-small"><?= e($item['description']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-muted small"><?= e($item['unit'] ?? 'pcs') ?></td>
                    <td><?= number_format((float)$item['quantity'], 2) ?></td>
                    <td><?= formatCurrency((float)$item['unit_price'], $inv['currency']) ?></td>
                    <td class="text-muted">
                        <?php $d = (float)($item['discount'] ?? 0); ?>
                        <?= $d > 0 ? '-' . formatCurrency($d, $inv['currency']) : '—' ?>
                    </td>
                    <td class="text-end fw-semibold"><?= formatCurrency((float)$item['total'], $inv['currency']) ?></td>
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
                        <td class="text-muted">Tax</td>
                        <td class="text-end"><?= formatCurrency((float)$inv['tax_amount'], $inv['currency']) ?></td>
                    </tr>
                    <?php if ((float)$inv['discount'] > 0): ?>
                    <tr class="inv-totals-row text-danger">
                        <td>Discount</td>
                        <td class="text-end">-<?= formatCurrency((float)$inv['discount'], $inv['currency']) ?></td>
                    </tr>
                    <?php endif; ?>
                    <tr class="inv-totals-row inv-total-final">
                        <td><strong>Total</strong></td>
                        <td class="text-end"><?= formatCurrency((float)$inv['total'], $inv['currency']) ?></td>
                    </tr>
                    <?php if ((float)$inv['balance_due'] < (float)$inv['total']): ?>
                    <tr class="inv-totals-row text-success">
                        <td>Amount Paid</td>
                        <td class="text-end">
                            <?= formatCurrency((float)$inv['total'] - (float)$inv['balance_due'], $inv['currency']) ?>
                        </td>
                    </tr>
                    <tr class="inv-totals-row fw-bold text-danger">
                        <td>Balance Due</td>
                        <td class="text-end"><?= formatCurrency((float)$inv['balance_due'], $inv['currency']) ?></td>
                    </tr>
                    <?php endif; ?>

                    <?php if ($inv['status'] === 'voided' && !empty($inv['void_reason'])): ?>
                    <tr class="inv-totals-row">
                        <td class="text-muted">Void Reason</td>
                        <td class="text-end text-muted"><?= e($inv['void_reason']) ?></td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <hr class="inv-divider">

    <div class="row g-4">
        <?php if (!empty($inv['notes'])): ?>
        <div class="col-12 col-md-6">
            <div class="inv-section-label">Notes</div>
            <div class="text-muted small" style="line-height:1.7;">
                <?= nl2br(e($inv['notes'])) ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($inv['internal_notes'])): ?>
        <div class="col-12 col-md-6">
            <div class="inv-section-label">Payment Terms</div>
            <div class="text-muted small" style="line-height:1.7;">
                <?= nl2br(e($inv['internal_notes'])) ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <div class="inv-footer">
        <?= e(getSetting('invoice_footer', 'Thank you for your business!')) ?>
        &nbsp;&middot;&nbsp;
        Generated by <?= e(getSetting('business_name', APP_NAME)) ?> v<?= APP_VERSION ?>
    </div>

  </div>
</div>

<!-- Email Invoice Modal -->
<div class="modal fade" id="emailModal" tabindex="-1"
     aria-labelledby="emailModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-4">
      <div class="modal-header border-0 pb-0 pt-4 px-4">
        <h5 class="modal-title fw-bold" id="emailModalLabel" style="font-size:16px;font-weight:500;">
          <i class="bi bi-envelope me-2 text-success"></i>Email Invoice
        </h5>
        <button type="button" class="btn-close"
                data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <form id="emailForm" novalidate>
        <div class="modal-body px-4 pt-3">
          <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
          <input type="hidden" name="invoice_id" value="<?= $invoiceId ?>">

          <div class="mb-3">
            <label class="form-label text-muted small fw-semibold text-uppercase ls-1">To</label>
            <input type="email"
                   name="to_email"
                   class="form-control rounded-3"
                   value="<?= e($inv['customer_email']) ?>"
                   required>
          </div>

          <div class="mb-3">
            <label class="form-label text-muted small fw-semibold text-uppercase ls-1">Subject</label>
            <input type="text"
                   name="subject"
                   class="form-control rounded-3"
                   value="Invoice #<?= e($inv['invoice_number']) ?> from <?= e(APP_NAME) ?>"
                   required>
          </div>

          <div class="mb-3">
            <label class="form-label text-muted small fw-semibold text-uppercase ls-1">Message</label>
            <textarea name="message"
                      class="form-control rounded-3"
                      rows="6"
                      required>Hi <?= e($inv['customer_name']) ?>,

Please find attached your invoice #<?= e($inv['invoice_number']) ?> for <?= formatCurrency((float)$inv['total'], $inv['currency']) ?>, due on <?= formatDate($inv['due_date']) ?>.

Please don't hesitate to reach out if you have any questions.

Thank you for your business!
<?= e($_SESSION['user_name'] ?? APP_NAME) ?></textarea>
          </div>

          <p class="text-muted small mb-0">
            <i class="bi bi-paperclip me-1"></i>
            Invoice PDF will be attached automatically.
          </p>
        </div>

        <div class="modal-footer border-0 px-4 pb-4 pt-2">
          <button type="button"
                  class="btn btn-light rounded-3 px-4"
                  data-bs-dismiss="modal">Cancel</button>
          <button type="submit"
                  id="sendEmailBtn"
                  class="btn btn-success rounded-3 px-4">
            <span id="sendBtnText">
              <i class="bi bi-send me-2"></i>Send Invoice
            </span>
            <span id="sendBtnSpinner" class="d-none">
              <span class="spinner-border spinner-border-sm me-2"
                    role="status" aria-hidden="true"></span>
              Sending…
            </span>
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
const APP_URL = '<?= APP_URL ?>';

function changeStatus(id, status) {
  if (status === 'voided') {
    Swal.fire({
      icon: 'warning',
      title: 'Void Invoice?',
      html: `<p class="text-muted small">This will void the invoice and exclude it from reports.</p>
             <input id="voidReason" class="swal2-input" placeholder="Reason (e.g. customer refund requested)">`,
      showCancelButton: true,
      confirmButtonColor: '#7c3aed',
      confirmButtonText: 'Yes, Void It',
      reverseButtons: true,
    }).then(result => {
      if (!result.isConfirmed) return;

      const reason = document.getElementById('voidReason').value;

      fetch(APP_URL + '/invoices/update_status.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: `invoiceid=${id}&status=${encodeURIComponent(status)}&void_reason=${encodeURIComponent(reason)}&csrftoken=<?= csrfToken() ?>`
      })
      .then(r => r.json())
      .then(res => {
        if (res.success) {
          Swal.fire({
            icon: 'success',
            title: 'Invoice Voided',
            text: res.message,
            timer: 1500,
            showConfirmButton: false,
            position: 'top-end',
            toast: true,
          }).then(() => location.reload());
        } else {
          Swal.fire({
            icon: 'error',
            title: 'Error',
            text: res.message,
            confirmButtonColor: '#7c3aed',
          });
        }
      });
    });
    return;
  }

  Swal.fire({
    icon: 'question',
    title: 'Change Status?',
    text: `Mark this invoice as ${status}?`,
    showCancelButton: true,
    confirmButtonColor: '#3730A3',
    confirmButtonText: 'Yes, update it',
    reverseButtons: true,
  }).then(result => {
    if (!result.isConfirmed) return;

    fetch(APP_URL + '/invoices/update_status.php', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: `invoiceid=${id}&status=${encodeURIComponent(status)}&csrftoken=<?= csrfToken() ?>`
    })
    .then(r => r.json())
    .then(res => {
      if (res.success) {
        Swal.fire({
          icon: 'success',
          title: 'Updated!',
          text: res.message,
          timer: 1500,
          showConfirmButton: false,
          position: 'top-end',
          toast: true,
        }).then(() => location.reload());
      } else {
        Swal.fire({
          icon: 'error',
          title: 'Error',
          text: res.message,
          confirmButtonColor: '#3730A3',
        });
      }
    });
  });
}

document.getElementById('emailForm').addEventListener('submit', async function(e) {
  e.preventDefault();

  document.getElementById('sendBtnText').classList.add('d-none');
  document.getElementById('sendBtnSpinner').classList.remove('d-none');
  document.getElementById('sendEmailBtn').disabled = true;

  try {
    const res = await fetch(APP_URL + '/invoices/send_email.php', {
      method: 'POST',
      body: new FormData(this),
    });
    const data = await res.json();

    if (data.success) {
      bootstrap.Modal.getInstance(document.getElementById('emailModal')).hide();

      Swal.fire({
        icon: 'success',
        title: 'Email Sent!',
        text: data.message,
        confirmButtonColor: '#3730A3',
      });

      if (data.status && data.status !== '<?= $inv['status'] ?>') {
        const badge = document.querySelector('.status-badge-display');
        if (badge) {
          // Class-based, not inline style — matches includes/functions.php's
          // getStatusMeta() class mapping so it themes correctly.
          const statusClass = { draft:'draft', sent:'sent', partial:'partial', overdue:'overdue', paid:'paid', cancelled:'draft', voided:'draft' }[data.status] || 'draft';
          badge.className = 'inv-status-badge status-badge-display status-badge--' + statusClass;
          badge.textContent = data.status.toUpperCase();
        }
      }
    } else {
      Swal.fire({
        icon: 'error',
        title: 'Send Failed',
        text: data.message,
        confirmButtonColor: '#3730A3',
      });
    }
  } catch (err) {
    Swal.fire({
      icon: 'error',
      title: 'Network Error',
      text: 'Could not reach the server. Please try again.',
      confirmButtonColor: '#3730A3',
    });
  } finally {
    document.getElementById('sendBtnText').classList.remove('d-none');
    document.getElementById('sendBtnSpinner').classList.add('d-none');
    document.getElementById('sendEmailBtn').disabled = false;
  }
});

document.getElementById('sendReminderBtn')?.addEventListener('click', function () {
  const btn = this;
  btn.disabled = true;

  const fd = new FormData();
  fd.append('csrf_token', '<?= csrfToken() ?>');
  fd.append('invoice_id', '<?= $inv['id'] ?>');

  fetch(APP_URL + '/invoices/send_reminder.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      btn.disabled = false;
      Swal.fire({
        icon: d.success ? 'success' : 'error',
        title: d.success ? 'Reminder Sent!' : 'Error',
        text: d.message,
        confirmButtonColor: '#01696f'
      });
    })
    .catch(() => {
      btn.disabled = false;
    });
});

function printInvoice() {
  const w = window.open(
    `<?= APP_URL ?>/invoices/pdf.php?id=<?= $invoiceId ?>&preview=1`,
    '_blank',
    'width=900,height=700'
  );
  if (!w) return; // popup blocked
  w.addEventListener('load', () => {
    w.focus();
    w.print();
  });
}

// --- Share button logic ---

const shareBtn = document.getElementById('shareInvoiceBtn');

// fallback share URL: current invoice view
const shareUrl   = "<?= APP_URL ?>/invoices/view.php?id=<?= $invoiceId ?>";
const shareTitle = "Invoice <?= e($inv['invoice_number']) ?>";
const shareText  = "Please review your invoice <?= e($inv['invoice_number']) ?>.";

shareBtn?.addEventListener('click', async () => {
  if (navigator.share) {
    try {
      await navigator.share({
        title: shareTitle,
        text: shareText,
        url: shareUrl,
      });
    } catch (err) {
      console.error('Share failed or was cancelled', err);
    }
  } else if (navigator.clipboard) {
    try {
      await navigator.clipboard.writeText(shareUrl);
      Swal.fire({
        icon: 'success',
        title: 'Link copied',
        text: 'Invoice link copied to clipboard.',
        timer: 2000,
        showConfirmButton: false,
        position: 'top-end',
        toast: true
      });
    } catch (err) {
      console.error('Could not copy link', err);
      Swal.fire({
        icon: 'error',
        title: 'Share not supported',
        text: 'Your browser does not support direct sharing.',
        confirmButtonColor: '#3730A3'
      });
    }
  } else {
    Swal.fire({
      icon: 'info',
      title: 'Share not supported',
      text: 'Please copy the address from your browser to share this invoice.',
      confirmButtonColor: '#3730A3'
    });
  }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>