<?php
/**
 * InvoiceFlow – PDF Generator
 * File: InvoiceFlow/invoices/pdf.php
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/payment_token.php';

use Dompdf\Dompdf;
use Dompdf\Options;

requireLogin();

$invoiceId = (int) ($_GET['id'] ?? 0);
if ($invoiceId <= 0) {
    setFlash('danger', 'Invalid invoice ID.');
    redirect('/invoices/index.php');
}

$db   = Database::getInstance();
$stmt = $db->prepare("
    SELECT i.*,
           c.name    AS customer_name,
           c.company AS customer_company,
           c.email   AS customer_email,
           c.phone   AS customer_phone,
           c.address AS customer_address,
           c.city    AS customer_city,
           c.state   AS customer_state,
           c.zip     AS customer_zip,
           c.country AS customer_country
    FROM invoices i
    JOIN customers c ON c.id = i.customer_id
    WHERE i.id = :id
");
$stmt->execute([':id' => $invoiceId]);
$inv = $stmt->fetch();

if (!$inv) {
    setFlash('danger', 'Invoice not found.');
    redirect('/invoices/index.php');
}

$items = $db->prepare("
    SELECT ii.*, p.name AS product_name, p.unit
    FROM invoice_items ii
    LEFT JOIN products p ON p.id = ii.product_id
    WHERE ii.invoice_id = :id
    ORDER BY ii.id ASC
");
$items->execute([':id' => $invoiceId]);
$lineItems = $items->fetchAll();

// Logo base64
$logoHtml  = '';
$logoPaths = [
    __DIR__ . '/../public/img/logo.png',
    __DIR__ . '/../public/img/logo.jpg',
    __DIR__ . '/../public/img/logo.svg',
];
foreach ($logoPaths as $path) {
    if (file_exists($path)) {
        $mime     = mime_content_type($path);
        $data     = base64_encode(file_get_contents($path));
        $logoHtml = '<img src="data:' . $mime . ';base64,' . $data
                  . '" style="max-height:60px;max-width:180px;">';
        break;
    }
}

$statusColors = [
    'draft'     => ['bg' => '#f1f5f9', 'text' => '#475569'],
    'sent'      => ['bg' => '#dbeafe', 'text' => '#1d4ed8'],
    'paid'      => ['bg' => '#dcfce7', 'text' => '#15803d'],
    'partial'   => ['bg' => '#cffafe', 'text' => '#0e7490'],
    'overdue'   => ['bg' => '#fee2e2', 'text' => '#b91c1c'],
    'cancelled' => ['bg' => '#f3f4f6', 'text' => '#6b7280'],
];
$sc = $statusColors[$inv['status']] ?? $statusColors['draft'];

$custAddrLines = array_filter([
    $inv['customer_address'],
    trim(($inv['customer_city']  ?? '') . ' ' .
         ($inv['customer_state'] ?? '') . ' ' .
         ($inv['customer_zip']   ?? '')),
    $inv['customer_country'],
]);

$isOverdue = (
    !in_array($inv['status'], ['paid', 'cancelled']) &&
    strtotime($inv['due_date']) < time()
);

// ── Payment token + URL ───────────────────────────────────────
$isPaid               = in_array($inv['status'], ['paid', 'cancelled']);
$inv['payment_token'] = ensurePaymentToken($invoiceId);
$paymentUrl           = $isPaid ? '' : getPaymentUrl($invoiceId);
$paymentQrUrl         = $isPaid ? '' : getPaymentQrUrl($invoiceId, 120);

ob_start();
require __DIR__ . '/pdf_template.php';
$html = ob_get_clean();

$options = new Options();
$options->set('isHtml5ParserEnabled',    true);
$options->set('isRemoteEnabled',         true); // for QR code
$options->set('defaultFont',             'Helvetica');
$options->set('dpi',                     150);
$options->set('isFontSubsettingEnabled', true);

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$filename   = 'Invoice-' . $inv['invoice_number'] . '.pdf';
$attachment = isset($_GET['download']) ? 1 : 0;
$dompdf->stream($filename, ['Attachment' => $attachment]);
exit;