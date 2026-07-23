<?php
/**
 * InvoiceFlow - Reports AJAX Data Endpoint
 * File: InvoiceFlow/reports/data.php
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}
if (isSinglePlanAccount((int) $_SESSION['account_id'])) {
    echo json_encode(['success' => false, 'message' => 'Reports & analytics are a Business plan feature.']);
    exit;
}

// JS sends csrf_token (with underscore) — match it here
if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Security token invalid.']);
    exit;
}

$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];
$preset    = $_POST['preset'] ?? 'year';

// ── Date Range ────────────────────────────────────────────────
switch ($preset) {
    case 'month':
        $dateFrom = date('Y-m-01');
        $dateTo   = date('Y-m-t');
        break;
    case 'quarter':
        $dateFrom = date('Y-m-d', strtotime('-3 months'));
        $dateTo   = date('Y-m-d');
        break;
    case 'custom':
        $dateFrom = $_POST['date_from'] ?? '';
        $dateTo   = $_POST['date_to']   ?? '';
        if (!$dateFrom) $dateFrom = date('Y-01-01');
        if (!$dateTo)   $dateTo   = date('Y-m-d');
        break;
    default: // year
        $dateFrom = date('Y-01-01');
        $dateTo   = date('Y-12-31');
}

// ── KPI Cards ─────────────────────────────────────────────────
$kpi = $db->prepare("
    SELECT
        COALESCE(SUM(CASE WHEN status = 'paid' THEN total ELSE 0 END), 0)
            AS total_revenue,

        COALESCE(SUM(CASE WHEN status NOT IN ('paid','cancelled','voided') THEN balance_due ELSE 0 END), 0)
            AS total_outstanding,

        COALESCE(SUM(CASE WHEN status = 'overdue' THEN balance_due ELSE 0 END), 0)
            AS total_overdue,

        COUNT(CASE WHEN status NOT IN ('draft','cancelled','voided') THEN 1 END)
            AS invoices_sent,

        COALESCE(AVG(CASE WHEN status NOT IN ('draft','cancelled','voided') THEN total END), 0)
            AS avg_invoice,

        COALESCE(
            SUM(CASE WHEN status = 'paid' THEN total ELSE 0 END) /
            NULLIF(SUM(CASE WHEN status NOT IN ('draft','cancelled','voided') THEN total ELSE 0 END), 0)
            * 100
        , 0) AS collection_rate

    FROM invoices
    WHERE account_id = :aid AND issue_date BETWEEN :from AND :to
");
$kpi->execute([':aid' => $accountId, ':from' => $dateFrom, ':to' => $dateTo]);
$kpiData = $kpi->fetch(PDO::FETCH_ASSOC);

// ── Monthly Revenue (last 12 months, fixed window) ────────────
$monthly = $db->prepare("
    SELECT
        DATE_FORMAT(issue_date, '%Y-%m')  AS month,
        DATE_FORMAT(issue_date, '%b %Y')  AS label,
        COALESCE(SUM(CASE WHEN status = 'paid' THEN total ELSE 0 END), 0)
            AS revenue,
        COALESCE(SUM(CASE WHEN status NOT IN ('cancelled','voided','draft') THEN total ELSE 0 END), 0)
            AS billed
    FROM invoices
    WHERE account_id = :aid AND issue_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(issue_date, '%Y-%m')
    ORDER BY month ASC
");
$monthly->execute([':aid' => $accountId]);
$monthlyData = $monthly->fetchAll(PDO::FETCH_ASSOC);

// ── Invoice Status Breakdown ───────────────────────────────────
$status = $db->prepare("
    SELECT status, COUNT(*) AS cnt, COALESCE(SUM(total), 0) AS total
    FROM invoices
    WHERE account_id = :aid AND issue_date BETWEEN :from AND :to
      AND status NOT IN ('voided')
    GROUP BY status
");
$status->execute([':aid' => $accountId, ':from' => $dateFrom, ':to' => $dateTo]);
$statusData = $status->fetchAll(PDO::FETCH_ASSOC);

// ── Top Products / Services ───────────────────────────────────
$products = $db->prepare("
    SELECT
        COALESCE(p.name, ii.description, 'Unknown') AS product,
        SUM(ii.quantity)                             AS qty,
        SUM(ii.total)                                AS revenue
    FROM invoice_items ii
    LEFT JOIN products p ON p.id  = ii.product_id
    JOIN  invoices     i ON i.id  = ii.invoice_id
    WHERE i.account_id = :aid AND i.issue_date BETWEEN :from AND :to
      AND i.status NOT IN ('cancelled','draft','voided')
    GROUP BY COALESCE(p.name, ii.description)
    ORDER BY revenue DESC
    LIMIT 8
");
$products->execute([':aid' => $accountId, ':from' => $dateFrom, ':to' => $dateTo]);
$productsData = $products->fetchAll(PDO::FETCH_ASSOC);

// ── Top Customers ─────────────────────────────────────────────
$customers = $db->prepare("
    SELECT
        c.name    AS customer,
        c.company AS company,
        COUNT(i.id)                                                          AS invoice_count,
        COALESCE(SUM(i.total), 0)                                            AS total_billed,
        COALESCE(SUM(CASE WHEN i.status = 'paid' THEN i.total ELSE 0 END), 0) AS total_paid
    FROM invoices  i
    JOIN customers c ON c.id = i.customer_id
    WHERE i.account_id = :aid AND i.issue_date BETWEEN :from AND :to
      AND i.status NOT IN ('cancelled','voided')
    GROUP BY c.id
    ORDER BY total_billed DESC
    LIMIT 8
");
$customers->execute([':aid' => $accountId, ':from' => $dateFrom, ':to' => $dateTo]);
$customersData = $customers->fetchAll(PDO::FETCH_ASSOC);

// ── Payment Methods ───────────────────────────────────────────
$methods = $db->prepare("
    SELECT
        p.method,
        COUNT(*)                   AS cnt,
        COALESCE(SUM(p.amount), 0) AS total
    FROM payments  p
    JOIN invoices  i ON i.id = p.invoice_id
    WHERE p.account_id = :aid AND p.payment_date BETWEEN :from AND :to
      AND i.status != 'voided'
    GROUP BY p.method
    ORDER BY total DESC
");
$methods->execute([':aid' => $accountId, ':from' => $dateFrom, ':to' => $dateTo]);
$methodsData = $methods->fetchAll(PDO::FETCH_ASSOC);

// ── Recent Payments ───────────────────────────────────────────
$recent = $db->prepare("
    SELECT
        p.amount,
        p.method,
        p.payment_date,
        i.invoice_number,
        c.name AS customer_name
    FROM payments  p
    JOIN invoices  i ON i.id = p.invoice_id
    JOIN customers c ON c.id = i.customer_id
    WHERE p.account_id = :aid AND p.payment_date BETWEEN :from AND :to
      AND i.status != 'voided'
    ORDER BY p.payment_date DESC
    LIMIT 10
");
$recent->execute([':aid' => $accountId, ':from' => $dateFrom, ':to' => $dateTo]);
$recentData = $recent->fetchAll(PDO::FETCH_ASSOC);

// ── Response ──────────────────────────────────────────────────
echo json_encode([
    'success'   => true,
    'date_from' => $dateFrom,
    'date_to'   => $dateTo,
    'kpi'       => $kpiData,
    'monthly'   => $monthlyData,
    'status'    => $statusData,
    'products'  => $productsData,
    'customers' => $customersData,
    'methods'   => $methodsData,
    'recent'    => $recentData,
]);