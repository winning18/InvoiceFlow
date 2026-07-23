<?php
/**
 * InvoiceFlow - Dashboard
 * File: InvoiceFlow/dashboard/index.php
 */
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../config/app.php';
requireLogin();

$pageTitle = 'Dashboard';
$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];

// ── KPI Stats ────────────────────────────────────────────────
$stmt = $db->prepare("SELECT COUNT(*) FROM invoices WHERE account_id = :aid");
$stmt->execute([':aid' => $accountId]);
$totalInvoices = (int) $stmt->fetchColumn();

$stmt = $db->prepare("SELECT COALESCE(SUM(total),0) FROM invoices WHERE account_id = :aid AND status = 'paid'");
$stmt->execute([':aid' => $accountId]);
$totalRevenue = (float) $stmt->fetchColumn();

$stmt = $db->prepare("
    SELECT COALESCE(SUM(balance_due),0) FROM invoices
    WHERE account_id = :aid AND status IN ('sent','partial','overdue')
");
$stmt->execute([':aid' => $accountId]);
$totalOutstanding = (float) $stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM customers WHERE account_id = :aid");
$stmt->execute([':aid' => $accountId]);
$totalCustomers = (int) $stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM products WHERE account_id = :aid AND is_active = 1");
$stmt->execute([':aid' => $accountId]);
$totalProducts = (int) $stmt->fetchColumn();

// ── Recent Invoices ──────────────────────────────────────────
$stmt = $db->prepare("
    SELECT  i.id,
            i.invoice_number,
            i.issue_date,
            i.due_date,
            i.total,
            i.amount_paid,
            i.currency,
            i.status,
            c.name AS customer_name
    FROM    invoices  i
    JOIN    customers c ON c.id = i.customer_id
    WHERE   i.account_id = :aid
    ORDER BY i.created_at DESC
    LIMIT 8
");
$stmt->execute([':aid' => $accountId]);
$recentInvoices = $stmt->fetchAll();

// ── Monthly Revenue Chart (last 6 months) ────────────────────
$stmt = $db->prepare("
    SELECT  DATE_FORMAT(issue_date, '%b %Y') AS month,
            COALESCE(SUM(total), 0)          AS revenue
    FROM    invoices
    WHERE   account_id = :aid
      AND   status     = 'paid'
      AND   issue_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(issue_date, '%Y%m')
    ORDER BY DATE_FORMAT(issue_date, '%Y%m') ASC
");
$stmt->execute([':aid' => $accountId]);
$revenueRows = $stmt->fetchAll();

// ── Invoice Status Distribution ───────────────────────────────
$stmt = $db->prepare("
    SELECT status, COUNT(*) AS cnt
    FROM   invoices
    WHERE  account_id = :aid
    GROUP  BY status
");
$stmt->execute([':aid' => $accountId]);
$statusRows = $stmt->fetchAll();

$chartMonths   = json_encode(array_column($revenueRows, 'month'));
$chartRevenue  = json_encode(array_map('floatval', array_column($revenueRows, 'revenue')));
$chartStatuses = json_encode(array_column($statusRows, 'status'));
$chartCounts   = json_encode(array_map('intval', array_column($statusRows, 'cnt')));

require_once __DIR__ . '/../includes/header.php';

?>

<!-- ── KPI CARDS ─────────────────────────────────────────── -->
<div class="row g-3 mb-4">

    <!-- Total Invoices -->
    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body p-3 p-xl-4">
                <div class="d-flex align-items-start justify-content-between mb-3">
                    <div class="rounded-3 p-3 bg-primary-subtle">
                        <i class="bi bi-file-earmark-text-fill text-primary fs-4"></i>
                    </div>
                    <span class="badge bg-primary-subtle text-primary rounded-pill x-small">
                        All Time
                    </span>
                </div>
                <h3 class="fw-bold mb-1"><?= number_format($totalInvoices) ?></h3>
                <p class="text-muted small mb-0">
                    <i class="fa-solid fa-file-invoice me-1"></i> Total Invoices
                </p>
            </div>
        </div>
    </div>

    <!-- Total Revenue -->
    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body p-3 p-xl-4">
                <div class="d-flex align-items-start justify-content-between mb-3">
                    <div class="rounded-3 p-3 bg-success-subtle">
                        <i class="bi bi-cash-coin text-success fs-4"></i>
                    </div>
                    <span class="badge bg-success-subtle text-success rounded-pill x-small">
                        Paid
                    </span>
                </div>
                <h3 class="fw-bold mb-1"><?= formatCurrency($totalRevenue) ?></h3>
                <p class="text-muted small mb-0">
                    <i class="fa-solid fa-circle-dollar-to-slot me-1"></i> Total Revenue
                </p>
            </div>
        </div>
    </div>

    <!-- Outstanding -->
    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body p-3 p-xl-4">
                <div class="d-flex align-items-start justify-content-between mb-3">
                    <div class="rounded-3 p-3 bg-warning-subtle">
                        <i class="bi bi-hourglass-split text-warning fs-4"></i>
                    </div>
                    <span class="badge bg-warning-subtle text-warning rounded-pill x-small">
                        Pending
                    </span>
                </div>
                <h3 class="fw-bold mb-1"><?= formatCurrency($totalOutstanding) ?></h3>
                <p class="text-muted small mb-0">
                    <i class="fa-solid fa-clock me-1"></i> Outstanding
                </p>
            </div>
        </div>
    </div>

    <!-- Customers -->
    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body p-3 p-xl-4">
                <div class="d-flex align-items-start justify-content-between mb-3">
                    <div class="rounded-3 p-3 bg-info-subtle">
                        <i class="bi bi-people-fill text-info fs-4"></i>
                    </div>
                    <span class="badge bg-info-subtle text-info rounded-pill x-small">
                        Active
                    </span>
                </div>
                <h3 class="fw-bold mb-1"><?= number_format($totalCustomers) ?></h3>
                <p class="text-muted small mb-0">
                    <i class="fa-solid fa-users me-1"></i> Customers
                </p>
            </div>
        </div>
    </div>

    <!-- Products -->
    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body p-3 p-xl-4">
                <div class="d-flex align-items-start justify-content-between mb-3">
                    <div class="rounded-3 p-3"
                         style="background:rgba(67, 56, 202,0.12);">
                        <i class="bi bi-box-seam-fill fs-4"
                           style="color:#4338CA;"></i>
                    </div>
                    <span class="badge rounded-pill x-small"
                          style="background:rgba(67, 56, 202,0.12);color:#4338CA;">
                        Active
                    </span>
                </div>
                <h3 class="fw-bold mb-1"><?= number_format($totalProducts) ?></h3>
                <p class="text-muted small mb-0">
                    <i class="fa-solid fa-boxes-stacked me-1"></i> Products
                </p>
            </div>
        </div>
    </div>

</div>

<!-- ── CHARTS ─────────────────────────────────────────────── -->
<div class="row g-3 mb-4">

    <div class="col-12 col-xl-8">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-header bg-transparent border-0 pt-4 px-4">
                <div class="d-flex justify-content-between align-items-center">
                    <h6 class="fw-semibold mb-0">Revenue Overview</h6>
                    <small class="text-muted">Last 6 months</small>
                </div>
            </div>
            <div class="card-body px-4 pb-4">
                <canvas id="revenueChart" height="110"></canvas>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-4">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-header bg-transparent border-0 pt-4 px-4">
                <h6 class="fw-semibold mb-0">Invoice Status</h6>
            </div>
            <div class="card-body d-flex align-items-center
                        justify-content-center px-4 pb-4">
                <?php if (empty($statusRows)): ?>
                    <p class="text-muted small">No data yet.</p>
                <?php else: ?>
                    <canvas id="statusChart" height="220"></canvas>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<!-- ── RECENT INVOICES ────────────────────────────────────── -->
<div class="card border-0 shadow-sm rounded-4">
    <div class="card-header bg-transparent border-0 pt-4 px-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h6 class="fw-semibold mb-0">Recent Invoices</h6>
            <?php if (!empty($subscriptionExpired)): ?>
            <a href="<?= APP_URL ?>/settings/index.php" class="btn btn-sm btn-outline-danger rounded-3"
               title="Your subscription has expired — renew to create new invoices">
                <i class="bi bi-exclamation-triangle me-1"></i> Renew to Create
            </a>
            <?php elseif (!empty($invoiceLimitReached)): ?>
            <a href="<?= APP_URL ?>/settings/index.php#tabSubscription" class="btn btn-sm btn-outline-warning rounded-3"
               title="You've reached your plan's invoice limit — upgrade to create more">
                <i class="bi bi-arrow-up-circle me-1"></i> Upgrade to Create
            </a>
            <?php else: ?>
            <a href="<?= APP_URL ?>/invoices/create.php"
               class="btn btn-sm btn-primary rounded-3">
                <i class="bi bi-plus-lg me-1"></i> New Invoice
            </a>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body px-0 pb-2">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-4 small text-muted text-uppercase fw-semibold">Invoice #</th>
                        <th class="small text-muted text-uppercase fw-semibold">Customer</th>
                        <th class="small text-muted text-uppercase fw-semibold">Issued</th>
                        <th class="small text-muted text-uppercase fw-semibold">Due</th>
                        <th class="small text-muted text-uppercase fw-semibold">Amount</th>
                        <th class="small text-muted text-uppercase fw-semibold">Status</th>
                        <th class="pe-4 small text-muted text-uppercase fw-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($recentInvoices)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-5">
                            <i class="bi bi-inbox fs-1 d-block mb-2 opacity-50"></i>
                            No invoices yet —
                            <a href="<?= APP_URL ?>/invoices/create.php">
                                create your first one
                            </a>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recentInvoices as $inv): ?>
                    <tr>
                        <td class="ps-4 fw-semibold">
                            <a href="<?= APP_URL ?>/invoices/view.php?id=<?= (int)$inv['id'] ?>"
                               class="text-decoration-none">
                                <?= e($inv['invoice_number']) ?>
                            </a>
                        </td>
                        <td><?= e($inv['customer_name']) ?></td>
                        <td><?= formatDate($inv['issue_date']) ?></td>
                        <td class="<?= (strtotime($inv['due_date']) < time() && !in_array($inv['status'], ['paid','cancelled'])) ? 'text-danger fw-semibold' : '' ?>">
                            <?= formatDate($inv['due_date']) ?>
                        </td>
                        <td class="fw-semibold"><?= formatCurrency((float)$inv['total']) ?></td>
                        <td><?= statusBadgeHtml($inv['status'], (float)$inv['amount_paid'], (float)$inv['total'], $inv['currency']) ?></td>
                        <td class="pe-4">
                            <a href="<?= APP_URL ?>/invoices/view.php?id=<?= (int)$inv['id'] ?>"
                               class="btn btn-sm btn-light rounded-3 me-1" title="View">
                                <i class="bi bi-eye"></i>
                            </a>
                            <a href="<?= APP_URL ?>/invoices/edit.php?id=<?= (int)$inv['id'] ?>"
                               class="btn btn-sm btn-light rounded-3" title="Edit">
                                <i class="bi bi-pencil"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ── CHART.JS ───────────────────────────────────────────── -->
<script>
(function () {
    'use strict';

    // Chart.js draws to <canvas>, which CSS cannot theme — colors are
    // read from the current token values once, at chart-creation time.
    const rootStyle = getComputedStyle(document.documentElement);
    const tok = name => rootStyle.getPropertyValue(name).trim();
    const gridColor = tok('--color-border');
    const tickColor = tok('--color-text-secondary');

    const revCtx = document.getElementById('revenueChart');
    if (revCtx) {
        new Chart(revCtx, {
            type: 'bar',
            data: {
                labels: <?= $chartMonths ?>,
                datasets: [{
                    label: 'Revenue',
                    data:  <?= $chartRevenue ?>,
                    backgroundColor: 'rgba(55, 48, 163,0.85)',
                    borderRadius: 8,
                    borderSkipped: false,
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { color: gridColor },
                        ticks: { color: tickColor, callback: v => '$' + v.toLocaleString() }
                    },
                    x: { grid: { display: false } }
                }
            }
        });
    }

    const stsCtx = document.getElementById('statusChart');
    if (stsCtx) {
        const colorMap = {
            draft:     tok('--color-status-draft'),
            sent:      tok('--color-status-sent'),
            partial:   tok('--color-status-partial'),
            overdue:   tok('--color-status-overdue'),
            paid:      tok('--color-status-paid'),
            cancelled: tok('--color-status-draft'),
        };
        const labels = <?= $chartStatuses ?>;
        new Chart(stsCtx, {
            type: 'doughnut',
            data: {
                labels: labels.map(s => s.charAt(0).toUpperCase() + s.slice(1)),
                datasets: [{
                    data: <?= $chartCounts ?>,
                    backgroundColor: labels.map(s => colorMap[s] ?? '#999'),
                    borderWidth: 3,
                    borderColor: tok('--color-surface'),
                    hoverOffset: 8,
                }]
            },
            options: {
                cutout: '68%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { usePointStyle: true, padding: 14 }
                    }
                }
            }
        });
    }
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>