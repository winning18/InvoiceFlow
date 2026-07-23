<?php
/**
 * InvoiceFlow - Payments Index
 * File: InvoiceFlow/payments/index.php
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();

$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];

if (isSinglePlanAccount($accountId)) {
    setFlash('warning', 'Payments & analytics are a Business plan feature. Upgrade in Settings to unlock them.');
    redirect('/dashboard/index.php');
}

// Pagination
$perPage = 20;
$page    = max(1, (int)($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

// Search/filter
$search    = trim($_GET['search']  ?? '');
$method    = trim($_GET['method']  ?? '');
$dateFrom  = trim($_GET['from']    ?? '');
$dateTo    = trim($_GET['to']      ?? '');

$where  = ['p.account_id = :account_id'];
$params = [':account_id' => $accountId];

if ($search !== '') {
    $where[]          = "(i.invoice_number LIKE :search OR c.name LIKE :search2 OR p.reference LIKE :search3)";
    $params[':search']  = "%$search%";
    $params[':search2'] = "%$search%";
    $params[':search3'] = "%$search%";
}
if ($method !== '') {
    $where[]           = "p.method = :method";
    $params[':method'] = $method;
}
if ($dateFrom !== '') {
    $where[]            = "p.payment_date >= :from";
    $params[':from']    = $dateFrom;
}
if ($dateTo !== '') {
    $where[]          = "p.payment_date <= :to";
    $params[':to']    = $dateTo;
}

$whereStr = implode(' AND ', $where);

$total = $db->prepare("
    SELECT COUNT(*) FROM payments p
    JOIN invoices i ON i.id = p.invoice_id
    JOIN customers c ON c.id = i.customer_id
    WHERE $whereStr
");
$total->execute($params);
$totalRows  = (int)$total->fetchColumn();
$totalPages = max(1, ceil($totalRows / $perPage));

$stmt = $db->prepare("
    SELECT p.*,
           i.invoice_number, i.total AS invoice_total, i.status AS invoice_status,
           c.name AS customer_name, c.company AS customer_company,
           u.name AS recorded_by_name
    FROM payments p
    JOIN invoices  i ON i.id = p.invoice_id
    JOIN customers c ON c.id = i.customer_id
    LEFT JOIN users u ON u.id = p.recorded_by
    WHERE $whereStr
    ORDER BY p.payment_date DESC, p.id DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit',  $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset,  PDO::PARAM_INT);
$stmt->execute();
$payments = $stmt->fetchAll();

// Total amount in current filter
$sumStmt = $db->prepare("
    SELECT COALESCE(SUM(p.amount),0) FROM payments p
    JOIN invoices i ON i.id = p.invoice_id
    JOIN customers c ON c.id = i.customer_id
    WHERE $whereStr
");
$sumStmt->execute($params);
$totalAmount = (float)$sumStmt->fetchColumn();

$methodLabels = [
    'cash'=>'Cash','bank_transfer'=>'Bank Transfer','credit_card'=>'Credit Card',
    'paypal'=>'PayPal','cheque'=>'Cheque','crypto'=>'Crypto','other'=>'Other',
];
$methodIcons = [
    'cash'=>'bi-cash','bank_transfer'=>'bi-bank','credit_card'=>'bi-credit-card',
    'paypal'=>'bi-paypal','cheque'=>'bi-journal-check','crypto'=>'bi-currency-bitcoin','other'=>'bi-three-dots',
];

$pageTitle = 'Payments';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
  <div>
    <h4 class="mb-0 fw-bold">Payments</h4>
    <p class="text-muted small mb-0"><?= number_format($totalRows) ?> payment<?= $totalRows !== 1 ? 's' : '' ?> &middot; Total: <strong><?= formatCurrency($totalAmount) ?></strong></p>
  </div>
</div>

<!-- Filters -->
<div class="card border-0 shadow-sm mb-4">
  <div class="card-body py-3">
    <form method="GET" class="row g-2 align-items-end">
      <div class="col-md-3">
        <input type="text" name="search" class="form-control form-control-sm"
               placeholder="Invoice #, customer, reference…"
               value="<?= e($search) ?>">
      </div>
      <div class="col-md-2">
        <select name="method" class="form-select form-select-sm">
          <option value="">All Methods</option>
          <?php foreach ($methodLabels as $k => $v): ?>
          <option value="<?= $k ?>" <?= $method === $k ? 'selected' : '' ?>><?= $v ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <input type="date" name="from" class="form-control form-control-sm" value="<?= e($dateFrom) ?>" placeholder="From">
      </div>
      <div class="col-md-2">
        <input type="date" name="to" class="form-control form-control-sm" value="<?= e($dateTo) ?>" placeholder="To">
      </div>
      <div class="col-auto">
        <button class="btn btn-primary btn-sm px-3"><i class="bi bi-funnel me-1"></i>Filter</button>
        <a href="<?= APP_URL ?>/payments/index.php" class="btn btn-outline-secondary btn-sm">Clear</a>
      </div>
    </form>
  </div>
</div>

<!-- Table -->
<div class="card border-0 shadow-sm">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th class="ps-3">Date</th>
            <th>Invoice</th>
            <th>Customer</th>
            <th>Method</th>
            <th>Reference</th>
            <th class="text-end">Amount</th>
            <th class="text-end pe-3">Recorded By</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$payments): ?>
          <tr><td colspan="7" class="text-center text-muted py-5">
            <i class="bi bi-inbox fs-3 d-block mb-2"></i>No payments found.
          </td></tr>
          <?php else: foreach ($payments as $p): ?>
          <tr>
            <td class="ps-3 text-nowrap">
              <?= date('M d, Y', strtotime($p['payment_date'])) ?>
            </td>
            <td>
              <a href="<?= APP_URL ?>/invoices/view.php?id=<?= $p['invoice_id'] ?>"
                 class="fw-semibold text-decoration-none">
                #<?= e($p['invoice_number']) ?>
              </a>
            </td>
            <td>
              <div class="fw-semibold small"><?= e($p['customer_name']) ?></div>
              <?php if ($p['customer_company']): ?>
              <div class="text-muted x-small"><?= e($p['customer_company']) ?></div>
              <?php endif; ?>
            </td>
            <td>
              <span class="badge rounded-pill bg-light text-dark border">
                <i class="bi <?= $methodIcons[$p['method']] ?? 'bi-three-dots' ?> me-1"></i>
                <?= $methodLabels[$p['method']] ?? $p['method'] ?>
              </span>
            </td>
            <td class="text-muted small"><?= $p['reference'] ? e($p['reference']) : '—' ?></td>
            <td class="text-end fw-bold text-success"><?= formatCurrency($p['amount']) ?></td>
            <td class="text-end pe-3 text-muted small"><?= e($p['recorded_by_name'] ?? '—') ?></td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php if ($totalPages > 1): ?>
  <div class="card-footer bg-white border-0 d-flex justify-content-between align-items-center py-3 px-3">
    <small class="text-muted">Page <?= $page ?> of <?= $totalPages ?></small>
    <nav>
      <ul class="pagination pagination-sm mb-0">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
        <li class="page-item <?= $i === $page ? 'active' : '' ?>">
          <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page'=>$i])) ?>"><?= $i ?></a>
        </li>
        <?php endfor; ?>
      </ul>
    </nav>
  </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
