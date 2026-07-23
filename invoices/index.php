<?php
/**
 * InvoiceFlow - Invoice List
 * File: InvoiceFlow/invoices/index.php
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();

$pageTitle = 'Invoices';
$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];

// ── Filters ───────────────────────────────────────────────────
$search     = trim($_GET['search']      ?? '');
$status     = trim($_GET['status']      ?? '');
$customerId = (int) ($_GET['customer_id'] ?? 0);
$dateFrom   = trim($_GET['date_from']   ?? '');
$dateTo     = trim($_GET['date_to']     ?? '');
$page       = max(1, (int)($_GET['page'] ?? 1));
$limit      = ROWS_PER_PAGE;
$offset     = ($page - 1) * $limit;

// Build WHERE
$where  = "WHERE i.account_id = :account_id";
$params = [':account_id' => $accountId];

if ($search !== '') {
    $where .= " AND (i.invoice_number LIKE :s1
                  OR c.name           LIKE :s2
                  OR c.company        LIKE :s3)";
    $s = '%' . $search . '%';
    $params += [':s1'=>$s, ':s2'=>$s, ':s3'=>$s];
}
if ($status !== '') {
    $where .= " AND i.status = :status";
    $params[':status'] = $status;
}
if ($customerId > 0) {
    $where .= " AND i.customer_id = :cid";
    $params[':cid'] = $customerId;
}
if ($dateFrom !== '') {
    $where .= " AND i.issue_date >= :date_from";
    $params[':date_from'] = $dateFrom;
}
if ($dateTo !== '') {
    $where .= " AND i.issue_date <= :date_to";
    $params[':date_to'] = $dateTo;
}

// KPI totals (unfiltered, this account only)
$kpiStmt = $db->prepare("
    SELECT
        COUNT(*)                              AS total,
        SUM(status = 'paid')                  AS paid,
        SUM(status IN ('sent','partial'))     AS pending,
        SUM(status = 'overdue')               AS overdue,
        COALESCE(SUM(total),0)                AS total_value,
        COALESCE(SUM(
            CASE WHEN status = 'paid'
            THEN total ELSE 0 END),0)         AS paid_value,
        COALESCE(SUM(balance_due),0)          AS outstanding
    FROM invoices
    WHERE account_id = :aid
");
$kpiStmt->execute([':aid' => $accountId]);
$kpi = $kpiStmt->fetch();

// Count
$countStmt = $db->prepare(
    "SELECT COUNT(*) FROM invoices i
     JOIN customers c ON c.id = i.customer_id $where"
);
$countStmt->execute($params);
$totalRows  = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $limit));
$page       = min($page, $totalPages);

// Fetch
$params[':limit']  = $limit;
$params[':offset'] = $offset;
$stmt = $db->prepare("
    SELECT i.*, c.name AS customer_name, c.company
    FROM   invoices i
    JOIN   customers c ON c.id = i.customer_id
    $where
    ORDER  BY i.created_at DESC
    LIMIT  :limit OFFSET :offset
");
$stmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
foreach ($params as $k => $v) {
    if (!in_array($k, [':limit',':offset'])) $stmt->bindValue($k, $v);
}
$stmt->execute();
$invoices = $stmt->fetchAll();

// Lifecycle order (draft → sent → partial → overdue → paid), not
// alphabetical — 'cancelled' is a terminal side-state, appended last.
$statuses = [...getStatusLifecycleOrder(), 'cancelled'];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- ── KPI STRIP ─────────────────────────────────────────── -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 text-center py-3">
            <div class="fs-3 fw-bold text-primary">
                <?= number_format((int)$kpi['total']) ?>
            </div>
            <div class="text-muted small">Total Invoices</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 text-center py-3">
            <div class="fs-3 fw-bold text-success">
                <?= formatCurrency((float)$kpi['paid_value']) ?>
            </div>
            <div class="text-muted small">
                Collected
                <span class="badge bg-success-subtle text-success rounded-pill ms-1">
                    <?= (int)$kpi['paid'] ?>
                </span>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 text-center py-3">
            <div class="fs-3 fw-bold text-warning">
                <?= formatCurrency((float)$kpi['outstanding']) ?>
            </div>
            <div class="text-muted small">
                Outstanding
                <span class="badge bg-warning-subtle text-warning rounded-pill ms-1">
                    <?= (int)$kpi['pending'] ?>
                </span>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 text-center py-3">
            <div class="fs-3 fw-bold text-danger">
                <?= number_format((int)$kpi['overdue']) ?>
            </div>
            <div class="text-muted small">Overdue</div>
        </div>
    </div>
</div>

<!-- ── PAGE HEADER ───────────────────────────────────────── -->
<div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
    <div>
        <h5 class="fw-bold mb-0">Invoices</h5>
        <p class="text-muted small mb-0">
            <?= number_format($totalRows) ?>
            invoice<?= $totalRows !== 1 ? 's' : '' ?> found
        </p>
    </div>
    <?php if (!empty($subscriptionExpired)): ?>
    <a href="<?= APP_URL ?>/settings/index.php" class="btn btn-outline-danger rounded-3"
       title="Your subscription has expired — renew to create new invoices">
        <i class="bi bi-exclamation-triangle me-1"></i> Renew to Create
    </a>
    <?php elseif (!empty($invoiceLimitReached)): ?>
    <a href="<?= APP_URL ?>/settings/index.php#tabSubscription" class="btn btn-outline-warning rounded-3"
       title="You've reached your plan's invoice limit — upgrade to create more">
        <i class="bi bi-arrow-up-circle me-1"></i> Upgrade to Create
    </a>
    <?php else: ?>
    <a href="<?= APP_URL ?>/invoices/create.php"
       class="btn btn-primary rounded-3">
        <i class="bi bi-plus-lg me-1"></i> New Invoice
    </a>
    <?php endif; ?>
</div>

<!-- ── FILTERS ───────────────────────────────────────────── -->
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-3">
        <form method="GET" class="row g-2 align-items-center">
            <div class="col-12 col-md-4">
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0">
                        <i class="bi bi-search text-muted"></i>
                    </span>
                    <input type="text" name="search"
                           class="form-control border-start-0 ps-0"
                           placeholder="Search invoice #, customer..."
                           value="<?= e($search) ?>">
                </div>
            </div>
            <div class="col-6 col-md-2">
                <select name="status" class="form-select">
                    <option value="">All Status</option>
                    <?php foreach ($statuses as $s): ?>
                    <option value="<?= $s ?>"
                        <?= $status === $s ? 'selected' : '' ?>>
                        <?= ucfirst($s) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <input type="date" name="date_from"
                       class="form-control"
                       value="<?= e($dateFrom) ?>"
                       placeholder="From">
            </div>
            <div class="col-6 col-md-2">
                <input type="date" name="date_to"
                       class="form-control"
                       value="<?= e($dateTo) ?>"
                       placeholder="To">
            </div>
            <div class="col-6 col-md-1">
                <button type="submit"
                        class="btn btn-primary w-100 rounded-3">
                    <i class="bi bi-funnel"></i>
                </button>
            </div>
            <?php if ($search||$status||$dateFrom||$dateTo||$customerId): ?>
            <div class="col-auto">
                <a href="<?= APP_URL ?>/invoices/index.php"
                   class="btn btn-light rounded-3 border">
                    <i class="bi bi-x-lg"></i>
                </a>
            </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- ── STATUS TABS ───────────────────────────────────────── -->
<div class="d-flex gap-2 mb-3 flex-wrap">
    <?php
    $tabCounts = [];
    foreach ($statuses as $s) {
        $r = $db->prepare(
            "SELECT COUNT(*) FROM invoices WHERE account_id = :aid AND status = :s"
        );
        $r->execute([':aid' => $accountId, ':s' => $s]);
        $tabCounts[$s] = (int) $r->fetchColumn();
    }
    $tabColors = [
        'draft'     => 'secondary',
        'sent'      => 'primary',
        'paid'      => 'success',
        'partial'   => 'info',
        'overdue'   => 'danger',
        'cancelled' => 'dark',
    ];
    ?>
    <a href="?status=&search=<?= urlencode($search) ?>"
       class="btn btn-sm rounded-3 <?= $status==='' ? 'btn-dark' : 'btn-light border' ?>">
        All
        <span class="badge bg-white text-dark ms-1 rounded-pill">
            <?= number_format((int)$kpi['total']) ?>
        </span>
    </a>
    <?php foreach ($statuses as $s): ?>
    <a href="?status=<?= $s ?>&search=<?= urlencode($search) ?>"
       class="btn btn-sm rounded-3
              <?= $status===$s
                  ? 'btn-'.$tabColors[$s]
                  : 'btn-light border' ?>">
        <?= ucfirst($s) ?>
        <span class="badge bg-white text-dark ms-1 rounded-pill">
            <?= $tabCounts[$s] ?>
        </span>
    </a>
    <?php endforeach; ?>
</div>

<!-- ── INVOICES TABLE ────────────────────────────────────── -->
<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body px-0 pb-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-4 small text-muted text-uppercase fw-semibold">
                            Invoice #
                        </th>
                        <th class="small text-muted text-uppercase fw-semibold">
                            Customer
                        </th>
                        <th class="small text-muted text-uppercase fw-semibold">
                            Issue Date
                        </th>
                        <th class="small text-muted text-uppercase fw-semibold">
                            Due Date
                        </th>
                        <th class="small text-muted text-uppercase fw-semibold">
                            Amount
                        </th>
                        <th class="small text-muted text-uppercase fw-semibold">
                            Balance Due
                        </th>
                        <th class="small text-muted text-uppercase fw-semibold">
                            Status
                        </th>
                        <th class="pe-4 small text-muted text-uppercase fw-semibold"
                            style="width:130px;">
                            Actions
                        </th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($invoices)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-5 text-muted">
                            <i class="bi bi-receipt fs-1 d-block mb-2 opacity-50"></i>
                            No invoices found.
                            <a href="<?= APP_URL ?>/invoices/create.php">
                                Create your first invoice
                            </a>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($invoices as $inv): ?>
                    <?php
                        $isOverdue = (
                            !in_array($inv['status'], ['paid','cancelled']) &&
                            strtotime($inv['due_date']) < time()
                        );
                    ?>
                    <tr>
                        <td class="ps-4">
                            <a href="<?= APP_URL ?>/invoices/view.php?id=<?= $inv['id'] ?>"
                               class="fw-semibold text-decoration-none">
                                <?= e($inv['invoice_number']) ?>
                            </a>
                        </td>
                        <td>
                            <div class="fw-medium small">
                                <?= e($inv['customer_name']) ?>
                            </div>
                            <?php if ($inv['company']): ?>
                            <div class="text-muted x-small">
                                <?= e($inv['company']) ?>
                            </div>
                            <?php endif; ?>
                        </td>
                        <td class="small">
                            <?= formatDate($inv['issue_date']) ?>
                        </td>
                        <td class="small <?= $isOverdue
                            ? 'text-danger fw-semibold' : '' ?>">
                            <?= formatDate($inv['due_date']) ?>
                            <?php if ($isOverdue): ?>
                            <div class="x-small text-danger">Overdue</div>
                            <?php endif; ?>
                        </td>
                        <td class="fw-semibold small">
                            <?= formatCurrency((float)$inv['total']) ?>
                        </td>
                        <td class="small <?= (float)$inv['balance_due'] > 0
                            ? 'text-danger fw-semibold' : 'text-success' ?>">
                            <?= formatCurrency((float)$inv['balance_due']) ?>
                        </td>
                        <td><?= statusBadgeHtml($inv['status'], (float)$inv['amount_paid'], (float)$inv['total'], $inv['currency']) ?></td>
                        <td class="pe-4">
                            <a href="<?= APP_URL ?>/invoices/view.php?id=<?= $inv['id'] ?>"
                               class="btn btn-sm btn-light rounded-3 me-1"
                               title="View">
                                <i class="bi bi-eye"></i>
                            </a>
                            <a href="<?= APP_URL ?>/invoices/edit.php?id=<?= $inv['id'] ?>"
                               class="btn btn-sm btn-light rounded-3 me-1"
                               title="Edit">
                                <i class="bi bi-pencil"></i>
                            </a>
                            <button class="btn btn-sm btn-light rounded-3 text-danger"
                                    title="Delete"
                                    onclick="deleteInvoice(
                                        <?= $inv['id'] ?>,
                                        '<?= e(addslashes($inv['invoice_number'])) ?>')">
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
                Showing <?= $offset + 1 ?>–<?= min($offset+$limit,$totalRows) ?>
                of <?= number_format($totalRows) ?> invoices
            </small>
            <nav>
                <ul class="pagination pagination-sm mb-0 gap-1">
                    <li class="page-item <?= $page<=1?'disabled':'' ?>">
                        <a class="page-link rounded-3"
                           href="?page=<?= $page-1 ?>&status=<?= urlencode($status) ?>&search=<?= urlencode($search) ?>">
                            <i class="bi bi-chevron-left"></i>
                        </a>
                    </li>
                    <?php for ($p=1;$p<=$totalPages;$p++): ?>
                    <li class="page-item <?= $p===$page?'active':'' ?>">
                        <a class="page-link rounded-3"
                           href="?page=<?= $p ?>&status=<?= urlencode($status) ?>&search=<?= urlencode($search) ?>">
                            <?= $p ?>
                        </a>
                    </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page>=$totalPages?'disabled':'' ?>">
                        <a class="page-link rounded-3"
                           href="?page=<?= $page+1 ?>&status=<?= urlencode($status) ?>&search=<?= urlencode($search) ?>">
                            <i class="bi bi-chevron-right"></i>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
const APP_URL = '<?= APP_URL ?>';

function deleteInvoice(id, number) {
    Swal.fire({
        icon: 'warning',
        title: 'Delete Invoice?',
        html: `Are you sure you want to delete invoice
               <strong>${number}</strong>?
               <br><small class="text-muted">
               This will also delete all line items.</small>`,
        showCancelButton:  true,
        confirmButtonColor:'#dc3545',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Yes, Delete',
        reverseButtons:    true,
    }).then(r => {
        if (!r.isConfirmed) return;
        fetch(APP_URL + '/invoices/delete.php', {
            method:  'POST',
            headers: {'Content-Type':'application/x-www-form-urlencoded'},
            body:    'invoice_id=' + id +
                     '&csrf_token=<?= csrfToken() ?>'
        })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                Swal.fire({
                    icon: 'success', title: 'Deleted!',
                    text: res.message,
                    timer: 1500, showConfirmButton: false,
                    position: 'top-end', toast: true,
                }).then(() => location.reload());
            } else {
                Swal.fire({icon:'error', title:'Error',
                    text: res.message,
                    confirmButtonColor:'#3730A3'});
            }
        });
    });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>