<?php
/**
 * InvoiceFlow - Guest Invoice PDF (view/download/print)
 * File: InvoiceFlow/guest/pdf.php
 */
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/guest_session.php';
require_once __DIR__ . '/../includes/pdf_fonts.php';

use Dompdf\Dompdf;
use Dompdf\Options;

$guest     = getGuestSession();
$db        = Database::getInstance();
$invoiceId = (int) ($_GET['id'] ?? 0);

$stmt = $db->prepare("
    SELECT gi.*, gc.name AS customer_name, gc.email AS customer_email,
           gc.phone AS customer_phone, gc.address AS customer_address
    FROM guest_invoices gi
    JOIN guest_customers gc ON gc.id = gi.guest_customer_id
    WHERE gi.id = :id AND gi.guest_session_id = :sid
");
$stmt->execute([':id' => $invoiceId, ':sid' => $guest['id']]);
$inv = $stmt->fetch();

if (!$inv) {
    setFlash('danger', 'Guest invoice not found (it may have expired).');
    redirect('/index.php');
}

$inv['business_name']    = $guest['business_name'];
$inv['business_email']   = $guest['business_email'];
$inv['business_phone']   = $guest['business_phone'];
$inv['business_address'] = $guest['business_address'];
$inv['business_logo_html'] = '';
if (!empty($guest['business_logo'])) {
    $logoPath = __DIR__ . '/../' . $guest['business_logo'];
    if (is_file($logoPath)) {
        $mime = mime_content_type($logoPath) ?: 'image/png';
        $inv['business_logo_html'] = '<img src="data:' . $mime . ';base64,'
            . base64_encode(file_get_contents($logoPath)) . '" style="max-height:50px;max-width:150px;">';
    }
}

$itemStmt = $db->prepare("SELECT * FROM guest_invoice_items WHERE guest_invoice_id = :id ORDER BY sort_order, id");
$itemStmt->execute([':id' => $invoiceId]);
$items = $itemStmt->fetchAll();

ob_start();
require __DIR__ . '/../includes/guest_pdf_template.php';
$html = ob_get_clean();

$options = new Options();
$options->set('isHtml5ParserEnabled', true);
$options->set('isRemoteEnabled', true); // required for the base64 data: URI business logo
$options->set('defaultFont', 'DejaVu Sans'); // fallback if Inter registration fails
$options->set('dpi', 150);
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

$filename   = 'Guest-Invoice-' . $inv['invoice_number'] . '.pdf';
$attachment = isset($_GET['download']) ? 1 : 0;
$dompdf->stream($filename, ['Attachment' => $attachment]);
exit;
