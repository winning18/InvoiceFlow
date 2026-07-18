<?php
/**
 * InvoiceFlow - Guest Invoice Builder (create + edit)
 * File: InvoiceFlow/guest/create.php
 * No login required. Everything entered here is scoped to the
 * current guest session and is deleted when it expires (1 hour).
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/guest_session.php';

$guest = getGuestSession();
$db    = Database::getInstance();

// ── Are we editing an existing guest invoice? ──────────────────
$editingId  = (int) ($_GET['id'] ?? 0);
$editing    = null;
$editItems  = [];

if ($editingId > 0) {
    $stmt = $db->prepare("SELECT * FROM guest_invoices WHERE id = :id AND guest_session_id = :sid LIMIT 1");
    $stmt->execute([':id' => $editingId, ':sid' => $guest['id']]);
    $editing = $stmt->fetch();

    if (!$editing) {
        setFlash('danger', 'That guest invoice was not found (it may have expired).');
        redirect('/index.php');
    }

    $itemStmt = $db->prepare("SELECT * FROM guest_invoice_items WHERE guest_invoice_id = :id ORDER BY sort_order, id");
    $itemStmt->execute([':id' => $editingId]);
    $editItems = $itemStmt->fetchAll();
}

// ── Block new invoice creation past the per-session limit ──────
$limitReached = !$editing && guestInvoiceLimitReached((int) $guest['id']);

// ── Existing customers/products for this session (dropdowns) ───
$custStmt = $db->prepare("SELECT * FROM guest_customers WHERE guest_session_id = :sid ORDER BY name");
$custStmt->execute([':sid' => $guest['id']]);
$sessionCustomers = $custStmt->fetchAll();

$prodStmt = $db->prepare("SELECT * FROM guest_products WHERE guest_session_id = :sid ORDER BY name");
$prodStmt->execute([':sid' => $guest['id']]);
$sessionProducts = $prodStmt->fetchAll();

$pageTitle = $editing ? 'Edit Guest Invoice' : 'Create New Invoice';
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
.if-builder-card { background:#fff; border-radius:1rem; box-shadow:0 2px 16px rgba(0,0,0,.06); padding:1.5rem; }
.if-section-title { font-size:.7rem; font-weight:700; text-transform:uppercase; letter-spacing:.08em; color:#9ca3af; margin-bottom:.9rem; }
.if-line-row td { vertical-align: middle; padding: .5rem .4rem; }
.if-totals-box { background:#f8f9ff; border-radius:.75rem; padding:1.1rem 1.4rem; border:1px solid #e8eaf6; }
.if-grand-total { font-size:1.15rem; font-weight:800; color:var(--if-brand-1); border-top:2px solid #e8eaf6; padding-top:.6rem; margin-top:.4rem; }
.if-remove-row { color:#ef4444; background:none; border:none; cursor:pointer; padding:.25rem .4rem; border-radius:.4rem; }
.if-remove-row:hover { background:#fee2e2; }
.if-logo-drop { border:2px dashed #c7d2fe; border-radius:.75rem; padding:1rem; text-align:center; color:var(--if-brand-1); background:#f5f3ff; cursor:pointer; font-size:.85rem; }
.if-logo-drop:hover { background:#ede9fe; }
.if-logo-current { display:flex; align-items:center; gap:.75rem; margin-bottom:.75rem; }
.if-logo-current img { width:110px; height:56px; object-fit:contain; border:1px solid #e5e7eb; border-radius:.5rem; background:#fff; padding:.3rem; }
.if-logo-crop-wrap { display:none; margin-top:1rem; }
.if-logo-crop-frame {
  width:100%; max-width:260px; height:260px; margin:0 auto; position:relative;
  overflow:hidden; border-radius:.6rem; background:#f3f4f6; border:2px solid var(--if-brand-1);
  touch-action:none; cursor:grab;
}
.if-logo-crop-frame:active { cursor:grabbing; }
.if-logo-crop-frame img { position:absolute; user-select:none; pointer-events:none; top:0; left:0; }
.if-logo-zoom-row { display:flex; align-items:center; gap:.6rem; max-width:300px; margin:.75rem auto 0; }
</style>
</head>
<body class="if-public">
<?php require __DIR__ . '/../includes/public_nav.php'; ?>

<section class="container my-4">
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
      <h4 class="fw-bold mb-1"><?= e($pageTitle) ?></h4>
      <p class="text-muted small mb-0">No account needed. This invoice is saved to your temporary session only.</p>
    </div>
  </div>

  <?php if ($limitReached): ?>
  <div class="if-builder-card text-center py-5">
    <i class="bi bi-slash-circle fs-1 text-danger opacity-75 d-block mb-3"></i>
    <h5 class="fw-bold mb-2">Guest invoice limit reached</h5>
    <p class="text-muted mb-4">You've created <?= GUEST_INVOICE_LIMIT ?> invoices in this session — that's the limit for guests.<br>Subscribe for unlimited invoices.</p>
    <a href="<?= APP_URL ?>/pricing/index.php" class="btn if-btn-gradient px-4">View Pricing</a>
    <a href="<?= APP_URL ?>/index.php#recent-invoices" class="btn if-btn-outline px-4">See My Invoices</a>
  </div>
  <?php else: ?>

  <form id="guestInvoiceForm" novalidate>
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="invoice_id" value="<?= $editing ? (int)$editing['id'] : '' ?>">

    <div class="row g-4">
      <div class="col-12 col-xl-8">

        <!-- Business Info -->
        <div class="if-builder-card mb-4">
          <p class="if-section-title">Your Business Info</p>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label small fw-medium">Business Name</label>
              <input type="text" name="business_name" class="form-control" value="<?= e($guest['business_name'] ?? '') ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-medium">Business Email</label>
              <input type="email" name="business_email" class="form-control" value="<?= e($guest['business_email'] ?? '') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-medium">Business Phone</label>
              <div class="input-group">
                <span class="input-group-text" data-geo="dial" data-geo-group="biz">+__</span>
                <input type="tel" class="form-control" data-geo="phone" data-geo-group="biz" placeholder="20 123 4567">
                <input type="hidden" name="business_phone" data-geo="phone-hidden" data-geo-group="biz" value="<?= e($guest['business_phone'] ?? '') ?>">
              </div>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-medium">Business Address</label>
              <input type="text" name="business_address" class="form-control" value="<?= e($guest['business_address'] ?? '') ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-medium">Country</label>
              <select name="business_country" class="form-select" data-geo="country" data-geo-group="biz">
                <option value="">— Select country —</option>
                <?= renderCountrySelectOptions($guest['business_country'] ?? '') ?>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-medium">State / Province</label>
              <select class="form-select" data-geo="state-select" data-geo-group="biz" style="display:none"></select>
              <input type="text" name="business_state" class="form-control" data-geo="state-input" data-geo-group="biz" value="<?= e($guest['business_state'] ?? '') ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-medium">ZIP / Postal Code</label>
              <input type="text" name="business_zip" class="form-control" data-geo="zip" data-geo-group="biz" value="<?= e($guest['business_zip'] ?? '') ?>">
            </div>

            <div class="col-12">
              <label class="form-label small fw-medium d-block">Business Logo</label>
              <p class="text-muted small mb-2">Optional</p>

              <div id="currentLogoWrap" class="if-logo-current" style="<?= empty($guest['business_logo']) ? 'display:none;' : '' ?>">
                <img id="currentLogoImg" src="<?= !empty($guest['business_logo']) ? e(APP_URL . '/' . $guest['business_logo']) : '' ?>" alt="Current logo">
                <button type="button" class="btn btn-sm btn-outline-danger" id="removeLogoBtn">
                  <i class="bi bi-trash me-1"></i>Remove Logo
                </button>
              </div>

              <label class="if-logo-drop d-block mb-0" id="logoDropLabel">
                <i class="bi bi-cloud-arrow-up me-1"></i>
                <span id="logoDropText">Click to upload a logo (PNG or JPG, max 2MB)</span>
                <input type="file" id="logoFileInput" accept="image/png,image/jpeg,image/webp" class="d-none">
              </label>

              <div class="if-logo-crop-wrap" id="logoCropWrap">
                <div class="if-logo-crop-frame" id="logoCropFrame">
                  <img id="logoCropImg" src="" alt="">
                </div>
                <div class="if-logo-zoom-row">
                  <i class="bi bi-zoom-out text-muted small"></i>
                  <input type="range" id="logoZoomRange" min="1" max="3" step="0.01" value="1" class="form-range">
                  <i class="bi bi-zoom-in text-muted small"></i>
                </div>
                <div class="d-flex gap-2 justify-content-center mt-2">
                  <button type="button" class="btn btn-sm btn-light border" id="cancelCropBtn">Cancel</button>
                  <button type="button" class="btn btn-sm if-btn-gradient" id="useCropBtn">
                    <i class="bi bi-check-lg me-1"></i>Use This Logo
                  </button>
                </div>
              </div>

              <input type="hidden" name="logo_data" id="logoDataInput">
              <input type="hidden" name="remove_logo" id="removeLogoInput" value="0">
            </div>
          </div>
        </div>

        <!-- Bill To -->
        <div class="if-builder-card mb-4">
          <p class="if-section-title">Bill To</p>
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label small fw-medium">Customer <span class="text-danger">*</span></label>
              <select id="customerSelect" class="form-select">
                <option value="">— Choose a customer —</option>
                <?php foreach ($sessionCustomers as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= ($editing && $editing['guest_customer_id'] == $c['id']) ? 'selected' : '' ?>
                        data-name="<?= e($c['name']) ?>" data-email="<?= e($c['email'] ?? '') ?>"
                        data-phone="<?= e($c['phone'] ?? '') ?>" data-address="<?= e($c['address'] ?? '') ?>"
                        data-state="<?= e($c['state'] ?? '') ?>" data-zip="<?= e($c['zip'] ?? '') ?>" data-country="<?= e($c['country'] ?? '') ?>">
                  <?= e($c['name']) ?>
                </option>
                <?php endforeach; ?>
                <option value="new">+ Add New Customer</option>
              </select>
            </div>
            <div class="col-12" id="newCustomerFields" style="display:none;">
              <div class="row g-2 mt-1">
                <div class="col-md-6"><input type="text" id="nc_name" class="form-control" placeholder="Customer name"></div>
                <div class="col-md-6"><input type="email" id="nc_email" class="form-control" placeholder="Email"></div>
                <div class="col-md-6 mt-2">
                  <div class="input-group">
                    <span class="input-group-text" data-geo="dial" data-geo-group="nc">+__</span>
                    <input type="tel" id="nc_phone" class="form-control" data-geo="phone" data-geo-group="nc" placeholder="20 123 4567">
                    <input type="hidden" id="nc_phone_combined" data-geo="phone-hidden" data-geo-group="nc">
                  </div>
                </div>
                <div class="col-md-6 mt-2"><input type="text" id="nc_address" class="form-control" placeholder="Address"></div>
                <div class="col-md-4 mt-2">
                  <select id="nc_country" class="form-select" data-geo="country" data-geo-group="nc">
                    <option value="">— Country —</option>
                    <?= renderCountrySelectOptions() ?>
                  </select>
                </div>
                <div class="col-md-4 mt-2">
                  <select id="nc_state_select" class="form-select" data-geo="state-select" data-geo-group="nc" style="display:none"></select>
                  <input type="text" id="nc_state" class="form-control" data-geo="state-input" data-geo-group="nc" placeholder="State / Province">
                </div>
                <div class="col-md-4 mt-2">
                  <input type="text" id="nc_zip" class="form-control" data-geo="zip" data-geo-group="nc" placeholder="ZIP / Postal code">
                </div>
              </div>
            </div>
            <input type="hidden" name="customer_id" id="customer_id">
            <input type="hidden" name="customer_name" id="customer_name">
            <input type="hidden" name="customer_email" id="customer_email">
            <input type="hidden" name="customer_phone" id="customer_phone">
            <input type="hidden" name="customer_address" id="customer_address">
            <input type="hidden" name="customer_state" id="customer_state">
            <input type="hidden" name="customer_zip" id="customer_zip">
            <input type="hidden" name="customer_country" id="customer_country">
          </div>
        </div>

        <!-- Line Items -->
        <div class="if-builder-card mb-4">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <p class="if-section-title mb-0">Products / Services</p>
            <span class="badge bg-primary-subtle text-primary rounded-pill" id="itemCount">0 items</span>
          </div>
          <div class="table-responsive">
            <table class="table mb-2">
              <thead>
                <tr class="small text-muted text-uppercase">
                  <th style="width:32%">Product</th>
                  <th style="width:18%">Unit Price</th>
                  <th style="width:12%">Unit</th>
                  <th style="width:12%">Qty</th>
                  <th style="width:18%">Total</th>
                  <th style="width:8%"></th>
                </tr>
              </thead>
              <tbody id="lineItems"></tbody>
            </table>
          </div>
          <button type="button" class="btn w-100 py-2" style="border:2px dashed #c7d2fe;color:var(--if-brand-1);background:#f5f3ff;border-radius:.75rem;" onclick="addLineItem()">
            <i class="bi bi-plus-circle me-2"></i>Add Product / Service
          </button>
        </div>

        <!-- Meta -->
        <div class="if-builder-card">
          <div class="row g-3">
            <div class="col-md-3">
              <label class="form-label small fw-medium">Issue Date</label>
              <input type="date" name="issue_date" class="form-control" value="<?= e($editing['issue_date'] ?? date('Y-m-d')) ?>" required>
            </div>
            <div class="col-md-3">
              <label class="form-label small fw-medium">Due Date</label>
              <input type="date" name="due_date" class="form-control" value="<?= e($editing['due_date'] ?? date('Y-m-d', strtotime('+14 days'))) ?>" required>
            </div>
            <div class="col-md-3">
              <label class="form-label small fw-medium">Currency</label>
              <?php $guestCurrency = $editing['currency'] ?? 'USD'; ?>
              <select name="currency" class="form-select" onchange="recalcTotals()">
                <?php foreach (getCurrencyOptions() as $code => $label): ?>
                <option value="<?= e($code) ?>" <?= $guestCurrency === $code ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label small fw-medium">Tax Rate (%)</label>
              <input type="number" id="taxRate" name="tax_rate" class="form-control" value="<?= e($editing['tax_rate'] ?? '0') ?>" min="0" max="100" step="0.01" oninput="recalcTotals()">
            </div>
            <div class="col-12">
              <label class="form-label small fw-medium">Notes</label>
              <textarea name="notes" class="form-control" rows="3"><?= e($editing['notes'] ?? '') ?></textarea>
            </div>
          </div>
        </div>
      </div>

      <!-- Summary -->
      <div class="col-12 col-xl-4">
        <div class="if-builder-card sticky-xl-top" style="top:80px;">
          <p class="if-section-title">Summary</p>
          <div class="if-totals-box">
            <div class="d-flex justify-content-between small text-muted"><span>Subtotal</span><span id="disp_subtotal">$0.00</span></div>
            <div class="d-flex justify-content-between small text-muted mt-1"><span>Tax</span><span id="disp_tax">$0.00</span></div>
            <div class="d-flex justify-content-between if-grand-total"><span>Total</span><span id="disp_total">$0.00</span></div>
          </div>
          <input type="hidden" id="h_subtotal" name="subtotal" value="0">
          <input type="hidden" id="h_tax_amount" name="tax_amount" value="0">
          <input type="hidden" id="h_total" name="total" value="0">
          </select>
<br>
          <button type="button" id="saveBtn" class="btn if-btn-gradient w-100 py-2" onclick="saveGuestInvoice()">
            <i class="bi bi-floppy me-1"></i> <?= $editing ? 'Save Changes' : 'Save & Preview' ?>
          </button>
          <p class="text-muted text-center small mt-2 mb-0">Guest invoices don't include a payment link.</p>
        </div>
      </div>
    </div>
  </form>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/public_footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>
<?= renderGeoDataScript() ?>
<script src="<?= APP_URL ?>/assets/js/geo-fields.js"></script>
<script>
const APP_URL  = '<?= APP_URL ?>';
const PRODUCTS = <?= json_encode(array_column($sessionProducts, null, 'id')) ?>;
const EXISTING_ITEMS = <?= json_encode($editItems) ?>;
const CURRENCY_SYMBOLS = <?= json_encode(getCurrencySymbolMap()) ?>;
let rowIndex = 0;

function currentCurrencySymbol() {
  const code = document.querySelector('[name="currency"]')?.value || 'USD';
  return CURRENCY_SYMBOLS[code] || (code + ' ');
}

// ── Logo upload + crop ────────────────────────────────────────
(function () {
  const MAX_FILE_SIZE = 2 * 1024 * 1024; // 2MB
  const FRAME_W = 260, FRAME_H = 260;     // matches .if-logo-crop-frame CSS size (square)
  const OUTPUT_W = 520, OUTPUT_H = 520;   // 2x resolution for crisp PDF/preview rendering

  const fileInput   = document.getElementById('logoFileInput');
  const cropWrap    = document.getElementById('logoCropWrap');
  const cropFrame   = document.getElementById('logoCropFrame');
  const cropImg     = document.getElementById('logoCropImg');
  const zoomRange   = document.getElementById('logoZoomRange');
  const useCropBtn  = document.getElementById('useCropBtn');
  const cancelBtn   = document.getElementById('cancelCropBtn');
  const logoDataInput   = document.getElementById('logoDataInput');
  const removeLogoInput = document.getElementById('removeLogoInput');
  const currentLogoWrap = document.getElementById('currentLogoWrap');
  const removeLogoBtn   = document.getElementById('removeLogoBtn');
  const dropLabel  = document.getElementById('logoDropLabel');

  let naturalW = 0, naturalH = 0, baseScale = 1, curScale = 1, posX = 0, posY = 0;
  let dragging = false, dragStartX = 0, dragStartY = 0, startPosX = 0, startPosY = 0;

  function clampPosition() {
    const w = naturalW * curScale, h = naturalH * curScale;
    posX = Math.min(0, Math.max(posX, FRAME_W - w));
    posY = Math.min(0, Math.max(posY, FRAME_H - h));
  }

  function applyTransform() {
    clampPosition();
    cropImg.style.width  = (naturalW * curScale) + 'px';
    cropImg.style.height = (naturalH * curScale) + 'px';
    cropImg.style.transform = `translate(${posX}px, ${posY}px)`;
  }

  fileInput.addEventListener('change', function () {
    const file = this.files[0];
    if (!file) return;

    const allowed = ['image/png', 'image/jpeg', 'image/webp'];
    if (!allowed.includes(file.type)) {
      Swal.fire({ icon: 'error', title: 'Invalid File', text: 'Please choose a PNG, JPG or WebP image.' });
      this.value = '';
      return;
    }
    if (file.size > MAX_FILE_SIZE) {
      Swal.fire({ icon: 'error', title: 'File Too Large', text: 'Logo must be under 2MB.' });
      this.value = '';
      return;
    }

    const reader = new FileReader();
    reader.onload = e => {
      const img = new Image();
      img.onload = () => {
        naturalW = img.naturalWidth;
        naturalH = img.naturalHeight;
        baseScale = Math.max(FRAME_W / naturalW, FRAME_H / naturalH);
        curScale = baseScale;
        posX = (FRAME_W - naturalW * curScale) / 2;
        posY = (FRAME_H - naturalH * curScale) / 2;
        cropImg.src = e.target.result;
        zoomRange.value = 1;
        applyTransform();
        cropWrap.style.display = 'block';
      };
      img.src = e.target.result;
    };
    reader.readAsDataURL(file);
  });

  // Recentre on the frame's midpoint while zooming (predictable, no drift)
  zoomRange.addEventListener('input', function () {
    const prevW = naturalW * curScale, prevH = naturalH * curScale;
    const centerX = posX + prevW / 2, centerY = posY + prevH / 2;
    curScale = baseScale * parseFloat(this.value);
    const newW = naturalW * curScale, newH = naturalH * curScale;
    posX = centerX - newW / 2;
    posY = centerY - newH / 2;
    applyTransform();
  });

  function startDrag(x, y) {
    dragging = true;
    dragStartX = x; dragStartY = y;
    startPosX = posX; startPosY = posY;
  }
  function moveDrag(x, y) {
    if (!dragging) return;
    posX = startPosX + (x - dragStartX);
    posY = startPosY + (y - dragStartY);
    applyTransform();
  }
  function endDrag() { dragging = false; }

  cropFrame.addEventListener('pointerdown', e => { cropFrame.setPointerCapture(e.pointerId); startDrag(e.clientX, e.clientY); });
  cropFrame.addEventListener('pointermove', e => moveDrag(e.clientX, e.clientY));
  cropFrame.addEventListener('pointerup', endDrag);
  cropFrame.addEventListener('pointercancel', endDrag);

  useCropBtn.addEventListener('click', function () {
    const canvas = document.createElement('canvas');
    canvas.width = OUTPUT_W;
    canvas.height = OUTPUT_H;
    const ctx = canvas.getContext('2d');
    const outScale = OUTPUT_W / FRAME_W;
    ctx.drawImage(
      cropImg,
      0, 0, naturalW, naturalH,
      posX * outScale, posY * outScale, naturalW * curScale * outScale, naturalH * curScale * outScale
    );
    logoDataInput.value = canvas.toDataURL('image/png');
    removeLogoInput.value = '0';

    currentLogoWrap.style.display = 'flex';
    document.getElementById('currentLogoImg').src = canvas.toDataURL('image/png');
    cropWrap.style.display = 'none';
    fileInput.value = '';
    dropLabel.querySelector('#logoDropText').textContent = 'Change logo';
  });

  cancelBtn.addEventListener('click', function () {
    cropWrap.style.display = 'none';
    fileInput.value = '';
  });

  removeLogoBtn?.addEventListener('click', function () {
    currentLogoWrap.style.display = 'none';
    logoDataInput.value = '';
    removeLogoInput.value = '1';
    dropLabel.querySelector('#logoDropText').textContent = 'Click to upload a logo (PNG or JPG, max 2MB)';
  });
})();

document.getElementById('customerSelect')?.addEventListener('change', function () {
  const opt = this.options[this.selectedIndex];
  const newFields = document.getElementById('newCustomerFields');
  if (this.value === 'new') {
    newFields.style.display = 'block';
    document.getElementById('customer_id').value = '';
  } else if (this.value) {
    newFields.style.display = 'none';
    document.getElementById('customer_id').value = this.value;
    document.getElementById('customer_name').value = opt.dataset.name || '';
    document.getElementById('customer_email').value = opt.dataset.email || '';
    document.getElementById('customer_phone').value = opt.dataset.phone || '';
    document.getElementById('customer_address').value = opt.dataset.address || '';
    document.getElementById('customer_state').value = opt.dataset.state || '';
    document.getElementById('customer_zip').value = opt.dataset.zip || '';
    document.getElementById('customer_country').value = opt.dataset.country || '';
  } else {
    newFields.style.display = 'none';
  }
});

function addLineItem(productId = null, desc = '', price = 0, unit = 'pcs', qty = 1) {
  const idx = rowIndex++;
  const row = document.createElement('tr');
  row.className = 'if-line-row';
  row.id = `row-${idx}`;

  let options = '<option value="">— Select or add new —</option>';
  Object.values(PRODUCTS).forEach(p => {
    const sel = (productId && p.id == productId) ? 'selected' : '';
    options += `<option value="${p.id}" data-price="${p.price}" data-unit="${escHtml(p.unit)}" ${sel}>${escHtml(p.name)}</option>`;
  });
  options += '<option value="new">+ New product/service</option>';

  row.innerHTML = `
    <td>
      <select class="form-select form-select-sm item-product mb-1" onchange="onProductChange(${idx}, this)">${options}</select>
      <input type="text" class="form-control form-control-sm item-name" placeholder="Product/service name" value="${escHtml(desc)}" style="display:${productId ? 'none':'block'};">
    </td>
    <td><input type="number" class="form-control form-control-sm item-price" value="${parseFloat(price).toFixed(2)}" min="0" step="0.01" oninput="calcRow(${idx})"></td>
    <td><input type="text" class="form-control form-control-sm item-unit" value="${escHtml(unit)}"></td>
    <td><input type="number" class="form-control form-control-sm item-qty" value="${qty}" min="1" step="1" oninput="calcRow(${idx})"></td>
    <td><input type="text" class="form-control form-control-sm item-total fw-semibold" value="${(price*qty).toFixed(2)}" readonly style="background:#f9fafb;"></td>
    <td><button type="button" class="if-remove-row" onclick="removeRow(${idx})"><i class="bi bi-x-lg"></i></button></td>
  `;
  document.getElementById('lineItems').appendChild(row);
  calcRow(idx);
  updateItemCount();
}

function onProductChange(idx, select) {
  const row = document.getElementById(`row-${idx}`);
  const nameInput = row.querySelector('.item-name');
  if (select.value === 'new' || select.value === '') {
    nameInput.style.display = 'block';
    nameInput.value = '';
    if (select.value === '') return;
  } else {
    const opt = select.options[select.selectedIndex];
    nameInput.style.display = 'none';
    nameInput.value = opt.textContent;
    row.querySelector('.item-price').value = parseFloat(opt.dataset.price).toFixed(2);
    row.querySelector('.item-unit').value = opt.dataset.unit;
  }
  calcRow(idx);
}

function escHtml(str) {
  return String(str ?? '').replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

function calcRow(idx) {
  const row = document.getElementById(`row-${idx}`);
  const price = parseFloat(row.querySelector('.item-price').value || 0);
  const qty   = parseFloat(row.querySelector('.item-qty').value || 0);
  row.querySelector('.item-total').value = (price * qty).toFixed(2);
  recalcTotals();
}

function recalcTotals() {
  let subtotal = 0;
  document.querySelectorAll('.if-line-row').forEach(row => {
    subtotal += parseFloat(row.querySelector('.item-total').value || 0);
  });
  const taxRate = parseFloat(document.getElementById('taxRate')?.value || 0);
  const tax = subtotal * taxRate / 100;
  const total = subtotal + tax;

  const sym = currentCurrencySymbol();
  document.getElementById('disp_subtotal').textContent = sym + subtotal.toFixed(2);
  document.getElementById('disp_tax').textContent = sym + tax.toFixed(2);
  document.getElementById('disp_total').textContent = sym + total.toFixed(2);
  document.getElementById('h_subtotal').value = subtotal.toFixed(2);
  document.getElementById('h_tax_amount').value = tax.toFixed(2);
  document.getElementById('h_total').value = total.toFixed(2);
}

function removeRow(idx) {
  document.getElementById(`row-${idx}`)?.remove();
  recalcTotals();
  updateItemCount();
}

function updateItemCount() {
  const n = document.querySelectorAll('.if-line-row').length;
  document.getElementById('itemCount').textContent = n + ' item' + (n !== 1 ? 's' : '');
}

function saveGuestInvoice() {
  const custId = document.getElementById('customer_id')?.value;
  const custSelectVal = document.getElementById('customerSelect')?.value;
  if (!custSelectVal) {
    Swal.fire({ icon: 'warning', title: 'Choose a customer', text: 'Please select or add a customer.' });
    return;
  }
  if (custSelectVal === 'new') {
    document.getElementById('customer_name').value = document.getElementById('nc_name').value.trim();
    document.getElementById('customer_email').value = document.getElementById('nc_email').value.trim();
    document.getElementById('customer_phone').value = document.getElementById('nc_phone_combined').value.trim();
    document.getElementById('customer_address').value = document.getElementById('nc_address').value.trim();
    document.getElementById('customer_state').value = (document.getElementById('nc_state_select').value || document.getElementById('nc_state').value || '').trim();
    document.getElementById('customer_zip').value = document.getElementById('nc_zip').value.trim();
    document.getElementById('customer_country').value = document.getElementById('nc_country').value.trim();
    if (!document.getElementById('customer_name').value) {
      Swal.fire({ icon: 'warning', title: 'Customer name required' });
      return;
    }
  }
  if (document.querySelectorAll('.if-line-row').length === 0) {
    Swal.fire({ icon: 'warning', title: 'Add at least one product/service' });
    return;
  }

  const btn = document.getElementById('saveBtn');
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

  const formData = new FormData(document.getElementById('guestInvoiceForm'));
  document.querySelectorAll('.if-line-row').forEach((row, i) => {
    const select = row.querySelector('.item-product');
    formData.append(`items[${i}][product_id]`, (select.value && select.value !== 'new') ? select.value : '');
    formData.append(`items[${i}][name]`, row.querySelector('.item-name').value);
    formData.append(`items[${i}][price]`, row.querySelector('.item-price').value);
    formData.append(`items[${i}][unit]`, row.querySelector('.item-unit').value);
    formData.append(`items[${i}][qty]`, row.querySelector('.item-qty').value);
  });

  const invoiceId = document.querySelector('[name="invoice_id"]').value;
  const endpoint = invoiceId ? '/guest/update.php' : '/guest/save.php';

  fetch(APP_URL + endpoint, { method: 'POST', body: formData })
    .then(r => r.json())
    .then(res => {
      btn.disabled = false;
      btn.innerHTML = '<i class="bi bi-floppy me-1"></i> Save & Preview';
      if (res.success) {
        window.location.href = APP_URL + '/guest/view.php?id=' + res.invoice_id;
      } else {
        Swal.fire({ icon: 'error', title: 'Could Not Save', text: res.message || 'Something went wrong.' });
      }
    })
    .catch(() => {
      btn.disabled = false;
      btn.innerHTML = '<i class="bi bi-floppy me-1"></i> Save & Preview';
      Swal.fire({ icon: 'error', title: 'Network Error' });
    });
}

// Prefill from existing invoice (edit mode) or start with one empty row
if (EXISTING_ITEMS.length > 0) {
  EXISTING_ITEMS.forEach(it => addLineItem(it.guest_product_id, it.description, it.unit_price, it.unit, it.quantity));
  const sel = document.getElementById('customerSelect');
  if (sel && sel.value) sel.dispatchEvent(new Event('change'));
} else {
  addLineItem();
}
recalcTotals();
</script>
</body>
</html>
