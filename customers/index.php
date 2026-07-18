<?php
/**
 * InvoiceFlow - Customers Module
 * File: InvoiceFlow/customers/index.php
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();

$pageTitle = 'Customers';
$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];

// ── Pagination + Search ───────────────────────────────────────
$search    = trim($_GET['search']   ?? '');
$filter    = trim($_GET['filter']   ?? 'all'); // all | active | inactive
$page      = max(1, (int)($_GET['page'] ?? 1));
$limit     = ROWS_PER_PAGE;
$offset    = ($page - 1) * $limit;

// Build WHERE
$where  = "WHERE c.account_id = :account_id";
$params = [':account_id' => $accountId];

if ($search !== '') {
    $where .= " AND (
        c.name    LIKE :s1 OR
        c.email   LIKE :s2 OR
        c.phone   LIKE :s3 OR
        c.company LIKE :s4 OR
        c.city    LIKE :s5
    )";
    $s = '%' . $search . '%';
    $params += [':s1'=>$s,':s2'=>$s,':s3'=>$s,':s4'=>$s,':s5'=>$s];
}
if ($filter === 'active') {
    $where .= " AND c.is_active = 1";
} elseif ($filter === 'inactive') {
    $where .= " AND c.is_active = 0";
}

// Total count
$countStmt = $db->prepare("SELECT COUNT(*) FROM customers c $where");
$countStmt->execute($params);
$totalRows  = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $limit));
$page       = min($page, $totalPages);

// Fetch customers + invoice count + total spent
$params[':limit']  = $limit;
$params[':offset'] = $offset;

$stmt = $db->prepare("
    SELECT
        c.*,
        COUNT(DISTINCT i.id)        AS invoice_count,
        COALESCE(SUM(i.total), 0)   AS total_spent,
        MAX(i.created_at)           AS last_invoice_date
    FROM customers c
    LEFT JOIN invoices i ON i.customer_id = c.id
    $where
    GROUP BY c.id
    ORDER BY c.created_at DESC
    LIMIT :limit OFFSET :offset
");
$stmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
foreach ($params as $k => $v) {
    if (!in_array($k, [':limit',':offset'])) $stmt->bindValue($k, $v);
}
$stmt->execute();
$customers = $stmt->fetchAll();

// KPI counts
$kpiStmt = $db->prepare("
    SELECT
        COUNT(*)                          AS total,
        SUM(is_active = 1)                AS active,
        SUM(is_active = 0)                AS inactive,
        COALESCE(SUM(
            (SELECT COALESCE(SUM(total),0)
             FROM invoices WHERE customer_id = customers.id
               AND account_id = :account_id2
               AND status = 'paid')
        ),0)                              AS total_revenue
    FROM customers
    WHERE account_id = :account_id
");
$kpiStmt->execute([':account_id' => $accountId, ':account_id2' => $accountId]);
$kpi = $kpiStmt->fetch();

require_once __DIR__ . '/../includes/header.php';
?>

<!-- ── KPI STRIP ─────────────────────────────────────────── -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 text-center py-3">
            <div class="fs-3 fw-bold text-primary">
                <?= number_format((int)$kpi['total']) ?>
            </div>
            <div class="text-muted small">Total Customers</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 text-center py-3">
            <div class="fs-3 fw-bold text-success">
                <?= number_format((int)$kpi['active']) ?>
            </div>
            <div class="text-muted small">Active</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 text-center py-3">
            <div class="fs-3 fw-bold text-secondary">
                <?= number_format((int)$kpi['inactive']) ?>
            </div>
            <div class="text-muted small">Inactive</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 text-center py-3">
            <div class="fs-3 fw-bold text-warning">
                <?= formatCurrency((float)$kpi['total_revenue']) ?>
            </div>
            <div class="text-muted small">Total Revenue</div>
        </div>
    </div>
</div>

<!-- ── PAGE HEADER ───────────────────────────────────────── -->
<div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
    <div>
        <h5 class="fw-bold mb-0">Customers</h5>
        <p class="text-muted small mb-0">
            <?= number_format($totalRows) ?>
            customer<?= $totalRows !== 1 ? 's' : '' ?> found
        </p>
    </div>
    <button class="btn btn-primary rounded-3"
            data-bs-toggle="modal"
            data-bs-target="#customerModal"
            onclick="openAddModal()">
        <i class="bi bi-person-plus-fill me-1"></i> Add Customer
    </button>
</div>

<!-- ── SEARCH + FILTER ───────────────────────────────────── -->
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-3">
        <form method="GET" class="row g-2 align-items-center">
            <div class="col-12 col-md-6 col-lg-5">
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0">
                        <i class="bi bi-search text-muted"></i>
                    </span>
                    <input type="text" name="search"
                           class="form-control border-start-0 ps-0"
                           placeholder="Search name, email, phone, company..."
                           value="<?= e($search) ?>">
                </div>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <select name="filter" class="form-select">
                    <option value="all"      <?= $filter==='all'      ? 'selected':'' ?>>
                        All
                    </option>
                    <option value="active"   <?= $filter==='active'   ? 'selected':'' ?>>
                        Active
                    </option>
                    <option value="inactive" <?= $filter==='inactive' ? 'selected':'' ?>>
                        Inactive
                    </option>
                </select>
            </div>
            <div class="col-6 col-md-2 col-lg-2">
                <button type="submit" class="btn btn-primary w-100 rounded-3">
                    <i class="bi bi-funnel me-1"></i> Filter
                </button>
            </div>
            <?php if ($search || $filter !== 'all'): ?>
            <div class="col-auto">
                <a href="<?= APP_URL ?>/customers/index.php"
                   class="btn btn-light rounded-3 border">
                    <i class="bi bi-x-lg me-1"></i> Clear
                </a>
            </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- ── CUSTOMERS TABLE ───────────────────────────────────── -->
<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body px-0 pb-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-4 small text-muted text-uppercase fw-semibold"
                            style="width:50px;">#</th>
                        <th class="small text-muted text-uppercase fw-semibold">
                            Customer
                        </th>
                        <th class="small text-muted text-uppercase fw-semibold">
                            Contact
                        </th>
                        <th class="small text-muted text-uppercase fw-semibold">
                            Location
                        </th>
                        <th class="small text-muted text-uppercase fw-semibold">
                            Invoices
                        </th>
                        <th class="small text-muted text-uppercase fw-semibold">
                            Total Spent
                        </th>
                        <th class="small text-muted text-uppercase fw-semibold">
                            Status
                        </th>
                        <th class="pe-4 small text-muted text-uppercase fw-semibold"
                            style="width:130px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($customers)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-5 text-muted">
                            <i class="bi bi-people fs-1 d-block mb-2 opacity-50"></i>
                            No customers found.
                            <a href="#" data-bs-toggle="modal"
                               data-bs-target="#customerModal"
                               onclick="openAddModal()">
                                Add your first customer
                            </a>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($customers as $i => $c): ?>
                    <tr id="row-<?= $c['id'] ?>">
                        <td class="ps-4 text-muted small">
                            <?= $offset + $i + 1 ?>
                        </td>

                        <!-- Customer name + company -->
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="rounded-circle d-flex align-items-center
                                            justify-content-center fw-bold text-white
                                            flex-shrink-0"
                                     style="width:36px;height:36px;font-size:0.8rem;
                                            background:linear-gradient(135deg,#3730A3,#4338CA);">
                                    <?= strtoupper(substr($c['name'], 0, 1)) ?>
                                </div>
                                <div>
                                    <div class="fw-semibold"><?= e($c['name']) ?></div>
                                    <?php if ($c['company']): ?>
                                    <div class="text-muted x-small">
                                        <?= e($c['company']) ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>

                        <!-- Email + Phone -->
                        <td>
                            <div class="small">
                                <a href="mailto:<?= e($c['email']) ?>"
                                   class="text-decoration-none">
                                    <i class="bi bi-envelope me-1 text-muted"></i>
                                    <?= e($c['email']) ?>
                                </a>
                            </div>
                            <?php if ($c['phone']): ?>
                            <div class="x-small text-muted">
                                <a href="tel:<?= e($c['phone']) ?>"
                                   class="text-decoration-none text-muted">
                                    <i class="bi bi-telephone me-1"></i>
                                    <?= e($c['phone']) ?>
                                </a>
                            </div>
                            <?php endif; ?>
                        </td>

                        <!-- Location -->
                        <td class="small text-muted">
                            <?php
                            $loc = array_filter([
                                $c['city'], $c['state'], $c['country']
                            ]);
                            echo $loc ? e(implode(', ', $loc)) : '—';
                            ?>
                        </td>

                        <!-- Invoice count -->
                        <td>
                            <a href="<?= APP_URL ?>/invoices/index.php?customer_id=<?= $c['id'] ?>"
                               class="badge bg-primary-subtle text-primary
                                      rounded-pill px-3 text-decoration-none">
                                <?= (int)$c['invoice_count'] ?>
                                invoice<?= (int)$c['invoice_count'] !== 1 ? 's' : '' ?>
                            </a>
                        </td>

                        <!-- Total spent -->
                        <td class="fw-semibold small">
                            <?= formatCurrency((float)$c['total_spent']) ?>
                        </td>

                        <!-- Status -->
                        <td>
                            <?php if ($c['is_active']): ?>
                            <span class="badge bg-success-subtle
                                         text-success rounded-pill px-3">
                                Active
                            </span>
                            <?php else: ?>
                            <span class="badge bg-secondary-subtle
                                         text-secondary rounded-pill px-3">
                                Inactive
                            </span>
                            <?php endif; ?>
                        </td>

                        <!-- Actions -->
                        <td class="pe-4">
                            <button class="btn btn-sm btn-light rounded-3 me-1"
                                    title="View Invoices"
                                    onclick="window.location='<?= APP_URL ?>/invoices/index.php?customer_id=<?= $c['id'] ?>'">
                                <i class="bi bi-eye"></i>
                            </button>
                            <button class="btn btn-sm btn-light rounded-3 me-1"
                                    title="Edit"
                                    onclick='openEditModal(<?= json_encode([
                                        "id"       => $c["id"],
                                        "name"     => $c["name"],
                                        "email"    => $c["email"],
                                        "phone"    => $c["phone"]    ?? "",
                                        "company"  => $c["company"]  ?? "",
                                        "address"  => $c["address"]  ?? "",
                                        "city"     => $c["city"]     ?? "",
                                        "state"    => $c["state"]    ?? "",
                                        "zip"      => $c["zip"]      ?? "",
                                        "country"  => $c["country"]  ?? "",
                                        "notes"    => $c["notes"]    ?? "",
                                        "is_active"=> $c["is_active"],
                                    ]) ?>)'>
                                <i class="bi bi-pencil"></i>
                            </button>
                            <button class="btn btn-sm btn-light rounded-3 text-danger"
                                    title="Delete"
                                    onclick="deleteCustomer(
                                        <?= $c['id'] ?>,
                                        '<?= e(addslashes($c['name'])) ?>')">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
        <div class="d-flex justify-content-between align-items-center
                    px-4 py-3 border-top flex-wrap gap-2">
            <small class="text-muted">
                Showing <?= $offset + 1 ?>–<?= min($offset + $limit, $totalRows) ?>
                of <?= number_format($totalRows) ?> customers
            </small>
            <nav>
                <ul class="pagination pagination-sm mb-0 gap-1">
                    <li class="page-item <?= $page<=1 ? 'disabled':'' ?>">
                        <a class="page-link rounded-3"
                           href="?page=<?= $page-1 ?>&search=<?= urlencode($search) ?>&filter=<?= urlencode($filter) ?>">
                            <i class="bi bi-chevron-left"></i>
                        </a>
                    </li>
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                    <li class="page-item <?= $p===$page ? 'active':'' ?>">
                        <a class="page-link rounded-3"
                           href="?page=<?= $p ?>&search=<?= urlencode($search) ?>&filter=<?= urlencode($filter) ?>">
                            <?= $p ?>
                        </a>
                    </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page>=$totalPages ? 'disabled':'' ?>">
                        <a class="page-link rounded-3"
                           href="?page=<?= $page+1 ?>&search=<?= urlencode($search) ?>&filter=<?= urlencode($filter) ?>">
                            <i class="bi bi-chevron-right"></i>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ====================================================== -->
<!--  ADD / EDIT MODAL                                      -->
<!-- ====================================================== -->
<div class="modal fade" id="customerModal" tabindex="-1"
     aria-labelledby="customerModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered
                modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow">

            <div class="modal-header border-0 pb-0 px-4 pt-4">
                <h5 class="modal-title fw-bold" id="customerModalLabel">
                    Add Customer
                </h5>
                <button type="button" class="btn-close"
                        data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body px-4 py-3">
                <form id="customerForm" novalidate>
                    <input type="hidden" id="customer_id"
                           name="customer_id" value="">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? csrfToken() ?>">

                    <!-- Section: Basic Info -->
                    <p class="text-muted x-small fw-semibold text-uppercase
                               letter-spacing mb-2 mt-1">
                        Basic Information
                    </p>
                    <div class="row g-3 mb-3">

                        <!-- Name -->
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-medium small"
                                   for="c_name">
                                Full Name <span class="text-danger">*</span>
                            </label>
                            <input type="text" id="c_name" name="name"
                                   class="form-control rounded-3"
                                   placeholder="e.g. James Carter"
                                   maxlength="150" required>
                            <div class="invalid-feedback">
                                Customer name is required.
                            </div>
                        </div>

                        <!-- Company -->
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-medium small"
                                   for="c_company">
                                Company
                            </label>
                            <input type="text" id="c_company" name="company"
                                   class="form-control rounded-3"
                                   placeholder="e.g. Acme Corporation"
                                   maxlength="150">
                        </div>

                        <!-- Email -->
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-medium small"
                                   for="c_email">
                                Email Address <span class="text-danger">*</span>
                            </label>
                            <input type="email" id="c_email" name="email"
                                   class="form-control rounded-3"
                                   placeholder="e.g. james@acme.com"
                                   maxlength="150" required>
                            <div class="invalid-feedback">
                                Valid email address is required.
                            </div>
                        </div>

                        <!-- Phone -->
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-medium small"
                                   for="c_phone">
                                Phone Number
                            </label>
                            <div class="input-group">
                                <span class="input-group-text" data-geo="dial" data-geo-group="cust">+__</span>
                                <input type="tel" id="c_phone" class="form-control rounded-3"
                                       data-geo="phone" data-geo-group="cust"
                                       placeholder="20 123 4567" maxlength="30">
                                <input type="hidden" id="c_phone_hidden" name="phone"
                                       data-geo="phone-hidden" data-geo-group="cust">
                            </div>
                        </div>

                    </div>

                    <hr class="my-3">

                    <!-- Section: Address -->
                    <p class="text-muted x-small fw-semibold text-uppercase
                               mb-2">
                        Address
                    </p>
                    <div class="row g-3 mb-3">

                        <!-- Street Address -->
                        <div class="col-12">
                            <label class="form-label fw-medium small"
                                   for="c_address">
                                Street Address
                            </label>
                            <input type="text" id="c_address" name="address"
                                   class="form-control rounded-3"
                                   placeholder="e.g. 123 Broadway St"
                                   maxlength="255">
                        </div>

                        <!-- City -->
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-medium small"
                                   for="c_city">City</label>
                            <input type="text" id="c_city" name="city"
                                   class="form-control rounded-3"
                                   placeholder="New York"
                                   maxlength="100">
                        </div>

                        <!-- Country -->
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-medium small"
                                   for="c_country">Country</label>
                            <select id="c_country" name="country" class="form-select rounded-3"
                                    data-geo="country" data-geo-group="cust">
                                <?= renderCountrySelectOptions('United States') ?>
                            </select>
                        </div>

                        <!-- State -->
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-medium small"
                                   for="c_state">State</label>
                            <select id="c_state_select" class="form-select rounded-3"
                                    data-geo="state-select" data-geo-group="cust" style="display:none"></select>
                            <input type="text" id="c_state" name="state"
                                   class="form-control rounded-3"
                                   data-geo="state-input" data-geo-group="cust"
                                   placeholder="NY" maxlength="100">
                        </div>

                        <!-- ZIP -->
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-medium small"
                                   for="c_zip">ZIP Code</label>
                            <input type="text" id="c_zip" name="zip"
                                   class="form-control rounded-3"
                                   data-geo="zip" data-geo-group="cust"
                                   placeholder="10001" maxlength="20">
                        </div>

                        <!-- Status -->
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-medium small"
                                   for="c_status">Status</label>
                            <select id="c_status" name="is_active"
                                    class="form-select rounded-3">
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>

                    </div>

                    <hr class="my-3">

                    <!-- Section: Notes -->
                    <p class="text-muted x-small fw-semibold text-uppercase mb-2">
                        Internal Notes
                    </p>
                    <div class="row g-3">
                        <div class="col-12">
                            <textarea id="c_notes" name="notes"
                                      class="form-control rounded-3" rows="3"
                                      placeholder="Private notes about this customer (not visible on invoices)..."
                                      maxlength="1000"></textarea>
                        </div>
                    </div>

                </form>
            </div>

            <div class="modal-footer border-0 px-4 pb-4 pt-2 gap-2">
                <button type="button"
                        class="btn btn-light rounded-3 border"
                        data-bs-dismiss="modal">
                    Cancel
                </button>
                <button type="button" id="saveCustomerBtn"
                        class="btn btn-primary rounded-3 px-4"
                        onclick="saveCustomer()">
                    <i class="bi bi-check-lg me-1"></i>
                    <span id="saveBtnText">Save Customer</span>
                </button>
            </div>

        </div>
    </div>
</div>

<!-- ── JS ────────────────────────────────────────────────── -->
<?= renderGeoDataScript() ?>
<script src="<?= APP_URL ?>/assets/js/geo-fields.js"></script>
<script>
const APP_URL = '<?= APP_URL ?>';

/* ── Open Add Modal ─────────────────────────────────────── */
function openAddModal() {
    document.getElementById('customerModalLabel').textContent = 'Add Customer';
    document.getElementById('saveBtnText').textContent        = 'Save Customer';
    document.getElementById('customerForm').reset();
    document.getElementById('customer_id').value  = '';
    document.getElementById('c_country').value    = 'United States';
    geoFieldsSetPhone('cust', '');
    geoFieldsRefresh('cust');
    clearValidation();
}

/* ── Open Edit Modal ────────────────────────────────────── */
function openEditModal(c) {
    document.getElementById('customerModalLabel').textContent = 'Edit Customer';
    document.getElementById('saveBtnText').textContent        = 'Update Customer';
    document.getElementById('customer_id').value = c.id;
    document.getElementById('c_name').value      = c.name;
    document.getElementById('c_company').value   = c.company;
    document.getElementById('c_email').value     = c.email;
    document.getElementById('c_address').value   = c.address;
    document.getElementById('c_city').value      = c.city;
    document.getElementById('c_country').value   = c.country || 'United States';
    geoFieldsRefresh('cust');     // rebuild state options for this country first...
    document.getElementById('c_state_select').value = c.state || '';
    document.getElementById('c_state').value         = c.state || '';
    geoFieldsSetPhone('cust', c.phone || ''); // ...then split the saved phone into dial + local
    document.getElementById('c_zip').value       = c.zip;
    document.getElementById('c_status').value    = c.is_active;
    document.getElementById('c_notes').value     = c.notes;
    clearValidation();
    new bootstrap.Modal(document.getElementById('customerModal')).show();
}

/* ── Clear Validation States ────────────────────────────── */
function clearValidation() {
    document.querySelectorAll('.is-invalid, .is-valid')
            .forEach(el => el.classList.remove('is-invalid','is-valid'));
}

/* ── Validate Form ──────────────────────────────────────── */
function validateForm() {
    let valid = true;
    const name  = document.getElementById('c_name');
    const email = document.getElementById('c_email');
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    if (!name.value.trim()) {
        name.classList.add('is-invalid'); valid = false;
    } else {
        name.classList.remove('is-invalid');
        name.classList.add('is-valid');
    }

    if (!email.value.trim() || !emailRegex.test(email.value.trim())) {
        email.classList.add('is-invalid'); valid = false;
    } else {
        email.classList.remove('is-invalid');
        email.classList.add('is-valid');
    }

    return valid;
}

/* ── Save Customer (Add + Edit via AJAX) ────────────────── */
function saveCustomer() {
    if (!validateForm()) return;

    const btn      = document.getElementById('saveCustomerBtn');
    const btnLabel = document.getElementById('saveBtnText').textContent; // ✅ capture BEFORE overwriting
    const formData = new FormData(document.getElementById('customerForm'));

    btn.disabled  = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';


    fetch(APP_URL + '/customers/save.php', {
        method: 'POST',
        body:   formData
    })
    .then(r => r.json())
    .then(res => {
            btn.disabled  = false;
    btn.innerHTML = '<i class="bi bi-check-lg me-1"></i><span id="saveBtnText">' + btnLabel + '</span>';

        if (res.success) {
            bootstrap.Modal.getInstance(
                document.getElementById('customerModal')
            ).hide();
            Swal.fire({
                icon: 'success', title: 'Saved!',
                text: res.message,
                timer: 1800, showConfirmButton: false,
                position: 'top-end', toast: true,
            }).then(() => location.reload());
        } else {
            Swal.fire({
                icon: 'error', title: 'Error',
                text: res.message ?? 'Something went wrong.',
                confirmButtonColor: '#3730A3'
            });
        }
    })
    .catch(() => {
        btn.disabled  = false;
        btn.innerHTML = '<i class="bi bi-check-lg me-1"></i><span id="saveBtnText">' + btnLabel + '</span>';
        Swal.fire({
            icon: 'error', title: 'Network Error',
            text: 'Could not reach the server. Please try again.',
            confirmButtonColor: '#3730A3'
        });
    });
}

/* ── Delete Customer ────────────────────────────────────── */
function deleteCustomer(id, name) {
    Swal.fire({
        icon:              'warning',
        title:             'Delete Customer?',
        html:              `Are you sure you want to delete <strong>${name}</strong>?
                            <br><small class="text-muted">
                            This cannot be undone.</small>`,
        showCancelButton:  true,
        confirmButtonColor:'#dc3545',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Yes, Delete',
        cancelButtonText:  'Cancel',
        reverseButtons:    true,
    }).then(result => {
        if (!result.isConfirmed) return;

        fetch(APP_URL + '/customers/delete.php', {
            method:  'POST',
            headers: {'Content-Type':'application/x-www-form-urlencoded'},
            body:    'customer_id=' + id +
                     '&csrf_token=<?= $_SESSION["csrf_token"] ?? csrfToken() ?>'
        })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                const row = document.getElementById('row-' + id);
                if (row) {
                    row.style.transition = 'opacity 0.3s';
                    row.style.opacity    = '0';
                    setTimeout(() => row.remove(), 300);
                }
                Swal.fire({
                    icon: 'success', title: 'Deleted!',
                    text: res.message,
                    timer: 1500, showConfirmButton: false,
                    position: 'top-end', toast: true,
                });
                        } else {
                Swal.fire({
                    icon: 'error', title: 'Cannot Delete',
                    text: res.message,
                    confirmButtonColor: '#3730A3'
                });
            }
        });
    });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>