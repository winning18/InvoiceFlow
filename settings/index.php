<?php
/**
 * InvoiceFlow - Settings Page
 * File: InvoiceFlow/settings/index.php
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();

$db = Database::getInstance();

// ── Load all settings into associative array ──────────────────
$rows = $db->query("SELECT `key`, `value` FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR);
function setting(string $key, string $default = ''): string {
    global $rows;
    return $rows[$key] ?? $default;
}

// ── Handle POST ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Security token invalid.'); redirect('/settings/index.php');
    }

    $action = $_POST['action'] ?? 'general';

    // ── Logo Upload ───────────────────────────────────────────
    if ($action === 'logo') {
        if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $file     = $_FILES['logo'];
            $allowed  = ['image/png','image/jpeg','image/gif','image/svg+xml','image/webp'];
            $maxSize  = 2 * 1024 * 1024; // 2MB

            if (!in_array($file['type'], $allowed)) {
                setFlash('danger', 'Invalid file type. Use PNG, JPG, GIF, SVG, or WebP.');
            } elseif ($file['size'] > $maxSize) {
                setFlash('danger', 'Logo must be under 2MB.');
            } else {
                $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
                $filename = 'logo_' . time() . '.' . $ext;
                $uploadDir= __DIR__ . '/../assets/uploads/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                $dest     = $uploadDir . $filename;

                if (move_uploaded_file($file['tmp_name'], $dest)) {
                    // Delete old logo
                    $oldLogo = setting('business_logo');
                    if ($oldLogo && file_exists(__DIR__ . '/../' . $oldLogo)) {
                        @unlink(__DIR__ . '/../' . $oldLogo);
                    }
                    $logoPath = 'assets/uploads/' . $filename;
                    $db->prepare("INSERT INTO settings (`key`,`value`) VALUES ('business_logo',:v)
                                  ON DUPLICATE KEY UPDATE `value`=:v2")
                       ->execute([':v'=>$logoPath,':v2'=>$logoPath]);
                    setFlash('success', 'Logo updated successfully.');
                } else {
                    setFlash('danger', 'Failed to upload logo. Check folder permissions.');
                }
            }
        } elseif (isset($_POST['remove_logo'])) {
            $oldLogo = setting('business_logo');
            if ($oldLogo && file_exists(__DIR__ . '/../' . $oldLogo)) {
                @unlink(__DIR__ . '/../' . $oldLogo);
            }
            $db->prepare("INSERT INTO settings (`key`,`value`) VALUES ('business_logo','')
                          ON DUPLICATE KEY UPDATE `value`=''")
               ->execute();
            setFlash('success', 'Logo removed.');
        }
        redirect('/settings/index.php');
    }

    // ── Save general/invoice settings ────────────────────────
    $fields = [
        'business_name','business_email','business_phone',
        'business_address','business_city','business_state',
        'business_zip','business_country','business_website',
        'invoice_prefix','default_tax_rate','default_currency',
        'default_due_days','invoice_notes','invoice_footer',
    ];

    $stmt = $db->prepare("INSERT INTO settings (`key`,`value`) VALUES (:k,:v)
                          ON DUPLICATE KEY UPDATE `value`=:v2");
    foreach ($fields as $field) {
        $val = trim($_POST[$field] ?? '');
        $stmt->execute([':k'=>$field, ':v'=>$val, ':v2'=>$val]);
    }
    setFlash('success', 'Settings saved successfully.');
    redirect('/settings/index.php');
}

$pageTitle = 'Settings';
require_once __DIR__ . '/../includes/header.php';

$currencies = ['USD'=>'USD — US Dollar','EUR'=>'EUR — Euro','GBP'=>'GBP — British Pound',
               'CAD'=>'CAD — Canadian Dollar','AUD'=>'AUD — Australian Dollar',
               'JPY'=>'JPY — Japanese Yen','CHF'=>'CHF — Swiss Franc',
               'SGD'=>'SGD — Singapore Dollar','MYR'=>'MYR — Malaysian Ringgit',
               'NGN'=>'NGN — Nigerian Naira','ZAR'=>'ZAR — South African Rand','OTHER'=>'Other'];
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h4 class="mb-0 fw-bold">Settings</h4>
    <p class="text-muted small mb-0">Manage your business profile and invoice defaults</p>
  </div>
</div>

<!-- Tab Nav -->
<ul class="nav nav-tabs mb-4 border-bottom" id="settingsTabs">
  <li class="nav-item">
    <a class="nav-link active fw-semibold" data-bs-toggle="tab" href="#tabBusiness">
      <i class="bi bi-building me-1"></i> Business
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link fw-semibold" data-bs-toggle="tab" href="#tabInvoice">
      <i class="bi bi-file-earmark-text me-1"></i> Invoice Defaults
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link fw-semibold" data-bs-toggle="tab" href="#tabLogo">
      <i class="bi bi-image me-1"></i> Logo
    </a>
  </li>
</ul>

<form method="POST" id="settingsForm">
  <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
  <input type="hidden" name="action" value="general">

  <div class="tab-content">

    <!-- ── Business Info Tab ──────────────────────────────── -->
    <div class="tab-pane fade show active" id="tabBusiness">
      <div class="row g-4">

        <div class="col-lg-8">
          <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-0 pt-3 pb-0">
              <h6 class="fw-bold mb-0"><i class="bi bi-building me-2 text-primary"></i>Business Information</h6>
            </div>
            <div class="card-body">
              <div class="row g-3">
                <div class="col-12">
                  <label class="form-label fw-semibold small">Business Name <span class="text-danger">*</span></label>
                  <input type="text" name="business_name" class="form-control"
                         value="<?= e(setting('business_name')) ?>" required>
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold small">Email Address</label>
                  <input type="email" name="business_email" class="form-control"
                         value="<?= e(setting('business_email')) ?>">
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold small">Phone Number</label>
                  <input type="text" name="business_phone" class="form-control"
                         value="<?= e(setting('business_phone')) ?>">
                </div>
                <div class="col-12">
                  <label class="form-label fw-semibold small">Street Address</label>
                  <input type="text" name="business_address" class="form-control"
                         value="<?= e(setting('business_address')) ?>">
                </div>
                <div class="col-md-4">
                  <label class="form-label fw-semibold small">City</label>
                  <input type="text" name="business_city" class="form-control"
                         value="<?= e(setting('business_city')) ?>">
                </div>
                <div class="col-md-4">
                  <label class="form-label fw-semibold small">State / Province</label>
                  <input type="text" name="business_state" class="form-control"
                         value="<?= e(setting('business_state')) ?>">
                </div>
                <div class="col-md-4">
                  <label class="form-label fw-semibold small">ZIP / Postal Code</label>
                  <input type="text" name="business_zip" class="form-control"
                         value="<?= e(setting('business_zip')) ?>">
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold small">Country</label>
                  <input type="text" name="business_country" class="form-control"
                         value="<?= e(setting('business_country')) ?>">
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold small">Website</label>
                  <input type="url" name="business_website" class="form-control"
                         placeholder="https://" value="<?= e(setting('business_website')) ?>">
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Preview Card -->
        <div class="col-lg-4">
          <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-0 pt-3 pb-0">
              <h6 class="fw-bold mb-0"><i class="bi bi-eye me-2 text-muted"></i>Invoice Header Preview</h6>
            </div>
            <div class="card-body">
              <div class="border rounded-3 p-3 bg-light" id="businessPreview" style="font-size:13px;">
                <?php $logo = setting('business_logo'); ?>
                <?php if ($logo): ?>
                <img src="<?= APP_URL . '/' . e($logo) ?>" alt="Logo"
                     style="max-height:50px;max-width:120px;object-fit:contain;margin-bottom:8px;">
                <?php endif; ?>
                <div class="fw-bold" id="previewName"><?= e(setting('business_name','My Business')) ?></div>
                <div class="text-muted small" id="previewAddress"><?= e(setting('business_address')) ?></div>
                <div class="text-muted small" id="previewCityState">
                  <?= e(trim(setting('business_city').', '.setting('business_state').' '.setting('business_zip'), ', ')) ?>
                </div>
                <div class="text-muted small" id="previewCountry"><?= e(setting('business_country')) ?></div>
                <div class="text-muted small mt-1" id="previewEmail"><?= e(setting('business_email')) ?></div>
                <div class="text-muted small" id="previewPhone"><?= e(setting('business_phone')) ?></div>
                <div class="text-muted small" id="previewWebsite"><?= e(setting('business_website')) ?></div>
              </div>
              <p class="text-muted x-small mt-2 mb-0">
                <i class="bi bi-info-circle me-1"></i>This appears on all your invoices.
              </p>
            </div>
          </div>
        </div>

      </div>
    </div>

    <!-- ── Invoice Defaults Tab ───────────────────────────── -->
    <div class="tab-pane fade" id="tabInvoice">
      <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
          <div class="card-header bg-white border-0 pt-3 pb-0">
            <h6 class="fw-bold mb-0"><i class="bi bi-sliders me-2 text-primary"></i>Invoice Defaults</h6>
          </div>
          <div class="card-body">
            <div class="row g-3">
              <div class="col-md-4">
                <label class="form-label fw-semibold small">Invoice Prefix</label>
                <input type="text" name="invoice_prefix" class="form-control"
                       value="<?= e(setting('invoice_prefix','INV')) ?>"
                       placeholder="INV" maxlength="10">
                <div class="form-text">e.g. INV → INV-202606-0001</div>
              </div>
              <div class="col-md-4">
                <label class="form-label fw-semibold small">Default Tax Rate (%)</label>
                <div class="input-group">
                  <input type="number" name="default_tax_rate" class="form-control"
                         value="<?= e(setting('default_tax_rate','10')) ?>"
                         step="0.01" min="0" max="100">
                  <span class="input-group-text">%</span>
                </div>
              </div>
              <div class="col-md-4">
                <label class="form-label fw-semibold small">Payment Due (days)</label>
                <input type="number" name="default_due_days" class="form-control"
                       value="<?= e(setting('default_due_days','30')) ?>"
                       min="1" max="365">
                <div class="form-text">Days after issue date</div>
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold small">Default Currency</label>
                <select name="default_currency" class="form-select">
                  <?php foreach ($currencies as $code => $label): ?>
                  <option value="<?= $code ?>" <?= setting('default_currency','USD') === $code ? 'selected' : '' ?>>
                    <?= $label ?>
                  </option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-12">
                <label class="form-label fw-semibold small">Default Invoice Notes</label>
                <textarea name="invoice_notes" class="form-control" rows="3"
                          placeholder="e.g. Thank you for your business."><?= e(setting('invoice_notes')) ?></textarea>
                <div class="form-text">Shown at the bottom of every new invoice.</div>
              </div>
              <div class="col-12">
                <label class="form-label fw-semibold small">Invoice Footer Text</label>
                <textarea name="invoice_footer" class="form-control" rows="2"
                          placeholder="e.g. Bank details, payment terms…"><?= e(setting('invoice_footer')) ?></textarea>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

  </div><!-- /.tab-content -->

  <!-- Save Button -->
  <div class="mt-4">
    <button type="submit" class="btn btn-primary px-5">
      <i class="bi bi-check-lg me-1"></i> Save Settings
    </button>
  </div>
</form>

<!-- ── Logo Tab (separate form, multipart) ────────────────── -->
<div class="tab-content mt-0" id="logoTabContent" style="display:none;"><!-- placeholder --></div>

<div id="tabLogoPanel" class="tab-pane-logo" style="display:none;">
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white border-0 pt-3 pb-0">
        <h6 class="fw-bold mb-0"><i class="bi bi-image me-2 text-primary"></i>Business Logo</h6>
      </div>
      <div class="card-body">

        <!-- Current logo -->
        <?php $logo = setting('business_logo'); ?>
        <div class="mb-3">
          <label class="form-label fw-semibold small">Current Logo</label>
          <div class="border rounded-3 p-3 bg-light text-center" style="min-height:80px;">
            <?php if ($logo): ?>
            <img src="<?= APP_URL . '/' . e($logo) ?>" alt="Business Logo"
                 style="max-height:80px;max-width:200px;object-fit:contain;">
            <?php else: ?>
            <span class="text-muted small">No logo uploaded</span>
            <?php endif; ?>
          </div>
        </div>

        <!-- Upload new -->
        <form method="POST" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
          <input type="hidden" name="action" value="logo">
          <div class="mb-3">
            <label class="form-label fw-semibold small">Upload New Logo</label>
            <input type="file" name="logo" class="form-control" accept="image/*" id="logoInput">
            <div class="form-text">PNG, JPG, SVG or WebP. Max 2MB. Recommended: 300×100px.</div>
          </div>
          <!-- Preview -->
          <div class="mb-3 d-none" id="logoPreviewWrap">
            <label class="form-label small text-muted">Preview</label>
            <div class="border rounded-3 p-3 bg-light text-center">
              <img id="logoPreviewImg" src="" alt="Preview"
                   style="max-height:80px;max-width:200px;object-fit:contain;">
            </div>
          </div>
          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">
              <i class="bi bi-upload me-1"></i> Upload Logo
            </button>
            <?php if ($logo): ?>
            <button type="submit" name="remove_logo" value="1"
                    class="btn btn-outline-danger"
                    onclick="return confirm('Remove logo?')">
              <i class="bi bi-trash3 me-1"></i> Remove
            </button>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
(function(){
  // ── Tab switching to show logo panel ──────────────────────
  const logoTab   = document.querySelector('[href="#tabLogo"]');
  const logoPanel = document.getElementById('tabLogoPanel');
  const mainForm  = document.getElementById('settingsForm');

  document.querySelectorAll('[data-bs-toggle="tab"]').forEach(tab => {
    tab.addEventListener('shown.bs.tab', function(e) {
      const target = e.target.getAttribute('href');
      if (target === '#tabLogo') {
        logoPanel.style.display = 'block';
        mainForm.querySelector('.tab-content').style.display = 'none';
        mainForm.querySelector('.mt-4').style.display = 'none';
      } else {
        logoPanel.style.display = 'none';
        mainForm.querySelector('.tab-content').style.display = 'block';
        mainForm.querySelector('.mt-4').style.display = 'block';
      }
    });
  });

  // ── Live business preview ─────────────────────────────────
  const map = {
    'business_name':    'previewName',
    'business_address': 'previewAddress',
    'business_email':   'previewEmail',
    'business_phone':   'previewPhone',
    'business_website': 'previewWebsite',
    'business_country': 'previewCountry',
  };
  Object.keys(map).forEach(name => {
    const input = document.querySelector(`[name="${name}"]`);
    const el    = document.getElementById(map[name]);
    if (input && el) {
      input.addEventListener('input', () => el.textContent = input.value);
    }
  });

  // Combined city/state/zip preview
  ['business_city','business_state','business_zip'].forEach(name => {
    const input = document.querySelector(`[name="${name}"]`);
    if (input) input.addEventListener('input', updateCityState);
  });
  function updateCityState() {
    const city  = document.querySelector('[name=business_city]')?.value  || '';
    const state = document.querySelector('[name=business_state]')?.value || '';
    const zip   = document.querySelector('[name=business_zip]')?.value   || '';
    const el    = document.getElementById('previewCityState');
    if (el) el.textContent = [city, state, zip].filter(Boolean).join(', ');
  }

  // ── Logo file preview ─────────────────────────────────────
  document.getElementById('logoInput')?.addEventListener('change', function(){
    const file = this.files[0];
    if (!file) return;
    const wrap = document.getElementById('logoPreviewWrap');
    const img  = document.getElementById('logoPreviewImg');
    const reader = new FileReader();
    reader.onload = e => { img.src = e.target.result; wrap.classList.remove('d-none'); };
    reader.readAsDataURL(file);
  });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
