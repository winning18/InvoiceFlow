<?php
/**
 * InvoiceFlow - Public Payment Page
 * File: InvoiceFlow/pay/index.php
 * No login required — accessed via unique token
 */
require_once __DIR__ . '/../config/app.php';

$payCfg   = require __DIR__ . '/../config/payment.php';
$db       = Database::getInstance();
$token    = trim($_GET['token'] ?? '');

function renderError($title, $msg, $type = 'danger') {
    return "<!DOCTYPE html><html><head><title>{$title}</title>
    <link rel='stylesheet' href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css'>
    </head><body class='bg-light d-flex align-items-center justify-content-center min-vh-100'>
    <div class='text-center p-5'>
    <div class='display-1 mb-3'>" . ($type==='success'?'✅':($type==='warning'?'⚠️':'❌')) . "</div>
    <h3>{$title}</h3><p class='text-muted'>{$msg}</p>
    </div></body></html>";
}

// ── Validate token ────────────────────────────────────────────
if (!$token) { header('Location: ' . APP_URL); exit; }

$stmt = $db->prepare("
    SELECT i.*,
           c.name        AS customer_name,
           c.email       AS customer_email,
           c.phone       AS customer_phone,
           c.address     AS customer_address
    FROM invoices i
    JOIN customers c ON c.id = i.customer_id
    WHERE i.payment_token = ? LIMIT 1
");
$stmt->execute([$token]);
$inv = $stmt->fetch();

if (!$inv) {
    http_response_code(404);
    die(renderError('Invalid Payment Link', 'This payment link is invalid or has expired.'));
}

$invAccountId         = (int) $inv['account_id'];
$inv['business_name'] = getSetting('business_name', APP_NAME, $invAccountId);
$inv['logo']          = getSetting('business_logo', '', $invAccountId);
$inv['biz_currency']  = getSetting('default_currency', $payCfg['default_currency'], $invAccountId);
$inv['biz_email']     = getSetting('business_email', '', $invAccountId);
$inv['biz_phone']     = getSetting('business_phone', '', $invAccountId);

if ($inv['status'] === 'paid') {
    die(renderError('Already Paid', 'This invoice has already been fully paid. Thank you!', 'success'));
}
if ($inv['status'] === 'cancelled') {
    die(renderError('Invoice Cancelled', 'This invoice has been cancelled and is no longer payable.', 'warning'));
}

// ── Load invoice items ────────────────────────────────────────
$items = $db->prepare("
    SELECT ii.*, COALESCE(p.name, ii.description) AS item_name
    FROM invoice_items ii
    LEFT JOIN products p ON p.id = ii.product_id
    WHERE ii.invoice_id = ?
    ORDER BY ii.id
");
$items->execute([$inv['id']]);
$lineItems = $items->fetchAll();

// ── Load previous online payments ─────────────────────────────
$prevPay = $db->prepare("
    SELECT * FROM online_payments
    WHERE invoice_id = ? AND status = 'success'
    ORDER BY paid_at DESC
");
$prevPay->execute([$inv['id']]);
$prevPayments = $prevPay->fetchAll();

$currency    = $inv['biz_currency'] ?: $payCfg['default_currency'];
$balanceDue  = (float)$inv['balance_due'];
$totalAmount = (float)$inv['total'];
$amountPaid  = (float)$inv['amount_paid'];
$minPartial  = round($balanceDue * ($payCfg['min_partial_percent'] / 100), 2);

// ── Generate unique Paystack reference ────────────────────────
$reference = 'INV-' . $inv['id'] . '-' . strtoupper(bin2hex(random_bytes(6)));

// ── Pre-insert pending payment record ────────────────────────
// (will be updated by webhook on success)
$callbackUrl = APP_URL . '/pay/verify.php?token=' . urlencode($token) . '&ref=' . $reference;

$fmt = fn($n) => number_format((float)$n, 2);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Pay Invoice <?= htmlspecialchars($inv['invoice_number']) ?></title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body { background: #f0f4f8; font-family: 'Segoe UI', sans-serif; }
    .pay-card { max-width: 560px; margin: 0 auto; border-radius: 16px; box-shadow: 0 8px 32px rgba(0,0,0,0.10); }
    .brand-bar { background: <?= htmlspecialchars($payCfg['payment_page_color']) ?>; border-radius: 16px 16px 0 0; padding: 20px 28px; }
    .amount-box { background: linear-gradient(135deg,#0d6efd11,#0d6efd22); border-radius: 12px; border: 2px solid #0d6efd33; }
    .partial-toggle { cursor: pointer; user-select: none; }
    .channel-badge { background: #f8f9fa; border: 1px solid #dee2e6; border-radius: 8px; padding: 6px 12px; font-size: 12px; display: inline-flex; align-items: center; gap: 6px; }
    .pay-btn { background: <?= htmlspecialchars($payCfg['payment_page_color']) ?>; border: none; border-radius: 10px; font-size: 17px; font-weight: 600; letter-spacing: 0.3px; transition: all .2s; }
    .pay-btn:hover { filter: brightness(1.1); transform: translateY(-1px); box-shadow: 0 6px 20px rgba(13,110,253,0.35); }
    .pay-btn:active { transform: translateY(0); }
    .secure-note { font-size: 11px; color: #6c757d; }
    .history-item { background: #f8f9fa; border-radius: 8px; padding: 10px 14px; margin-bottom: 6px; }
    @media (max-width: 576px) { .pay-card { margin: 0 12px; } }
  </style>
</head>
<body class="py-4 py-md-5">

<div class="pay-card card border-0 overflow-hidden">

  <!-- Brand Bar -->
  <div class="brand-bar text-white d-flex align-items-center gap-3">
    <?php if ($inv['logo']): ?>
    <img src="<?= APP_URL . '/' . htmlspecialchars($inv['logo']) ?>"
         alt="Logo" style="height:40px;border-radius:6px;background:#fff;padding:4px;">
    <?php else: ?>
    <div style="width:40px;height:40px;background:rgba(255,255,255,0.2);border-radius:8px;display:flex;align-items:center;justify-content:center;">
      <i class="bi bi-lightning-charge-fill fs-5"></i>
    </div>
    <?php endif; ?>
    <div>
      <div class="fw-bold fs-6"><?= htmlspecialchars($inv['business_name'] ?: 'InvoiceFlow') ?></div>
      <div style="font-size:12px;opacity:.85;">Secure Payment Portal</div>
    </div>
    <div class="ms-auto text-end">
      <div style="font-size:11px;opacity:.75;">Invoice</div>
      <div class="fw-bold"><?= htmlspecialchars($inv['invoice_number']) ?></div>
    </div>
  </div>

  <div class="card-body p-4">

    <!-- Invoice Summary -->
    <div class="amount-box p-3 mb-4 text-center">
      <div class="text-muted small mb-1">Amount Due</div>
      <div class="display-6 fw-bold text-primary"><?= $currency ?> <?= $fmt($balanceDue) ?></div>
      <?php if ($amountPaid > 0): ?>
      <div class="text-muted small mt-1">
        Total: <?= $currency ?> <?= $fmt($totalAmount) ?> &nbsp;·&nbsp;
        Paid: <?= $currency ?> <?= $fmt($amountPaid) ?>
      </div>
      <?php endif; ?>
      <div class="text-muted small mt-1">
        Due: <?= date('M d, Y', strtotime($inv['due_date'])) ?>
        <?php if (strtotime($inv['due_date']) < time() && $inv['status'] !== 'paid'): ?>
        <span class="badge bg-danger ms-1" style="font-size:10px;">Overdue</span>
        <?php endif; ?>
      </div>
    </div>

    <!-- Bill To -->
    <div class="mb-4">
      <div class="text-muted small fw-semibold mb-2 text-uppercase" style="letter-spacing:.5px;">Billed To</div>
      <div class="fw-semibold"><?= htmlspecialchars($inv['customer_name']) ?></div>
      <div class="text-muted small"><?= htmlspecialchars($inv['customer_email']) ?></div>
    </div>

    <!-- Line Items -->
    <div class="mb-4">
      <div class="text-muted small fw-semibold mb-2 text-uppercase" style="letter-spacing:.5px;">Invoice Items</div>
      <div class="table-responsive">
        <table class="table table-sm small mb-0">
          <thead class="table-light">
            <tr>
              <th>Item</th>
              <th class="text-end">Qty</th>
              <th class="text-end">Total</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($lineItems as $li): ?>
          <tr>
            <td><?= htmlspecialchars($li['item_name']) ?></td>
            <td class="text-end"><?= $li['quantity'] ?></td>
            <td class="text-end"><?= $fmt($li['total']) ?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
          <tfoot class="fw-semibold">
            <tr class="border-top">
              <td colspan="2">Balance Due</td>
              <td class="text-end text-primary"><?= $currency ?> <?= $fmt($balanceDue) ?></td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>

    <?php if ($payCfg['allow_partial']): ?>
    <!-- Full / Partial Toggle -->
    <div class="mb-4">
      <div class="text-muted small fw-semibold mb-2 text-uppercase" style="letter-spacing:.5px;">Payment Amount</div>
      <div class="d-flex gap-2 mb-3">
        <label class="partial-toggle flex-grow-1">
          <input type="radio" name="payType" value="full" class="d-none" checked>
          <div class="pay-type-btn text-center p-2 rounded-3 border border-2 border-primary bg-primary bg-opacity-10">
            <div class="fw-bold text-primary small">Full Payment</div>
            <div class="text-primary fw-bold"><?= $currency ?> <?= $fmt($balanceDue) ?></div>
          </div>
        </label>
        <label class="partial-toggle flex-grow-1">
          <input type="radio" name="payType" value="partial" class="d-none">
          <div class="pay-type-btn text-center p-2 rounded-3 border">
            <div class="fw-bold text-muted small">Partial Payment</div>
            <div class="text-muted small">Min <?= $currency ?> <?= $fmt($minPartial) ?></div>
          </div>
        </label>
      </div>
      <div id="partialInput" class="d-none">
        <label class="form-label small fw-semibold">Enter Amount (<?= $currency ?>)</label>
        <input type="number" id="partialAmount" class="form-control rounded-3"
               min="<?= $minPartial ?>" max="<?= $balanceDue ?>"
               step="0.01" placeholder="<?= $fmt($minPartial) ?>">
        <div class="form-text">Min: <?= $currency ?> <?= $fmt($minPartial) ?> &nbsp;·&nbsp; Max: <?= $currency ?> <?= $fmt($balanceDue) ?></div>
      </div>
    </div>
    <?php endif; ?>

    <!-- Accepted Payments -->
    <div class="mb-4">
      <div class="text-muted small fw-semibold mb-2 text-uppercase" style="letter-spacing:.5px;">Accepted Payments</div>
      <div class="d-flex flex-wrap gap-2">
        <span class="channel-badge"><i class="bi bi-credit-card text-primary"></i> Visa / Mastercard</span>
        <span class="channel-badge"><i class="bi bi-phone text-warning"></i> MTN MoMo</span>
        <span class="channel-badge"><i class="bi bi-phone text-danger"></i> Vodafone Cash</span>
        <span class="channel-badge"><i class="bi bi-phone text-primary"></i> AirtelTigo</span>
        <span class="channel-badge"><i class="bi bi-bank text-success"></i> Bank Transfer</span>
      </div>
    </div>

    <!-- Pay Button -->
    <button id="payBtn" class="btn pay-btn text-white w-100 py-3 mb-3">
      <i class="bi bi-shield-lock-fill me-2"></i>
      Pay <?= $currency ?> <span id="payAmountDisplay"><?= $fmt($balanceDue) ?></span> Securely
    </button>

    <div class="text-center secure-note mb-3">
      <i class="bi bi-lock-fill me-1 text-success"></i>
      Secured by Paystack · PCI-DSS Compliant · 256-bit SSL Encryption
    </div>

    <!-- Previous Payments -->
    <?php if (!empty($prevPayments)): ?>
    <div class="mt-4 pt-3 border-top">
      <div class="text-muted small fw-semibold mb-2 text-uppercase" style="letter-spacing:.5px;">Payment History</div>
      <?php foreach ($prevPayments as $pp): ?>
      <div class="history-item d-flex justify-content-between align-items-center">
        <div>
          <div class="small fw-semibold text-success">
            <i class="bi bi-check-circle-fill me-1"></i><?= ucfirst(str_replace('_',' ',$pp['channel'] ?? 'Online')) ?>
          </div>
          <div class="text-muted" style="font-size:11px;">
            Ref: <?= htmlspecialchars($pp['reference']) ?> · <?= date('M d, Y', strtotime($pp['paid_at'])) ?>
          </div>
        </div>
        <span class="fw-bold text-success small"><?= $currency ?> <?= $fmt($pp['amount']) ?></span>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

  </div><!-- /card-body -->
</div><!-- /pay-card -->

<div class="text-center mt-4 text-muted" style="font-size:11px;">
  Questions? Contact <?= htmlspecialchars($inv['biz_email'] ?: '') ?>
  <?php if ($inv['biz_phone']): ?>· <?= htmlspecialchars($inv['biz_phone']) ?><?php endif; ?>
</div>

<!-- Paystack JS -->
<script src="https://js.paystack.co/v1/inline.js"></script>
<script>
const BALANCE   = <?= $balanceDue ?>;
const MIN_PAY   = <?= $minPartial ?>;
const CURRENCY  = '<?= $currency ?>';
const REF       = '<?= $reference ?>';
const EMAIL     = '<?= htmlspecialchars(addslashes($inv['customer_email'])) ?>';
const PUB_KEY   = '<?= htmlspecialchars($payCfg['paystack_public_key']) ?>';
const VERIFY_URL= '<?= APP_URL ?>/pay/verify.php';
const TOKEN     = '<?= urlencode($token) ?>';
const INV_NUM   = '<?= htmlspecialchars(addslashes($inv['invoice_number'])) ?>';
const CUST_NAME = '<?= htmlspecialchars(addslashes($inv['customer_name'])) ?>';

let payAmount = BALANCE;
let payType   = 'full';

// Full/Partial toggle
document.querySelectorAll('input[name="payType"]').forEach(r => {
  r.addEventListener('change', () => {
    payType = r.value;
    const btns = document.querySelectorAll('.pay-type-btn');
    btns.forEach(b => b.classList.remove('border-primary','bg-primary','bg-opacity-10'));
    r.closest('label').querySelector('.pay-type-btn').classList.add('border-primary','bg-primary','bg-opacity-10');

    if (payType === 'partial') {
      document.getElementById('partialInput').classList.remove('d-none');
      const pv = parseFloat(document.getElementById('partialAmount').value) || MIN_PAY;
      payAmount = pv;
    } else {
      document.getElementById('partialInput').classList.add('d-none');
      payAmount = BALANCE;
    }
    updateBtn();
  });
});

document.getElementById('partialAmount')?.addEventListener('input', e => {
  payAmount = Math.min(Math.max(parseFloat(e.target.value)||MIN_PAY, MIN_PAY), BALANCE);
  updateBtn();
});

function updateBtn() {
  document.getElementById('payAmountDisplay').textContent = payAmount.toFixed(2);
}

// Launch Paystack
document.getElementById('payBtn').addEventListener('click', () => {
  // Validate partial
  if (payType === 'partial') {
    const v = parseFloat(document.getElementById('partialAmount').value);
    if (!v || v < MIN_PAY || v > BALANCE) {
      alert('Please enter a valid amount between ' + CURRENCY + ' ' + MIN_PAY.toFixed(2) + ' and ' + CURRENCY + ' ' + BALANCE.toFixed(2));
      return;
    }
    payAmount = v;
  }

  const amountKobo = Math.round(payAmount * 100); // Paystack uses smallest currency unit

  const handler = PaystackPop.setup({
    key:       PUB_KEY,
    email:     EMAIL,
    amount:    amountKobo,
    currency:  CURRENCY,
    ref:       REF,
    label:     CUST_NAME,
    metadata: {
      invoice_number: INV_NUM,
      pay_type:       payType,
      token:          TOKEN,
      custom_fields: [
        { display_name: 'Invoice Number', variable_name: 'invoice_number', value: INV_NUM },
        { display_name: 'Payment Type',   variable_name: 'pay_type',       value: payType }
      ]
    },
    onClose: function() {
      // User closed without paying — do nothing
    },
    callback: function(response) {
      // Redirect to verify with reference
      window.location.href = VERIFY_URL + '?token=' + TOKEN + '&reference=' + response.reference;
    }
  });
  handler.openIframe();
});
</script>
</body>
</html>
