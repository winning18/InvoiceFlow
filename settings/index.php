<?php
/**
 * InvoiceFlow - Settings Page
 * File: InvoiceFlow/settings/index.php
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();

$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];

// ── Load all settings into associative array ──────────────────
$settingsStmt = $db->prepare("SELECT `key`, `value` FROM settings WHERE account_id = :aid");
$settingsStmt->execute([':aid' => $accountId]);
$rows = $settingsStmt->fetchAll(PDO::FETCH_KEY_PAIR);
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
            $file    = $_FILES['logo'];
            $maxSize = 2 * 1024 * 1024; // 2MB

            // Validated by real decoded image content, not the client-supplied
            // Content-Type header or filename extension (both attacker-controlled).
            // SVG is intentionally not accepted — it's XML and can embed
            // <script>, and unlike raster formats can't be content-verified
            // this way, so a spoofed SVG upload would enable stored XSS.
            $ext = validateUploadedImage($file, $maxSize, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP]);

            if ($ext === null) {
                setFlash('danger', 'Invalid image. Use a genuine PNG, JPG, GIF, or WebP file under 2MB.');
            } else {
                $filename  = 'logo_' . time() . $ext;
                $uploadDir = __DIR__ . '/../assets/uploads/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                $dest      = $uploadDir . $filename;

                if (move_uploaded_file($file['tmp_name'], $dest)) {
                    // Delete old logo
                    $oldLogo = setting('business_logo');
                    if ($oldLogo && file_exists(__DIR__ . '/../' . $oldLogo)) {
                        @unlink(__DIR__ . '/../' . $oldLogo);
                    }
                    $logoPath = 'assets/uploads/' . $filename;
                    $db->prepare("INSERT INTO settings (account_id, `key`,`value`) VALUES (:aid,'business_logo',:v)
                                  ON DUPLICATE KEY UPDATE `value`=:v2")
                       ->execute([':aid'=>$accountId, ':v'=>$logoPath,':v2'=>$logoPath]);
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
            $db->prepare("INSERT INTO settings (account_id, `key`,`value`) VALUES (:aid,'business_logo','')
                          ON DUPLICATE KEY UPDATE `value`=''")
               ->execute([':aid' => $accountId]);
            setFlash('success', 'Logo removed.');
        }
        redirect('/settings/index.php');
    }

    // ── Cancel subscription ─────────────────────────────────
    if ($action === 'cancel_subscription') {
        if (($_SESSION['user_role'] ?? '') !== 'admin') {
            setFlash('danger', 'Only admins can manage the subscription.');
            redirect('/settings/index.php');
        }
        $db->prepare("UPDATE accounts SET subscription_status = 'cancelled' WHERE id = :aid")
           ->execute([':aid' => $accountId]);
        setFlash('success', 'Your subscription has been cancelled. You\'ll keep access until your current billing period ends.');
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

    $stmt = $db->prepare("INSERT INTO settings (account_id, `key`,`value`) VALUES (:aid,:k,:v)
                          ON DUPLICATE KEY UPDATE `value`=:v2");
    foreach ($fields as $field) {
        $val = trim($_POST[$field] ?? '');
        $stmt->execute([':aid'=>$accountId, ':k'=>$field, ':v'=>$val, ':v2'=>$val]);
    }
    setFlash('success', 'Settings saved successfully.');
    redirect('/settings/index.php');
}

$pageTitle = 'Settings';
require_once __DIR__ . '/../includes/header.php';

$currencies = getCurrencyOptions();

// ── Subscription info (admin tab) ───────────────────────────
$account  = null;
$planLabel = null;
$planTier  = null;
$invoiceUsage = null;
$seatUsage    = null;
if (($_SESSION['user_role'] ?? '') === 'admin') {
    $acctStmt = $db->prepare("SELECT plan_slug, subscription_status, subscription_expires_at FROM accounts WHERE id = :aid");
    $acctStmt->execute([':aid' => $accountId]);
    $account = $acctStmt->fetch();

    if ($account && $account['plan_slug']) {
        $planTier = getPlanTier($account['plan_slug']);
        if ($planTier) {
            $planLabel = $planTier['plan_label'] . ' — ' . $planTier['label'];
            if (isset($planTier['invoice_limit'])) {
                $invoiceUsage = ['used' => getInvoiceCountForCurrentTerm($accountId), 'limit' => $planTier['invoice_limit']];
            }
            if (isset($planTier['staff_seats'])) {
                $seatUsage = ['used' => getStaffSeatCount($accountId), 'limit' => $planTier['staff_seats']];
            }
        }
    }
}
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
  <?php if (($_SESSION['user_role'] ?? '') === 'admin'): ?>
  <li class="nav-item">
    <a class="nav-link fw-semibold" data-bs-toggle="tab" href="#tabSubscription">
      <i class="bi bi-credit-card me-1"></i> Subscription
    </a>
  </li>
  <?php endif; ?>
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
                  <div class="input-group">
                    <span class="input-group-text" data-geo="dial" data-geo-group="biz">+__</span>
                    <input type="tel" class="form-control" data-geo="phone" data-geo-group="biz" placeholder="20 123 4567">
                  </div>
                  <input type="hidden" name="business_phone" data-geo="phone-hidden" data-geo-group="biz"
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
                  <select class="form-select" data-geo="state-select" data-geo-group="biz" style="display:none"></select>
                  <input type="text" name="business_state" class="form-control" data-geo="state-input" data-geo-group="biz"
                         value="<?= e(setting('business_state')) ?>">
                </div>
                <div class="col-md-4">
                  <label class="form-label fw-semibold small">ZIP / Postal Code</label>
                  <input type="text" name="business_zip" class="form-control" data-geo="zip" data-geo-group="biz"
                         value="<?= e(setting('business_zip')) ?>">
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold small">Country</label>
                  <select name="business_country" class="form-select" data-geo="country" data-geo-group="biz">
                    <?= renderCountrySelectOptions(setting('business_country')) ?>
                  </select>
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
                <span class="logo-plate mb-2">
                    <img src="<?= APP_URL . '/' . e($logo) ?>" alt="Logo"
                         style="max-height:50px;max-width:120px;object-fit:contain;">
                </span>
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
                         value="<?= e(setting('default_tax_rate','0')) ?>"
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
            <span class="logo-plate">
                <img src="<?= APP_URL . '/' . e($logo) ?>" alt="Business Logo"
                     style="max-height:80px;max-width:200px;object-fit:contain;">
            </span>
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

<?php if (($_SESSION['user_role'] ?? '') === 'admin' && $account): ?>
<div id="tabSubscriptionPanel" style="display:none;">
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white border-0 pt-3 pb-0">
        <h6 class="fw-bold mb-0"><i class="bi bi-credit-card me-2 text-primary"></i>Subscription</h6>
      </div>
      <div class="card-body">
        <div class="row g-3 mb-3">
          <div class="col-6">
            <div class="text-muted small">Plan</div>
            <div class="fw-semibold"><?= e($planLabel ?? 'No active plan') ?></div>
          </div>
          <div class="col-6">
            <div class="text-muted small">Status</div>
            <div>
              <?php
                $statusBadge = [
                    'active'    => 'bg-success bg-opacity-10 text-success',
                    'trialing'  => 'bg-info bg-opacity-10 text-info',
                    'past_due'  => 'bg-warning bg-opacity-10 text-warning',
                    'cancelled' => 'bg-secondary bg-opacity-10 text-secondary',
                    'expired'   => 'bg-danger bg-opacity-10 text-danger',
                ][$account['subscription_status']] ?? 'bg-light text-muted';
              ?>
              <span class="badge rounded-pill <?= $statusBadge ?>"><?= e(ucfirst(str_replace('_',' ', $account['subscription_status']))) ?></span>
            </div>
          </div>
          <?php if ($account['subscription_expires_at']): ?>
          <div class="col-12">
            <div class="text-muted small">
              <?= $account['subscription_status'] === 'cancelled' ? 'Access ends' : 'Renews / expires' ?>
            </div>
            <div class="fw-semibold"><?= date('F j, Y', strtotime($account['subscription_expires_at'])) ?></div>
          </div>
          <?php endif; ?>
        </div>

        <?php if ($invoiceUsage || $seatUsage): ?>
        <div class="row g-3 mb-3">
          <?php if ($invoiceUsage): ?>
          <div class="col-12">
            <div class="d-flex justify-content-between small mb-1">
              <span class="text-muted">Invoices this term</span>
              <span class="fw-semibold"><?= number_format($invoiceUsage['used']) ?> / <?= number_format($invoiceUsage['limit']) ?></span>
            </div>
            <div class="progress" style="height:6px;">
              <div class="progress-bar <?= $invoiceUsage['used'] >= $invoiceUsage['limit'] ? 'bg-danger' : 'bg-primary' ?>"
                   style="width: <?= min(100, round($invoiceUsage['used'] / max(1,$invoiceUsage['limit']) * 100)) ?>%"></div>
            </div>
          </div>
          <?php endif; ?>
          <?php if ($seatUsage): ?>
          <div class="col-12">
            <div class="d-flex justify-content-between small mb-1">
              <span class="text-muted">User seats</span>
              <span class="fw-semibold"><?= number_format($seatUsage['used']) ?> / <?= number_format($seatUsage['limit']) ?></span>
            </div>
            <div class="progress" style="height:6px;">
              <div class="progress-bar <?= $seatUsage['used'] >= $seatUsage['limit'] ? 'bg-danger' : 'bg-primary' ?>"
                   style="width: <?= min(100, round($seatUsage['used'] / max(1,$seatUsage['limit']) * 100)) ?>%"></div>
            </div>
          </div>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($account['subscription_status'] === 'cancelled'): ?>
        <div class="alert alert-secondary small">
          <i class="bi bi-info-circle me-1"></i>
          Your subscription is cancelled<?= $account['subscription_expires_at'] ? ' and access will end on ' . date('F j, Y', strtotime($account['subscription_expires_at'])) : '' ?>.
        </div>
        <?php endif; ?>

        <div class="d-flex gap-2 flex-wrap">
          <a href="<?= APP_URL ?>/settings/upgrade.php" class="btn btn-primary">
            <i class="bi bi-arrow-up-circle me-1"></i> Upgrade / Change Plan
          </a>
          <?php if ($account['subscription_status'] !== 'cancelled'): ?>
          <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancelSubscriptionModal">
            <i class="bi bi-x-circle me-1"></i> Cancel Plan
          </button>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Cancel Subscription Modal -->
<div class="modal fade" id="cancelSubscriptionModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <h6 class="modal-title fw-bold text-danger"><i class="bi bi-exclamation-triangle-fill me-2"></i>Cancel Subscription</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST">
        <div class="modal-body">
          <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
          <input type="hidden" name="action" value="cancel_subscription">
          <p class="small mb-0">
            You'll keep full access to <?= e($planLabel ?? 'your plan') ?> until
            <?= $account['subscription_expires_at'] ? date('F j, Y', strtotime($account['subscription_expires_at'])) : 'the end of your current billing period' ?>.
            After that, your account will no longer be billed and access will be restricted until you resubscribe.
          </p>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Keep My Plan</button>
          <button type="submit" class="btn btn-danger btn-sm">
            <i class="bi bi-x-circle me-1"></i> Yes, Cancel My Plan
          </button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<?= renderGeoDataScript() ?>
<script src="<?= APP_URL ?>/assets/js/geo-fields.js"></script>
<script>
(function(){
  // ── Tab switching to show logo / subscription panels ──────
  const logoPanel = document.getElementById('tabLogoPanel');
  const subPanel  = document.getElementById('tabSubscriptionPanel');
  const mainForm  = document.getElementById('settingsForm');

  document.querySelectorAll('[data-bs-toggle="tab"]').forEach(tab => {
    tab.addEventListener('shown.bs.tab', function(e) {
      const target = e.target.getAttribute('href');
      logoPanel.style.display = (target === '#tabLogo') ? 'block' : 'none';
      if (subPanel) subPanel.style.display = (target === '#tabSubscription') ? 'block' : 'none';
      const showMain = (target !== '#tabLogo' && target !== '#tabSubscription');
      mainForm.querySelector('.tab-content').style.display = showMain ? 'block' : 'none';
      mainForm.querySelector('.mt-4').style.display = showMain ? 'block' : 'none';
    });
  });

  // ── Live business preview ─────────────────────────────────
  // Delegated on the form (not bound to specific elements at load time)
  // because geo-fields.js swaps the state select/input's `name` attribute
  // and rebuilds the country/state markup after this script runs.
  const map = {
    'business_name':    'previewName',
    'business_address': 'previewAddress',
    'business_email':   'previewEmail',
    'business_website': 'previewWebsite',
    'business_country': 'previewCountry',
  };
  function updateCityState() {
    const city  = document.querySelector('[name=business_city]')?.value  || '';
    const state = document.querySelector('[data-geo-group=biz][data-geo=state-select]')?.value
               || document.querySelector('[data-geo-group=biz][data-geo=state-input]')?.value || '';
    const zip   = document.querySelector('[name=business_zip]')?.value   || '';
    const el    = document.getElementById('previewCityState');
    if (el) el.textContent = [city, state, zip].filter(Boolean).join(', ');
  }
  function updatePhonePreview() {
    const hidden = document.querySelector('[data-geo-group=biz][data-geo=phone-hidden]');
    const el     = document.getElementById('previewPhone');
    if (hidden && el) el.textContent = hidden.value;
  }
  mainForm.addEventListener('input', handlePreviewEvent);
  mainForm.addEventListener('change', handlePreviewEvent);
  function handlePreviewEvent(e) {
    const t = e.target;
    if (t.name && map[t.name]) {
      const el = document.getElementById(map[t.name]);
      if (el) el.textContent = t.value;
    }
    if (t.name === 'business_city' || t.name === 'business_zip' || t.dataset.geo === 'state-select' || t.dataset.geo === 'state-input') {
      updateCityState();
    }
    if (t.dataset.geo === 'phone' || t.dataset.geo === 'country') {
      updatePhonePreview();
    }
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
