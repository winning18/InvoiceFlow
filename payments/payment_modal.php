<?php
/**
 * InvoiceFlow - Payment Modal + History Partial
 * File: InvoiceFlow/payments/payment_modal.php
 *
 * Include this at the bottom of invoices/view.php
 * Requires: $inv (invoice row), $db, csrfToken(), formatCurrency()
 */

// Fetch payment history for this invoice
$payStmt = $db->prepare("
    SELECT p.*, u.name AS recorded_by_name
    FROM payments p
    LEFT JOIN users u ON u.id = p.recorded_by
    WHERE p.invoice_id = :id AND p.account_id = :aid
    ORDER BY p.payment_date DESC, p.id DESC
");
$payStmt->execute([':id' => $inv['id'], ':aid' => (int) $_SESSION['account_id']]);
$paymentHistory = $payStmt->fetchAll();

$methodLabels = [
    'cash'=>'Cash','bank_transfer'=>'Bank Transfer','credit_card'=>'Credit Card',
    'paypal'=>'PayPal','cheque'=>'Cheque','crypto'=>'Crypto','other'=>'Other',
];
$methodIcons = [
    'cash'=>'bi-cash','bank_transfer'=>'bi-bank','credit_card'=>'bi-credit-card',
    'paypal'=>'bi-paypal','cheque'=>'bi-journal-check','crypto'=>'bi-currency-bitcoin','other'=>'bi-three-dots',
];
?>

 
    <!-- PAYMENT HISTORY CARD (embed this in view.php sidebar/body)-->
      
<div class="card border-0 shadow-sm mb-4" id="paymentsCard">
  <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center pt-3 pb-2">
    <h6 class="fw-bold mb-0"><i class="bi bi-cash-stack me-2 text-success"></i>Payment History</h6>
    <?php if (!in_array($inv['status'], ['paid','cancelled'])): ?>
    <button class="btn btn-success btn-sm px-3" data-bs-toggle="modal" data-bs-target="#recordPaymentModal">
      <i class="bi bi-plus-lg me-1"></i> Record Payment
    </button>
    <?php endif; ?>
  </div>

  <!-- Balance summary strip -->
  <div class="px-3 pb-2">
    <div class="row g-2 text-center">
      <div class="col-4">
        <div class="bg-light rounded-2 py-2">
          <div class="small text-muted">Invoice Total</div>
          <div class="fw-bold"><?= formatCurrency($inv['total']) ?></div>
        </div>
      </div>
      <div class="col-4">
        <div class="bg-success bg-opacity-10 rounded-2 py-2">
          <div class="small text-muted">Amount Paid</div>
          <div class="fw-bold text-success" id="amountPaidDisplay"><?= formatCurrency($inv['amount_paid']) ?></div>
        </div>
      </div>
      <div class="col-4">
        <div class="bg-warning bg-opacity-10 rounded-2 py-2">
          <div class="small text-muted">Balance Due</div>
          <div class="fw-bold text-warning" id="balanceDueDisplay"><?= formatCurrency($inv['balance_due']) ?></div>
        </div>
      </div>
    </div>
  </div>

  <!-- Payment rows -->
  <div class="card-body p-0" id="paymentHistoryBody">
    <?php if (!$paymentHistory): ?>
    <div class="text-center text-muted py-4 small" id="noPaymentsMsg">
      <i class="bi bi-inbox d-block fs-4 mb-1"></i>No payments recorded yet.
    </div>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th class="ps-3">Date</th>
            <th>Method</th>
            <th>Reference</th>
            <th class="text-end">Amount</th>
            <th class="text-end pe-3"></th>
          </tr>
        </thead>
        <tbody id="paymentTableBody">
          <?php foreach ($paymentHistory as $p): ?>
          <tr id="payrow-<?= $p['id'] ?>">
            <td class="ps-3 text-nowrap small"><?= date('M d, Y', strtotime($p['payment_date'])) ?></td>
            <td>
              <span class="badge rounded-pill bg-light text-dark border small">
                <i class="bi <?= $methodIcons[$p['method']] ?? 'bi-three-dots' ?> me-1"></i>
                <?= $methodLabels[$p['method']] ?? $p['method'] ?>
              </span>
            </td>
            <td class="small text-muted"><?= $p['reference'] ? e($p['reference']) : '—' ?></td>
            <td class="text-end fw-semibold text-success small"><?= formatCurrency($p['amount']) ?></td>
            <td class="text-end pe-3">
              <button class="btn btn-link btn-sm text-danger p-0 delete-payment-btn"
                      data-id="<?= $p['id'] ?>"
                      data-amount="<?= formatCurrency($p['amount']) ?>"
                      title="Delete payment">
                <i class="bi bi-trash3"></i>
              </button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- ============================================================
     RECORD PAYMENT MODAL
     ============================================================ -->
<div class="modal fade" id="recordPaymentModal" tabindex="-1" aria-labelledby="recordPaymentModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold" id="recordPaymentModalLabel">
          <i class="bi bi-cash-stack me-2 text-success"></i>Record Payment
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="recordPaymentForm">
          <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
          <input type="hidden" name="invoice_id" value="<?= $inv['id'] ?>">

          <div class="mb-3">
            <label class="form-label fw-semibold small">Amount <span class="text-danger">*</span></label>
            <div class="input-group">
              <span class="input-group-text">$</span>
              <input type="number" name="amount" id="paymentAmount"
                     class="form-control" step="0.01" min="0.01"
                     max="<?= $inv['balance_due'] ?>"
                     placeholder="0.00" required>
            </div>
            <div class="form-text">Balance due: <strong id="modalBalanceDue"><?= formatCurrency($inv['balance_due']) ?></strong>
              <a href="#" id="payFullBtn" class="ms-2 small">Pay full amount</a>
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label fw-semibold small">Payment Date <span class="text-danger">*</span></label>
            <input type="date" name="payment_date" class="form-control"
                   value="<?= date('Y-m-d') ?>" required>
          </div>

          <div class="mb-3">
            <label class="form-label fw-semibold small">Payment Method <span class="text-danger">*</span></label>
            <select name="method" class="form-select" required>
              <?php foreach ($methodLabels as $k => $v): ?>
              <option value="<?= $k ?>" <?= $k === 'bank_transfer' ? 'selected' : '' ?>><?= $v ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label fw-semibold small">Reference / Transaction ID</label>
            <input type="text" name="reference" class="form-control"
                   placeholder="e.g. TXN-12345">
          </div>

          <div class="mb-1">
            <label class="form-label fw-semibold small">Notes</label>
            <textarea name="notes" class="form-control" rows="2"
                      placeholder="Optional notes…"></textarea>
          </div>
        </form>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-success px-4" id="submitPaymentBtn">
          <span class="spinner-border spinner-border-sm d-none me-1" id="paymentSpinner"></span>
          Record Payment
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Payment JS -->
<script>
(function () {
  const csrf     = <?= json_encode(csrfToken()) ?>;
  const invoiceId= <?= $inv['id'] ?>;
  const baseUrl  = <?= json_encode(APP_URL) ?>;

  const methodLabels = <?= json_encode($methodLabels) ?>;
  const methodIcons  = <?= json_encode($methodIcons) ?>;

  function currency(v) {
    return '$' + parseFloat(v).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
  }

  // Pay full amount shortcut
  document.getElementById('payFullBtn').addEventListener('click', function(e){
    e.preventDefault();
    const bal = <?= (float)$inv['balance_due'] ?>;
    document.getElementById('paymentAmount').value = bal.toFixed(2);
  });

  // ── Submit payment ─────────────────────────────────────────
  document.getElementById('submitPaymentBtn').addEventListener('click', function () {
    const form    = document.getElementById('recordPaymentForm');
    const spinner = document.getElementById('paymentSpinner');
    const btn     = this;

    if (!form.checkValidity()) { form.reportValidity(); return; }

    const fd = new FormData(form);
    btn.disabled = true;
    spinner.classList.remove('d-none');

    fetch(baseUrl + '/payments/record.php', { method: 'POST', body: fd })
      .then(r => r.json())
      .then(d => {
        btn.disabled = false;
        spinner.classList.add('d-none');

        if (!d.success) {
          Swal.fire({ icon:'error', title:'Error', text: d.message, confirmButtonColor:'#01696f' });
          return;
        }

        // Close modal + reset form
        bootstrap.Modal.getInstance(document.getElementById('recordPaymentModal')).hide();
        form.reset();
        form.querySelector('[name=payment_date]').value = new Date().toISOString().split('T')[0];

        // Update balance displays
        document.getElementById('amountPaidDisplay').textContent = currency(d.amount_paid);
        document.getElementById('balanceDueDisplay').textContent = currency(d.balance_due);
        document.getElementById('modalBalanceDue').textContent   = currency(d.balance_due);
        document.querySelector('[name=amount]').max               = d.balance_due;

        // Update status badge if present on page
        const badge = document.getElementById('invoiceStatusBadge');
        if (badge) {
          const statusMap = {
            paid:'success', partial:'info', sent:'primary',
            draft:'secondary', overdue:'danger', cancelled:'dark'
          };
          badge.className = 'badge rounded-pill bg-' + (statusMap[d.new_status]||'secondary');
          badge.textContent = d.new_status.charAt(0).toUpperCase() + d.new_status.slice(1);
        }

        // Hide "Record Payment" button if fully paid
        if (d.new_status === 'paid') {
          document.querySelector('[data-bs-target="#recordPaymentModal"]')?.remove();
        }

        // Reload page to refresh payment history
        window.location.reload();
      })
      .catch(() => {
        btn.disabled = false;
        spinner.classList.add('d-none');
        Swal.fire({ icon:'error', title:'Error', text:'Something went wrong.' });
      });
  });

  // ── Delete payment ─────────────────────────────────────────
  document.querySelectorAll('.delete-payment-btn').forEach(btn => {
    btn.addEventListener('click', function () {
      const paymentId = this.dataset.id;
      const amount    = this.dataset.amount;

      Swal.fire({
        title: 'Delete Payment?',
        text: `Remove payment of ${amount}? Invoice balances will be recalculated.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc3545',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Yes, delete it',
      }).then(result => {
        if (!result.isConfirmed) return;

        const fd = new FormData();
        fd.append('csrf_token', csrf);
        fd.append('payment_id', paymentId);

        fetch(baseUrl + '/payments/delete.php', { method: 'POST', body: fd })
          .then(r => r.json())
          .then(d => {
            if (!d.success) {
              Swal.fire({ icon:'error', title:'Error', text: d.message });
              return;
            }
            window.location.reload();
          });
      });
    });
  });
})();
</script>
