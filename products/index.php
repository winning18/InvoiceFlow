<?php
/**
 * InvoiceFlow - Products Module
 * File: InvoiceFlow/products/index.php
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();


$pageTitle = 'Products';
$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];


// ── Pagination + Search ───────────────────────────────────────
$search      = trim($_GET['search'] ?? '');
$filterCat   = trim($_GET['category'] ?? '');
$page        = max(1, (int)($_GET['page'] ?? 1));
$limit       = ROWS_PER_PAGE;
$offset      = ($page - 1) * $limit;


// Build WHERE clause
$where  = "WHERE p.account_id = :account_id";
$params = [':account_id' => $accountId];


if ($search !== '') {
    $where           .= " AND (p.name LIKE :search OR p.description LIKE :search2)";
    $params[':search']  = '%' . $search . '%';
    $params[':search2'] = '%' . $search . '%';
}
if ($filterCat !== '') {
    $where            .= " AND p.category = :category";
    $params[':category'] = $filterCat;
}


// Total count for pagination
$countStmt = $db->prepare(
    "SELECT COUNT(*) FROM products p $where"
);
$countStmt->execute($params);
$totalRows  = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $limit));
$page       = min($page, $totalPages);


// Fetch products
$params[':limit']  = $limit;
$params[':offset'] = $offset;
$stmt = $db->prepare(
    "SELECT * FROM products p
     $where
     ORDER BY p.created_at DESC
     LIMIT :limit OFFSET :offset"
);
// PDO requires bindValue for LIMIT/OFFSET with EMULATE_PREPARES=false
$stmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
foreach ($params as $key => $val) {
    if (!in_array($key, [':limit', ':offset'])) {
        $stmt->bindValue($key, $val);
    }
}
$stmt->execute();
$products = $stmt->fetchAll();


// Fetch managed categories for filter dropdown / product form
$catStmt = $db->prepare(
    "SELECT id, name FROM categories WHERE account_id = :account_id ORDER BY name ASC"
);
$catStmt->execute([':account_id' => $accountId]);
$categoryRows = $catStmt->fetchAll();
$categories   = array_column($categoryRows, 'name');


require_once __DIR__ . '/../includes/header.php';
?>


<!-- ── PAGE HEADER ───────────────────────────────────────── -->
<div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
    <div>
        <h5 class="fw-bold mb-0">Products & Services</h5>
        <p class="text-muted small mb-0">
            <?= number_format($totalRows) ?> product<?= $totalRows !== 1 ? 's' : '' ?> found
        </p>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-secondary rounded-3"
                data-bs-toggle="modal" data-bs-target="#categoriesModal">
            <i class="bi bi-tags me-1"></i> Categories
        </button>
        <button class="btn btn-primary rounded-3"
                data-bs-toggle="modal" data-bs-target="#productModal"
                onclick="openAddModal()">
            <i class="bi bi-plus-lg me-1"></i> Add Product
        </button>
    </div>
</div>


<!-- ── SEARCH + FILTER BAR ───────────────────────────────── -->
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-3">
        <form method="GET" class="row g-2 align-items-center">
            <div class="col-12 col-md-6 col-lg-5">
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0">
                        <i class="bi bi-search text-muted"></i>
                    </span>
                    <input type="text"
                           name="search"
                           class="form-control border-start-0 ps-0"
                           placeholder="Search products..."
                           value="<?= e($search) ?>">
                </div>
            </div>
            <div class="col-6 col-md-3 col-lg-3">
                <select name="category" id="categoryFilterSelect" class="form-select">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= e($cat) ?>"
                            <?= $filterCat === $cat ? 'selected' : '' ?>>
                            <?= e($cat) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <button type="submit" class="btn btn-primary w-100 rounded-3">
                    <i class="bi bi-funnel me-1"></i> Filter
                </button>
            </div>
            <?php if ($search || $filterCat): ?>
            <div class="col-auto">
                <a href="<?= APP_URL ?>/products/index.php"
                   class="btn btn-light rounded-3 border">
                    <i class="bi bi-x-lg me-1"></i> Clear
                </a>
            </div>
            <?php endif; ?>
        </form>
    </div>
</div>


<!-- ── PRODUCTS TABLE ────────────────────────────────────── -->
<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body px-0 pb-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="productsTable">
                <thead class="table-light">
                    <tr>
                        <th class="ps-4 small text-muted text-uppercase fw-semibold"
                            style="width:60px;">#</th>
                        <th class="small text-muted text-uppercase fw-semibold"
                            style="width:70px;">Image</th>
                        <th class="small text-muted text-uppercase fw-semibold">Name</th>
                        <th class="small text-muted text-uppercase fw-semibold">Category</th>
                        <th class="small text-muted text-uppercase fw-semibold">Price</th>
                        <th class="small text-muted text-uppercase fw-semibold">Stock</th>
                        <th class="small text-muted text-uppercase fw-semibold">Unit</th>
                        <th class="small text-muted text-uppercase fw-semibold">Tax</th>
                        <th class="small text-muted text-uppercase fw-semibold">Status</th>
                        <th class="pe-4 small text-muted text-uppercase fw-semibold"
                            style="width:120px;">Actions</th>
                    </tr>
                </thead>
                <tbody id="productsTbody">
                <?php if (empty($products)): ?>
                    <tr>
                        <td colspan="10" class="text-center py-5 text-muted">
                            <i class="bi bi-box-seam fs-1 d-block mb-2 opacity-50"></i>
                            No products found.
                            <a href="#" onclick="openAddModal()"
                               data-bs-toggle="modal"
                               data-bs-target="#productModal">
                                Add your first product
                            </a>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($products as $i => $p): ?>
                    <tr id="row-<?= $p['id'] ?>">
                        <td class="ps-4 text-muted small">
                            <?= $offset + $i + 1 ?>
                        </td>
                        <td>
                            <?php if ($p['product_image']): ?>
                                <img src="<?= APP_URL ?>/uploads/products/<?= e($p['product_image']) ?>"
                                     class="rounded-3 object-fit-cover"
                                     style="width:42px;height:42px;"
                                     alt="<?= e($p['name']) ?>">
                            <?php else: ?>
                                <div class="rounded-3 d-flex align-items-center
                                            justify-content-center bg-light"
                                     style="width:42px;height:42px;">
                                    <i class="bi bi-box-seam text-muted"></i>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="fw-semibold"><?= e($p['name']) ?></div>
                            <?php if ($p['description']): ?>
                            <div class="text-muted x-small text-truncate"
                                 style="max-width:200px;">
                                <?= e($p['description']) ?>
                            </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($p['category']): ?>
                            <span class="badge bg-light text-dark border rounded-pill px-3">
                                <?= e($p['category']) ?>
                            </span>
                            <?php else: ?>
                                <span class="text-muted x-small">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="fw-semibold">
                            <?= formatCurrency((float)$p['price'], $p['currency']) ?>
                        </td>
                        <td>
                            <span class="badge rounded-pill px-3
                                <?= (int)$p['stock_quantity'] <= 5
                                    ? 'bg-danger-subtle text-danger'
                                    : 'bg-success-subtle text-success' ?>">
                                <?= number_format((int)$p['stock_quantity']) ?>
                            </span>
                        </td>
                        <td class="text-muted small"><?= e($p['unit']) ?></td>
                        <td class="text-muted small"><?= $p['tax_rate'] ?>%</td>
                        <td>
                            <?php if ($p['is_active']): ?>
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
                        <td class="pe-4">
                            <button class="btn btn-sm btn-light rounded-3 me-1"
                                    title="Edit"
                                    onclick='openEditModal(<?= json_encode([
                                        "id"             => $p["id"],
                                        "name"           => $p["name"],
                                        "category"       => $p["category"] ?? "",
                                        "description"    => $p["description"] ?? "",
                                        "price"          => $p["price"],
                                        "currency"       => $p["currency"],
                                        "stock_quantity" => $p["stock_quantity"],
                                        "unit"           => $p["unit"],
                                        "tax_rate"       => $p["tax_rate"],
                                        "is_active"      => $p["is_active"],
                                        "product_image"  => $p["product_image"] ?? "",
                                    ]) ?>)'>
                                <i class="bi bi-pencil"></i>
                            </button>
                            <button class="btn btn-sm btn-light rounded-3 text-danger"
                                    title="Delete"
                                    onclick="deleteProduct(<?= $p['id'] ?>,
                                             '<?= e(addslashes($p['name'])) ?>')">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>


        <!-- ── Pagination ─────────────────────────────────── -->
        <?php if ($totalPages > 1): ?>
        <div class="d-flex justify-content-between align-items-center
                    px-4 py-3 border-top flex-wrap gap-2">
            <small class="text-muted">
                Showing <?= $offset + 1 ?>–<?= min($offset + $limit, $totalRows) ?>
                of <?= number_format($totalRows) ?> products
            </small>
            <nav>
                <ul class="pagination pagination-sm mb-0 gap-1">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link rounded-3"
                           href="?page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>&category=<?= urlencode($filterCat) ?>">
                            <i class="bi bi-chevron-left"></i>
                        </a>
                    </li>
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                        <a class="page-link rounded-3"
                           href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&category=<?= urlencode($filterCat) ?>">
                            <?= $i ?>
                        </a>
                    </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link rounded-3"
                           href="?page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>&category=<?= urlencode($filterCat) ?>">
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
<div class="modal fade" id="productModal" tabindex="-1"
     aria-labelledby="productModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">


            <div class="modal-header border-0 pb-0 px-4 pt-4">
                <h5 class="modal-title fw-bold" id="productModalLabel">
                    Add Product
                </h5>
                <button type="button" class="btn-close"
                        data-bs-dismiss="modal"></button>
            </div>


            <div class="modal-body px-4 py-3">
                <form id="productForm" enctype="multipart/form-data" novalidate>
                    <input type="hidden" id="product_id" name="product_id" value="">
                    <input type="hidden" name="csrf_token"
                           value="<?= $_SESSION['csrf_token'] ?? csrfToken() ?>">


                    <div class="row g-3">


                        <!-- Name -->
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-medium small"
                                   for="p_name">
                                Product Name <span class="text-danger">*</span>
                            </label>
                            <input type="text" id="p_name" name="name"
                                   class="form-control rounded-3"
                                   placeholder="e.g. Web Design"
                                   maxlength="150" required>
                            <div class="invalid-feedback">
                                Product name is required.
                            </div>
                        </div>


                        <!-- Category -->
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-medium small"
                                   for="p_category">
                                Category
                            </label>
                            <input type="text" id="p_category" name="category"
                                   class="form-control rounded-3"
                                   placeholder="e.g. Design, Marketing"
                                   list="categoryList_datalist"
                                   maxlength="100">
                            <datalist id="categoryList_datalist">
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= e($cat) ?>">
                                <?php endforeach; ?>
                            </datalist>
                        </div>


                        <!-- Price -->
                        <div class="col-12 col-md-8">
                            <label class="form-label fw-medium small"
                                   for="p_price">
                                Price <span class="text-danger">*</span>
                            </label>
                            <?php $defaultProductCurrency = getSetting('default_currency', 'USD'); ?>
                            <div class="input-group">
                                <select id="p_currency" name="currency"
                                        class="form-select" style="max-width:130px;flex:0 0 auto;">
                                    <?php foreach (getCurrencyOptions() as $code => $label): ?>
                                    <option value="<?= e($code) ?>" <?= $defaultProductCurrency === $code ? 'selected' : '' ?>><?= e($code) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="number" id="p_price" name="price"
                                       class="form-control rounded-end-3"
                                       placeholder="0.00"
                                       step="0.01" min="0" required>
                            </div>
                            <div class="invalid-feedback">
                                Valid price is required.
                            </div>
                        </div>


                        <!-- Stock -->
                        <div class="col-6 col-md-4">
                            <label class="form-label fw-medium small"
                                   for="p_stock">
                                Stock Quantity
                            </label>
                            <input type="number" id="p_stock"
                                   name="stock_quantity"
                                   class="form-control rounded-3"
                                   placeholder="0" min="0" value="0">
                        </div>


                        <!-- Unit -->
                        <div class="col-6 col-md-4">
                            <label class="form-label fw-medium small"
                                   for="p_unit">
                                Unit
                            </label>
                            <select id="p_unit" name="unit"
                                    class="form-select rounded-3">
                                <option value="pcs">pcs</option>
                                <option value="hour">hour</option>
                                <option value="month">month</option>
                                <option value="year">year</option>
                                <option value="project">project</option>
                                <option value="page">page</option>
                                <option value="campaign">campaign</option>
                                <option value="other">other</option>
                            </select>
                        </div>


                        <!-- Tax Rate -->
                        <div class="col-6 col-md-4">
                            <label class="form-label fw-medium small"
                                   for="p_tax">
                                Tax Rate (%)
                            </label>
                            <input type="number" id="p_tax" name="tax_rate"
                                   class="form-control rounded-3"
                                   placeholder="10.00"
                                   step="0.01" min="0" max="100"
                                   value="10.00">
                        </div>


                        <!-- Status -->
                        <div class="col-6 col-md-4">
                            <label class="form-label fw-medium small"
                                   for="p_status">
                                Status
                            </label>
                            <select id="p_status" name="is_active"
                                    class="form-select rounded-3">
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>


                        <!-- Image Upload -->
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-medium small"
                                   for="p_image">
                                Product Image
                            </label>
                            <input type="file" id="p_image"
                                   name="product_image"
                                   class="form-control rounded-3"
                                   accept="image/jpeg,image/png,image/webp">
                            <div class="form-text x-small">
                                JPG, PNG or WebP — max 2MB
                            </div>
                        </div>


                        <!-- Image Preview -->
                        <div class="col-12" id="imagePreviewWrap"
                             style="display:none;">
                            <img id="imagePreview"
                                 src="" alt="Preview"
                                 class="rounded-3 object-fit-cover border"
                                 style="width:80px;height:80px;">
                            <button type="button"
                                    class="btn btn-sm btn-link text-danger ms-2"
                                    onclick="clearImage()">
                                Remove
                            </button>
                        </div>


                        <!-- Description -->
                        <div class="col-12">
                            <label class="form-label fw-medium small"
                                   for="p_desc">
                                Description
                            </label>
                            <textarea id="p_desc" name="description"
                                      class="form-control rounded-3"
                                      rows="3"
                                      placeholder="Brief product description..."
                                      maxlength="1000"></textarea>
                        </div>


                    </div><!-- /row -->
                </form>
            </div>


            <div class="modal-footer border-0 px-4 pb-4 pt-2 gap-2">
                <button type="button"
                        class="btn btn-light rounded-3 border"
                        data-bs-dismiss="modal">
                    Cancel
                </button>
                <button type="button" id="saveProductBtn"
                        class="btn btn-primary rounded-3 px-4"
                        onclick="saveProduct()">
                    <i class="bi bi-check-lg me-1"></i>
                    <span id="saveBtnText">Save Product</span>
                </button>
            </div>


        </div>
    </div>
</div>


<!-- ── Manage Categories Modal ───────────────────────────── -->
<div class="modal fade" id="categoriesModal" tabindex="-1" aria-labelledby="categoriesModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-0 px-4 pt-4 pb-0">
                <h5 class="modal-title fw-bold" id="categoriesModalLabel">Manage Categories</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body px-4 pt-3 pb-4">
                <div class="input-group mb-3">
                    <input type="text" id="newCategoryName" class="form-control rounded-start-3"
                           placeholder="New category name" maxlength="100">
                    <button class="btn btn-primary" type="button" onclick="addCategory()">
                        <i class="bi bi-plus-lg me-1"></i> Add
                    </button>
                </div>
                <ul class="list-group" id="categoryList">
                    <?php foreach ($categoryRows as $cat): ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center" data-cat-id="<?= (int) $cat['id'] ?>">
                        <span><?= e($cat['name']) ?></span>
                        <button type="button" class="btn btn-sm btn-outline-danger border-0"
                                onclick="deleteCategory(<?= (int) $cat['id'] ?>, this)" title="Delete category">
                            <i class="bi bi-trash3"></i>
                        </button>
                    </li>
                    <?php endforeach; ?>
                    <?php if (empty($categoryRows)): ?>
                    <li class="list-group-item text-muted small" id="noCategoriesRow">No categories yet — add one above.</li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </div>
</div>


<!-- ── JS ────────────────────────────────────────────────── -->
<script>
const APP_URL = '<?= APP_URL ?>';
const CATEGORIES_CSRF = '<?= $_SESSION['csrf_token'] ?? csrfToken() ?>';


/* ── Open Add Modal ─────────────────────────────────────── */
function openAddModal() {
    document.getElementById('productModalLabel').textContent = 'Add Product';
    document.getElementById('saveBtnText').textContent       = 'Save Product';
    document.getElementById('productForm').reset();
    document.getElementById('product_id').value = '';
    clearImage();
    document.querySelectorAll('.is-invalid, .is-valid')
            .forEach(el => el.classList.remove('is-invalid','is-valid'));
}


/* ── Open Edit Modal ────────────────────────────────────── */
function openEditModal(p) {
    document.getElementById('productModalLabel').textContent = 'Edit Product';
    document.getElementById('saveBtnText').textContent       = 'Update Product';
    document.getElementById('product_id').value      = p.id;
    document.getElementById('p_name').value          = p.name;
    document.getElementById('p_category').value      = p.category;
    document.getElementById('p_desc').value          = p.description;
    document.getElementById('p_price').value         = p.price;
    document.getElementById('p_currency').value      = p.currency;
    document.getElementById('p_stock').value         = p.stock_quantity;
    document.getElementById('p_tax').value           = p.tax_rate;
    document.getElementById('p_status').value        = p.is_active;

    const unitSel = document.getElementById('p_unit');
    [...unitSel.options].forEach(o => {
        o.selected = o.value === p.unit;
    });

    if (p.product_image) {
        document.getElementById('imagePreview').src =
            APP_URL + '/uploads/products/' + p.product_image;
        document.getElementById('imagePreviewWrap').style.display = 'block';
    } else {
        clearImage();
    }

    document.querySelectorAll('.is-invalid, .is-valid')
            .forEach(el => el.classList.remove('is-invalid','is-valid'));

    new bootstrap.Modal(document.getElementById('productModal')).show();
}


/* ── Image Preview ──────────────────────────────────────── */
document.getElementById('p_image').addEventListener('change', function () {
    const file = this.files[0];
    if (!file) return;

    const allowed = ['image/jpeg','image/png','image/webp'];
    if (!allowed.includes(file.type)) {
        Swal.fire({
            icon: 'error', title: 'Invalid File',
            text: 'Only JPG, PNG or WebP images are allowed.',
            confirmButtonColor: '#3730A3'
        });
        this.value = '';
        return;
    }
    if (file.size > 2097152) {
        Swal.fire({
            icon: 'error', title: 'File Too Large',
            text: 'Maximum image size is 2MB.',
            confirmButtonColor: '#3730A3'
        });
        this.value = '';
        return;
    }

    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('imagePreview').src = e.target.result;
        document.getElementById('imagePreviewWrap').style.display = 'block';
    };
    reader.readAsDataURL(file);
});


function clearImage() {
    document.getElementById('p_image').value = '';
    document.getElementById('imagePreview').src = '';
    document.getElementById('imagePreviewWrap').style.display = 'none';
}


/* ── Validate Form ──────────────────────────────────────── */
function validateForm() {
    let valid = true;
    const name  = document.getElementById('p_name');
    const price = document.getElementById('p_price');

    if (!name.value.trim()) {
        name.classList.add('is-invalid');
        valid = false;
    } else {
        name.classList.remove('is-invalid');
        name.classList.add('is-valid');
    }

    if (!price.value || parseFloat(price.value) < 0) {
        price.classList.add('is-invalid');
        valid = false;
    } else {
        price.classList.remove('is-invalid');
        price.classList.add('is-valid');
    }

    return valid;
}


/* ── Save Product (Add + Edit via AJAX) ─────────────────── */
function saveProduct() {
    if (!validateForm()) return;

    const btn      = document.getElementById('saveProductBtn');
    const btnLabel = document.getElementById('saveBtnText').textContent;
    const formData = new FormData(document.getElementById('productForm'));

    btn.disabled  = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

    fetch(APP_URL + '/products/save.php', {
        method: 'POST',
        body:   formData
    })
    .then(r => r.json())
    .then(res => {
        btn.disabled  = false;
        btn.innerHTML = '<i class="bi bi-check-lg me-1"></i><span id="saveBtnText">' + btnLabel + '</span>';

        if (res.success) {
            bootstrap.Modal.getInstance(
                document.getElementById('productModal')
            ).hide();

            Swal.fire({
                icon: 'success',
                title: 'Saved!',
                text:  res.message,
                timer: 1800,
                showConfirmButton: false,
                position: 'top-end',
                toast: true,
            }).then(() => location.reload());

        } else {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text:  res.message ?? 'Something went wrong.',
                confirmButtonColor: '#3730A3'
            });
        }
    })
    .catch(() => {
        btn.disabled  = false;
        btn.innerHTML = '<i class="bi bi-check-lg me-1"></i><span id="saveBtnText">' + btnLabel + '</span>';
        Swal.fire({
            icon: 'error',
            title: 'Network Error',
            text: 'Could not reach the server. Please try again.',
            confirmButtonColor: '#3730A3'
        });
    });
}


/* ── Delete Product ─────────────────────────────────────── */
function deleteProduct(id, name) {
    Swal.fire({
        icon:              'warning',
        title:             'Delete Product?',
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

        fetch(APP_URL + '/products/delete.php', {
            method:  'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body:    'product_id=' + id +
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
                    icon:  'success',
                    title: 'Deleted!',
                    text:  res.message,
                    timer: 1500,
                    showConfirmButton: false,
                    position: 'top-end',
                    toast: true,
                });
            } else {
                Swal.fire({
                    icon:  'error',
                    title: 'Cannot Delete',
                    text:  res.message,
                    confirmButtonColor: '#3730A3'
                });
            }
        });
    });
}


/* ── Categories: add ────────────────────────────────────── */
function addCategory() {
    const input = document.getElementById('newCategoryName');
    const name  = input.value.trim();
    if (!name) return;

    const fd = new FormData();
    fd.append('csrf_token', CATEGORIES_CSRF);
    fd.append('action', 'add');
    fd.append('name', name);

    fetch(APP_URL + '/products/categories.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (!res.success) {
                Swal.fire({ icon: 'error', title: 'Error', text: res.message });
                return;
            }
            document.getElementById('noCategoriesRow')?.remove();

            const li = document.createElement('li');
            li.className = 'list-group-item d-flex justify-content-between align-items-center';
            li.dataset.catId = res.id;
            li.innerHTML = '<span></span><button type="button" class="btn btn-sm btn-outline-danger border-0" title="Delete category"><i class="bi bi-trash3"></i></button>';
            li.querySelector('span').textContent = res.name;
            li.querySelector('button').addEventListener('click', () => deleteCategory(res.id, li.querySelector('button')));
            document.getElementById('categoryList').appendChild(li);

            // Keep the Add Product modal's category datalist and the
            // filter dropdown in sync without a full page reload.
            const opt = document.createElement('option');
            opt.value = res.name;
            document.getElementById('categoryList_datalist')?.appendChild(opt.cloneNode(true));
            document.getElementById('categoryFilterSelect')?.appendChild(opt);

            input.value = '';
        });
}


/* ── Categories: delete ─────────────────────────────────── */
function deleteCategory(id, btn) {
    Swal.fire({
        icon: 'warning',
        title: 'Delete this category?',
        text: 'Products already using it keep their category label as free text.',
        showCancelButton: true,
        confirmButtonColor: '#dc2626',
        confirmButtonText: 'Yes, delete',
        reverseButtons: true,
    }).then(r => {
        if (!r.isConfirmed) return;

        const fd = new FormData();
        fd.append('csrf_token', CATEGORIES_CSRF);
        fd.append('action', 'delete');
        fd.append('id', id);

        fetch(APP_URL + '/products/categories.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (!res.success) {
                    Swal.fire({ icon: 'error', title: 'Error', text: res.message });
                    return;
                }
                const li = btn.closest('li');
                const name = li.querySelector('span').textContent;
                li.remove();
                document.querySelectorAll('#categoryList_datalist option, #categoryFilterSelect option').forEach(o => {
                    if (o.value === name) o.remove();
                });
                if (!document.getElementById('categoryList').children.length) {
                    document.getElementById('categoryList').innerHTML =
                        '<li class="list-group-item text-muted small" id="noCategoriesRow">No categories yet — add one above.</li>';
                }
            });
    });
}
</script>


<?php require_once __DIR__ . '/../includes/footer.php'; ?>
