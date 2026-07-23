<?php
/**
 * InvoiceFlow – PDF Generator
 * File: InvoiceFlow/invoices/pdf.php
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/payment_token.php';
require_once __DIR__ . '/../includes/pdf_fonts.php';

use Dompdf\Dompdf;
use Dompdf\Options;

requireLogin();

$invoiceId = (int) ($_GET['id'] ?? 0);
if ($invoiceId <= 0) {
    setFlash('danger', 'Invalid invoice ID.');
    redirect('/invoices/index.php');
}

$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];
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
    WHERE i.id = :id AND i.account_id = :aid
");
$stmt->execute([':id' => $invoiceId, ':aid' => $accountId]);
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

// Logo is built from the account's uploaded business_logo setting inside
// pdf_template.php itself (it needs $bizLogo, which is pulled from
// getSetting() there) — nothing to precompute here.

// See includes/functions.php's getStatusColor() for the single source of
// truth shared across web + PDF, account + guest.
$sc = getStatusColor($inv['status']);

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
// Online payment links are a Business-plan feature (see includes/plans.php)
// — suppressed here for single-plan accounts so neither the PDF preview
// nor the downloaded file ever includes one, regardless of invoice status.
$isPaid               = in_array($inv['status'], ['paid', 'cancelled']);
$hasPaymentLinks       = !isSinglePlanAccount($accountId);
$inv['payment_token'] = ensurePaymentToken($invoiceId);
$paymentUrl           = ($isPaid || !$hasPaymentLinks) ? '' : getPaymentUrl($invoiceId);
$paymentQrUrl         = ($isPaid || !$hasPaymentLinks) ? '' : getPaymentQrUrl($invoiceId, 120);

ob_start();
require __DIR__ . '/pdf_template.php';
$html = ob_get_clean();

$options = new Options();
$options->set('isHtml5ParserEnabled',    true);
$options->set('isRemoteEnabled',         true); // for QR code + base64 business logo
$options->set('defaultFont',             'DejaVu Sans'); // fallback if Inter registration fails
$options->set('dpi',                     150);
$options->set('isFontSubsettingEnabled', true);
// Apache's PHP inherits a TMPDIR it can't write to (owned by a different
// user) — point Dompdf at a directory we know is writable, or embedded
// images silently fail and get replaced with a broken-image placeholder.
$options->setTempDir(__DIR__ . '/../storage/dompdf_tmp');
registerPdfFonts($options); // makes the 'Inter' font-family available below

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$filename   = 'Invoice-' . $inv['invoice_number'] . '.pdf';
$attachment = isset($_GET['download']) ? 1 : 0;
$dompdf->stream($filename, ['Attachment' => $attachment]);
exit;