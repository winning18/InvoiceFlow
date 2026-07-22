<?php
/**
 * InvoiceFlow - Edit Invoice
 * File: InvoiceFlow/invoices/edit.php
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();

$invoiceId = (int)($_GET['id'] ?? 0);
if ($invoiceId <= 0) { setFlash('danger', 'Invalid invoice.'); redirect('/invoices/index.php'); }

$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];
$stmt = $db->prepare("SELECT * FROM invoices WHERE id = :id AND account_id = :aid");
$stmt->execute([':id' => $invoiceId, ':aid' => $accountId]);
$inv  = $stmt->fetch();

if (!$inv) { setFlash('danger', 'Invoice not found.'); redirect('/invoices/index.php'); }

if (in_array($inv['status'], ['paid', 'cancelled'])) {
    setFlash('warning', "Invoice {$inv['invoice_number']} cannot be edited (status: {$inv['status']}).");
    redirect('/invoices/view.php?id=' . $invoiceId);
}

$itemStmt = $db->prepare("
    SELECT ii.*, p.name AS product_name
    FROM   invoice_items ii
    LEFT JOIN products p ON p.id = ii.product_id
    WHERE  ii.invoice_id = :id ORDER BY ii.id ASC
");
$itemStmt->execute([':id' => $invoiceId]);
$existingItems = $itemStmt->fetchAll();

$custStmt = $db->prepare("
    SELECT id, name, company, email, address, city, state, zip, country
    FROM customers WHERE account_id = :aid AND is_active = 1 ORDER BY name ASC
");
$custStmt->execute([':aid' => $accountId]);
$customers = $custStmt->fetchAll();

$prodStmt = $db->prepare("
    SELECT id, name, description, price, unit, tax_rate
    FROM products WHERE account_id = :aid AND is_active = 1 ORDER BY name ASC
");
$prodStmt->execute([':aid' => $accountId]);
$products = $prodStmt->fetchAll();

$pageTitle = 'Edit ' . $inv['invoice_number'];
require_once __DIR__ . '/../includes/header.php';
?>
<style>
.invoice-card { background:#fff; border-radius:1rem; box-shadow:0 2px 16px rgba(0,0,0,.07); }
.section-title { font-size:.7rem; font-weight:700; text-transform:uppercase; letter-spacing:.08em; color:#9ca3af; margin-bottom:.75rem; }
.line-item-row td { vertical-align:middle; padding:.5rem .4rem; }
.line-item-row .form-control { font-size:.85rem; padding:.35rem .6rem; border-radius:.5rem; }
.totals-box { background:#f8f9ff; border-radius:.75rem; padding:1.25rem 1.5rem; border:1px solid #e8eaf6; }
.totals-box .row { padding:.3rem 0; }
.totals-box .grand-total { font-size:1.2rem; font-weight:700; color:#3730A3; border-top:2px solid #e8eaf6; padding-top:.6rem; margin-top:.3rem; }
.btn-add-row { border:2px dashed #c7d2fe; color:#3730A3; background:#f5f3ff; border-radius:.75rem; font-size:.85rem; transition:all .2s; }
.btn-add-row:hover { background:#ede9fe; border-color:#3730A3; color:#4f46e5; }
.remove-row-btn { color:#ef4444; background:none; border:none; cursor:pointer; padding:.25rem .4rem; border-radius:.4rem; transition:background .15s; line-height:1; }
.remove-row-btn:hover { background:#fee2e2; }
#itemsTable thead th { font-size:.7rem; font-weight:700; text-transform:uppercase; letter-spacing:.06em; color:#9ca3af; border-bottom:2px solid #f3f4f6; padding:.5rem .4rem; white-space:nowrap; }
.product-search-input:focus { border-color:#3730A3; box-shadow:0 0 0 3px rgba(55, 48, 163,.15); }
</style>

<div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
    <div>
        <h5 class="fw-bold mb-0">Edit <?= e($inv['invoice_number']) ?></h5>
        <p class="text-muted small mb-0"><?= date('l, F j Y', strtotime($inv['issue_date'])) ?></p>
    </div>
    <a href="<?= APP_URL ?>/invoices/view.php?id=<?= $invoiceId ?>" class="btn btn-light rounded-3 border">
        <i class="bi bi-arrow-left me-1"></i> Back to Invoice
    </a>
</div>

<form id="invoiceForm" novalidate>
<input type="hidden" name="csrf_token"     value="<?= csrfToken() ?>">
<input type="hidden" name="invoice_id"     value="<?= $invoiceId ?>">
<input type="hidden" name="invoice_number" value="<?= e($inv['invoice_number']) ?>">

<div class="row g-4">
    <div class="col-12 col-xl-8">

        <!-- Invoice Meta -->
        <div class="invoice-card p-4 mb-4">
            <p class="section-title">Invoice Details</p>
            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <label class="form-label fw-medium small">Invoice Number</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-hash text-muted"></i></span>
                        <input type="text" class="form-control rounded-end-3 fw-semibold bg-light border-start-0"
                               value="<?= e($inv['invoice_number']) ?>" readonly>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label fw-medium small">Issue Date <span class="text-danger">*</span></label>
                    <input type="date" name="issue_date" class="form-control rounded-3"
                           value="<?= e($inv['issue_date']) ?>" required>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label fw-medium small">Due Date <span class="text-danger">*</span></label>
                    <input type="date" name="due_date" class="form-control rounded-3"
                           value="<?= e($inv['due_date']) ?>" required>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label fw-medium small">Status</label>
                    <select name="status" class="form-select rounded-3">
                        <?php foreach (['draft','sent','partial','overdue'] as $s): ?>
                        <option value="<?= $s ?>" <?= $inv['status']===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label fw-medium small">Currency</label>
                    <input type="text" class="form-control rounded-3" value="USD — US Dollar" disabled>
                </div>
            </div>
        </div>

        <!-- Customer -->
        <div class="invoice-card p-4 mb-4">
            <p class="section-title">Bill To</p>
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label fw-medium small">Customer <span class="text-danger">*</span></label>
                    <select name="customer_id" id="customer_id" class="form-select rounded-3" required>
                        <option value="">— Choose a customer —</option>
                        <?php foreach ($customers as $c): ?>
                        <option value="<?= $c['id'] ?>"
                            <?= $inv['customer_id']==$c['id']?'selected':'' ?>
                            data-name="<?= e($c['name']) ?>"
                            data-company="<?= e($c['company']??'') ?>"
                            data-email="<?= e($c['email']) ?>"
                            data-address="<?= e(implode(', ',array_filter([$c['address'],$c['city'],$c['state'],$c['zip'],$c['country']]))) ?>">
                            <?= e($c['name']) ?><?= $c['company'] ? ' — '.e($c['company']) : '' ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12" id="customerPreview" style="<?= $inv['customer_id']?'':'display:none;' ?>">
                    <div class="bg-light rounded-3 p-3">
                        <div class="fw-semibold"     id="prev_name"></div>
                        <div class="text-muted small" id="prev_company"></div>
                        <div class="text-muted small" id="prev_email"></div>
                        <div class="text-muted small" id="prev_address"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Line Items -->
        <div class="invoice-card p-4 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <p class="section-title mb-0">Line Items</p>
                <span class="badge bg-primary-subtle text-primary rounded-pill" id="itemCount">0 items</span>
            </div>
            <div class="table-responsive" style="overflow:visible;">
                <table class="table mb-2" id="itemsTable" style="overflow:visible;">
                    <thead><tr>
                        <th style="width:35%">Product / Description</th>
                        <th style="width:15%">Unit Price</th>
                        <th style="width:10%">Qty</th>
                        <th style="width:10%">Tax %</th>
                        <th style="width:15%">Amount</th>
                        <th style="width:5%"></th>
                    </tr></thead>
                    <tbody id="lineItems"></tbody>
                </table>
            </div>
            <button type="button" class="btn btn-add-row w-100 py-2 mt-1" onclick="addLineItem()">
                <i class="bi bi-plus-circle me-2"></i>Add Line Item
            </button>
        </div>

        <!-- Notes + Terms -->
        <div class="invoice-card p-4">
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <p class="section-title">Notes to Customer</p>
                    <textarea name="notes" class="form-control rounded-3" rows="4"><?= e($inv['notes']??'') ?></textarea>
                </div>
                <div class="col-12 col-md-6">
                    <p class="section-title">Payment Terms</p>
                    <textarea name="terms" class="form-control rounded-3" rows="4"><?= e($inv['terms']??'') ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <!-- RIGHT COLUMN -->
    <div class="col-12 col-xl-4">
        <div class="invoice-card p-4 mb-4 sticky-xl-top" style="top:80px;">
            <p class="section-title">Summary</p>
            <div class="totals-box">
                <div class="row align-items-center">
                    <div class="col text-muted small">Subtotal</div>
                    <div class="col-auto fw-medium" id="display_subtotal">$0.00</div>
                </div>
                <div class="row align-items-center mt-1">
                    <div class="col text-muted small">Tax</div>
                    <div class="col-auto fw-medium text-muted" id="display_tax">$0.00</div>
                </div>
                <div class="row align-items-center mt-2">
                    <div class="col text-muted small">Discount</div>
                    <div class="col-auto d-flex align-items-center gap-1">
                        <input type="number" name="discount_amount" id="discount_amount"
                               class="form-control form-control-sm rounded-3" style="width:80px;"
                               value="<?= number_format((float)($inv['discount_amount']??0),2) ?>"
                               min="0" step="0.01" oninput="recalcTotals()">
                        <select name="discount_type" id="discount_type"
                                class="form-select form-select-sm rounded-3" style="width:60px;"
                                onchange="recalcTotals()">
                            <option value="fixed">$</option>
                            <option value="percent">%</option>
                        </select>
                    </div>
                </div>
                <div class="row align-items-center mt-1">
                    <div class="col text-muted small">Discount Amount</div>
                    <div class="col-auto fw-medium text-danger" id="display_discount">-$0.00</div>
                </div>
                <div class="row grand-total mt-2">
                    <div class="col fw-bold">Total</div>
                    <div class="col-auto" id="display_total">$0.00</div>
                </div>
            </div>

            <input type="hidden" id="h_subtotal"      name="subtotal"      value="0">
            <input type="hidden" id="h_tax_amount"    name="tax_amount"    value="0">
            <input type="hidden" id="h_discount_calc" name="discount_calc" value="0">
            <input type="hidden" id="h_total"         name="total"         value="0">

            <button type="button" id="updateInvoiceBtn"
                    class="btn btn-primary w-100 rounded-3 mt-4 py-2"
                    onclick="updateInvoice()">
                <i class="bi bi-check-lg me-1"></i> Update Invoice
            </button>
            <a href="<?= APP_URL ?>/invoices/view.php?id=<?= $invoiceId ?>"
               class="btn btn-light border w-100 rounded-3 mt-2 py-2">Cancel</a>
        </div>
    </div>
</div>
</form>

<script>
const APP_URL      = '<?= APP_URL ?>';
const PRODUCTS     = <?= json_encode(array_column($products, null, 'id')) ?>;
const PRODUCT_LIST = Object.values(PRODUCTS);
const EXISTING     = <?= json_encode(array_values($existingItems)) ?>;
let rowIndex = 0;

/* ── HTML escape ────────────────────────────────────────── */
function escHtml(str) {
    return String(str ?? '')
        .replace(/&/g,'&amp;').replace(/"/g,'&quot;')
        .replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

/* ── Build a row and append it ──────────────────────────── */
function buildRow(idx, productName, productId, unitPrice, qty, taxRate, amount, desc) {
    const row = document.createElement('tr');
    row.className = 'line-item-row';
    row.id        = 'item-row-' + idx;
    row.innerHTML =
        '<td>' +
            '<div style="position:relative;margin-bottom:4px;">' +
                '<input type="text" class="form-control product-search-input"' +
                       ' id="psearch-' + idx + '"' +
                       ' value="' + escHtml(productName) + '"' +
                       ' placeholder="Search product..." autocomplete="off"' +
                       ' oninput="onProductSearch(this,' + idx + ')"' +
                       ' onfocus="onProductSearch(this,' + idx + ')">' +
                '<input type="hidden" name="items[' + idx + '][product_id]"' +
                       ' id="ppid-' + idx + '" value="' + (productId || '') + '">' +
            '</div>' +
            '<input type="text" class="form-control item-desc"' +
                   ' name="items[' + idx + '][description]"' +
                   ' value="' + escHtml(desc) + '"' +
                   ' placeholder="Description (optional)" style="font-size:.78rem;">' +
        '</td>' +
        '<td><input type="number" class="form-control item-price"' +
                   ' name="items[' + idx + '][unit_price]" id="price-' + idx + '"' +
                   ' value="' + parseFloat(unitPrice||0).toFixed(2) + '"' +
                   ' min="0" step="0.01" oninput="calcRow(' + idx + ')"></td>' +
        '<td><input type="number" class="form-control item-qty"' +
                   ' name="items[' + idx + '][quantity]" id="qty-' + idx + '"' +
                   ' value="' + parseFloat(qty||1).toFixed(2) + '"' +
                   ' min="1" step="1" oninput="calcRow(' + idx + ')"></td>' +
        '<td><input type="number" class="form-control item-tax"' +
                   ' name="items[' + idx + '][tax_rate]" id="tax-' + idx + '"' +
                   ' value="' + parseFloat(taxRate||0).toFixed(2) + '"' +
                   ' min="0" max="100" step="0.01" oninput="calcRow(' + idx + ')"></td>' +
        '<td><input type="text" class="form-control item-amount fw-semibold"' +
                   ' id="amount-' + idx + '" name="items[' + idx + '][amount]"' +
                   ' value="' + parseFloat(amount||0).toFixed(2) + '"' +
                   ' readonly style="background:#f9fafb;"></td>' +
        '<td><button type="button" class="remove-row-btn"' +
                    ' onclick="removeRow(' + idx + ')" title="Remove">' +
                '<i class="bi bi-x-lg"></i></button></td>';

    document.getElementById('lineItems').appendChild(row);
    updateItemCount();
    return row;
}

/* ── Add empty row ──────────────────────────────────────── */
function addLineItem() {
    const idx = rowIndex++;
    buildRow(idx, '', null, 0, 1, 0, 0, '');
}

/* ── Load existing items ────────────────────────────────── */
EXISTING.forEach(function(item) {
    const idx = rowIndex++;
    buildRow(
        idx,
        item.product_name || '',
        item.product_id,
        item.unit_price,
        item.quantity,
        item.tax_rate,
        item.amount,
        item.description || ''
    );
    // Trigger calc to populate amount correctly
    calcRow(idx);
});

// Trigger summary totals after loading
recalcTotals();

/* ── Customer Preview ───────────────────────────────────── */
function showCustomerPreview(sel) {
    const opt = sel.options[sel.selectedIndex];
    if (!sel.value) { document.getElementById('customerPreview').style.display='none'; return; }
    document.getElementById('prev_name').textContent    = opt.dataset.name    || '';
    document.getElementById('prev_company').textContent = opt.dataset.company || '';
    document.getElementById('prev_email').textContent   = opt.dataset.email   || '';
    document.getElementById('prev_address').textContent = opt.dataset.address || '';
    document.getElementById('customerPreview').style.display = 'block';
}
const custSel = document.getElementById('customer_id');
custSel.addEventListener('change', function() { showCustomerPreview(this); });
showCustomerPreview(custSel);

/* ── Product Search ─────────────────────────────────────── */
function onProductSearch(input, idx) {
    const q       = input.value.trim().toLowerCase();
    const matches = q.length === 0
        ? PRODUCT_LIST
        : PRODUCT_LIST.filter(function(p) {
            return p.name.toLowerCase().includes(q) ||
                   (p.description && p.description.toLowerCase().includes(q));
          });

    let drop = document.getElementById('global-pdrop');
    if (!drop) {
        drop = document.createElement('div');
        drop.id = 'global-pdrop';
        drop.style.cssText = 'position:fixed;z-index:99999;background:#fff;' +
            'border:1px solid #e5e7eb;border-radius:.5rem;' +
            'box-shadow:0 4px 16px rgba(0,0,0,.12);max-height:220px;overflow-y:auto;';
        document.body.appendChild(drop);
    }

    const rect = input.getBoundingClientRect();
    drop.style.top   = (rect.bottom + 4) + 'px';
    drop.style.left  = rect.left + 'px';
    drop.style.width = rect.width + 'px';

    if (matches.length === 0) {
        drop.innerHTML = '<div style="padding:10px 14px;color:#9ca3af;font-size:.85rem;">No products found</div>';
    } else {
        drop.innerHTML = matches.map(function(p) {
            return '<div onmousedown="selectProduct(' + idx + ',' + p.id + ')"' +
                        ' style="padding:9px 14px;cursor:pointer;border-bottom:1px solid #f3f4f6;' +
                                'display:flex;justify-content:space-between;align-items:center;font-size:.85rem;"' +
                        ' onmouseover="this.style.background=\'#f5f3ff\'"' +
                        ' onmouseout="this.style.background=\'#fff\'">' +
                    '<div>' +
                        '<div style="font-weight:600;color:#111827;">' + escHtml(p.name) + '</div>' +
                        (p.description ? '<div style="font-size:.75rem;color:#9ca3af;">' + escHtml(p.description) + '</div>' : '') +
                    '</div>' +
                    '<div style="text-align:right;white-space:nowrap;margin-left:12px;">' +
                        '<div style="font-weight:600;color:#3730A3;">$' + parseFloat(p.price).toFixed(2) + '</div>' +
                        '<div style="font-size:.72rem;color:#9ca3af;">' + escHtml(p.unit || 'pcs') + '</div>' +
                    '</div>' +
                '</div>';
        }).join('');
    }

    drop.style.display = 'block';

    setTimeout(function() {
        document.addEventListener('click', function handler(e) {
            if (!input.contains(e.target) && !drop.contains(e.target)) {
                drop.style.display = 'none';
                document.removeEventListener('click', handler);
            }
        });
    }, 0);
}

/* ── Select Product ─────────────────────────────────────── */
function selectProduct(idx, productId) {
    const p = PRODUCTS[productId];
    if (!p) return;
    document.getElementById('psearch-' + idx).value = p.name;
    document.getElementById('ppid-'    + idx).value = p.id;
    document.getElementById('price-'   + idx).value = parseFloat(p.price).toFixed(2);
    document.getElementById('tax-'     + idx).value = parseFloat(p.tax_rate).toFixed(2);
    const row  = document.getElementById('item-row-' + idx);
    const desc = row.querySelector('.item-desc');
    if (desc && !desc.value) desc.value = p.description || '';
    const drop = document.getElementById('global-pdrop');
    if (drop) drop.style.display = 'none';
    calcRow(idx);
}

/* ── Row Calculation ────────────────────────────────────── */
function calcRow(idx) {
    const priceEl  = document.getElementById('price-'  + idx);
    const qtyEl    = document.getElementById('qty-'    + idx);
    const taxEl    = document.getElementById('tax-'    + idx);
    const amountEl = document.getElementById('amount-' + idx);
    if (!priceEl || !qtyEl || !taxEl || !amountEl) return;
    const price = parseFloat(priceEl.value  || 0);
    const qty   = parseFloat(qtyEl.value    || 0);
    const tax   = parseFloat(taxEl.value    || 0);
    const base  = price * qty;
    amountEl.value = (base + base * tax / 100).toFixed(2);
    recalcTotals();
}

/* ── Recalculate Totals ─────────────────────────────────── */
function recalcTotals() {
    let subtotal = 0, taxTotal = 0;
    document.querySelectorAll('.line-item-row').forEach(function(row) {
        const idx   = row.id.replace('item-row-', '');
        const price = parseFloat(document.getElementById('price-' + idx)?.value || 0);
        const qty   = parseFloat(document.getElementById('qty-'   + idx)?.value || 0);
        const tax   = parseFloat(document.getElementById('tax-'   + idx)?.value || 0);
        const base  = price * qty;
        subtotal += base;
        taxTotal += base * tax / 100;
    });

    const discVal  = parseFloat(document.getElementById('discount_amount').value || 0);
    const discType = document.getElementById('discount_type').value;
    const discCalc = discType === 'percent'
        ? (subtotal + taxTotal) * discVal / 100
        : Math.min(discVal, subtotal + taxTotal);
    const grand = subtotal + taxTotal - discCalc;

    document.getElementById('display_subtotal').textContent = '$' + subtotal.toFixed(2);
    document.getElementById('display_tax').textContent      = '$' + taxTotal.toFixed(2);
    document.getElementById('display_discount').textContent = '-$' + discCalc.toFixed(2);
    document.getElementById('display_total').textContent    = '$' + grand.toFixed(2);
    document.getElementById('h_subtotal').value      = subtotal.toFixed(2);
    document.getElementById('h_tax_amount').value    = taxTotal.toFixed(2);
    document.getElementById('h_discount_calc').value = discCalc.toFixed(2);
    document.getElementById('h_total').value         = grand.toFixed(2);
}

/* ── Remove Row ─────────────────────────────────────────── */
function removeRow(idx) {
    const row = document.getElementById('item-row-' + idx);
    if (row) {
        row.style.opacity = '0';
        row.style.transition = 'opacity .2s';
        setTimeout(function() { row.remove(); recalcTotals(); updateItemCount(); }, 200);
    }
}

/* ── Item Count ─────────────────────────────────────────── */
function updateItemCount() {
    const n = document.querySelectorAll('.line-item-row').length;
    document.getElementById('itemCount').textContent = n + ' item' + (n !== 1 ? 's' : '');
}

/* ── Validate ───────────────────────────────────────────── */
function validateInvoice() {
    const custSel = document.getElementById('customer_id');
    if (!custSel.value) { custSel.classList.add('is-invalid'); return false; }
    custSel.classList.remove('is-invalid');

    const rows = document.querySelectorAll('.line-item-row');
    if (rows.length === 0) {
        Swal.fire({ icon:'warning', title:'No Line Items', text:'Please add at least one product.', confirmButtonColor:'#3730A3' });
        return false;
    }
    let empty = false;
    rows.forEach(function(row) {
        const idx = row.id.replace('item-row-', '');
        if (!document.getElementById('ppid-' + idx).value) empty = true;
    });
    if (empty) {
        Swal.fire({ icon:'warning', title:'Incomplete Items', text:'Please select a product for every line item.', confirmButtonColor:'#3730A3' });
        return false;
    }
    return true;
}

/* ── Update Invoice ─────────────────────────────────────── */
function updateInvoice() {
    if (!validateInvoice()) return;

    const btn = document.getElementById('updateInvoiceBtn');
    btn.disabled  = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

    fetch(APP_URL + '/invoices/update.php', {
        method: 'POST',
        body:   new FormData(document.getElementById('invoiceForm'))
    })
    .then(function(r) { return r.json(); })
    .then(function(res) {
        btn.disabled  = false;
        btn.innerHTML = '<i class="bi bi-check-lg me-1"></i> Update Invoice';
        if (res.success) {
            Swal.fire({
                icon:'success', title:'Invoice Updated!', text:res.message,
                confirmButtonColor:'#3730A3', confirmButtonText:'View Invoice'
            }).then(function() {
                window.location.href = APP_URL + '/invoices/view.php?id=' + res.invoice_id;
            });
        } else {
            Swal.fire({ icon:'error', title:'Update Failed', text:res.message||'Something went wrong.', confirmButtonColor:'#3730A3' });
        }
    })
    .catch(function() {
        btn.disabled  = false;
        btn.innerHTML = '<i class="bi bi-check-lg me-1"></i> Update Invoice';
        Swal.fire({ icon:'error', title:'Network Error', text:'Could not reach the server.', confirmButtonColor:'#3730A3' });
    });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>