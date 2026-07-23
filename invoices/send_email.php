<?php
/**
 * InvoiceFlow - Send Invoice Email (AJAX Handler)
 * File: InvoiceFlow/invoices/send_email.php
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/payment_token.php';
require_once __DIR__ . '/../config/mail.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception as MailException;
use chillerlan\QRCode\{QRCode, QROptions};
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QROutputInterface;


requireLogin();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}

if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Security token invalid.']);
    exit;
}

// ── Inputs ────────────────────────────────────────────────────
$invoiceId = (int)   ($_POST['invoice_id'] ?? 0);
$toEmail   = trim($_POST['to_email']       ?? '');
$subject   = trim($_POST['subject']        ?? '');
$message   = trim($_POST['message']        ?? '');
$userId    = (int)   ($_SESSION['user_id']    ?? 0);
$accountId = (int)   ($_SESSION['account_id'] ?? 0);

// ── Validate ──────────────────────────────────────────────────
if ($invoiceId <= 0 || $userId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid invoice or session.']);
    exit;
}
if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Invalid recipient email address.']);
    exit;
}
if ($subject === '' || $message === '') {
    echo json_encode(['success' => false, 'message' => 'Subject and message are required.']);
    exit;
}

// ── Fetch invoice ─────────────────────────────────────────────
$db   = Database::getInstance();
$stmt = $db->prepare("
    SELECT i.*,
           c.name       AS customer_name,
           c.company    AS customer_company,
           c.email      AS customer_email,
           c.address    AS customer_address,
           c.city       AS customer_city,
           c.state      AS customer_state,
           c.zip        AS customer_zip,
           c.country    AS customer_country
    FROM   invoices  i
    JOIN   customers c ON c.id = i.customer_id
    WHERE  i.id = :id AND i.account_id = :aid
");
$stmt->execute([':id' => $invoiceId, ':aid' => $accountId]);
$inv = $stmt->fetch();

if (!$inv) {
    echo json_encode(['success' => false, 'message' => 'Invoice not found.']);
    exit;
}

// ── Fetch line items ──────────────────────────────────────────
$itemStmt = $db->prepare("
    SELECT ii.*, p.name AS product_name, p.unit
    FROM   invoice_items ii
    LEFT JOIN products p ON p.id = ii.product_id
    WHERE  ii.invoice_id = :id
    ORDER  BY ii.id ASC
");
$itemStmt->execute([':id' => $invoiceId]);
$lineItems = $itemStmt->fetchAll();

// ── Shared flags ──────────────────────────────────────────────
$isPaid    = in_array($inv['status'], ['paid', 'cancelled']);
$isOverdue = ($inv['status'] !== 'paid' && $inv['due_date'] < date('Y-m-d'));

// See includes/functions.php's getStatusColor() for the single source of
// truth shared across web + PDF, account + guest.
$sc = getStatusColor($inv['status']);

$custAddrLines = array_filter([
    $inv['customer_address'] ?? '',
    trim(($inv['customer_city']    ?? '') . ', ' . ($inv['customer_state']   ?? '')),
    trim(($inv['customer_zip']     ?? '') . ' '  . ($inv['customer_country'] ?? '')),
]);

// ── Logo for PDF ──────────────────────────────────────────────
$logoHtml = '';
$bizLogo  = getSetting('business_logo');
if ($bizLogo) {
    $absLogo = realpath(__DIR__ . '/../' . $bizLogo);
    if ($absLogo && file_exists($absLogo)) {
        $ext      = strtolower(pathinfo($absLogo, PATHINFO_EXTENSION));
        $mime     = $ext === 'svg' ? 'image/svg+xml' : 'image/' . $ext;
        $b64      = base64_encode(file_get_contents($absLogo));
        $logoHtml = '<img src="data:' . $mime . ';base64,' . $b64 . '" '
                  . 'style="max-height:55px;max-width:160px;object-fit:contain;" alt="Logo">';
    }
}

// ── Payment URL ───────────────────────────────────────────────
// Same Business-plan gate as invoices/pdf.php — a single-plan account's
// emailed invoice shouldn't carry a payment link either.
$paymentUrl   = ($isPaid || isSinglePlanAccount($accountId)) ? '' : getPaymentUrl($invoiceId);

// ── Generate QR code as base64 PNG data URI for PDF ──────────
$paymentQrUrl = '';
if (!$isPaid && !empty($paymentUrl)) {
    try {
        $qrOpts                = new QROptions;
        $qrOpts->outputType    = QRGdImagePNG::class;
        $qrOpts->scale         = 5;
        $qrOpts->quietzoneSize = 2;
        $qrOpts->returnType    = QROutputInterface::RETURN_IMAGE;
        $qrImage = (new QRCode($qrOpts))->render($paymentUrl);
        // $qrImage is a GD resource — convert to base64 PNG string
        ob_start();
        imagepng($qrImage);
        $pngBytes = ob_get_clean();
        imagedestroy($qrImage);
        $paymentQrUrl = 'data:image/png;base64,' . base64_encode($pngBytes);
    } catch (\Throwable $e) {
        error_log('[InvoiceFlow] QR generation failed: ' . $e->getMessage());
    }
}

error_log('[QR DEBUG] isPaid=' . var_export($isPaid, true));
error_log('[QR DEBUG] paymentUrl=' . $paymentUrl);
error_log('[QR DEBUG] qrUrl length=' . strlen($paymentQrUrl));
error_log('[QR DEBUG] qrUrl start=' . substr($paymentQrUrl, 0, 80));



// ── Build PDF via pdf_template + Dompdf ──────────────────────
try {
    ob_start();
    require __DIR__ . '/pdf_template.php';
    $html = ob_get_clean();

    $dompdfOptions = new \Dompdf\Options();
    $dompdfOptions->set('isHtml5ParserEnabled', true);
    $dompdfOptions->set('isRemoteEnabled', true);
    $dompdfOptions->setTempDir(__DIR__ . '/../storage/dompdf_tmp');

    $dompdf = new \Dompdf\Dompdf($dompdfOptions);
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    $pdfContent = $dompdf->output();

} catch (\Throwable $e) {
    error_log('[InvoiceFlow][Email] PDF generation failed: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Failed to generate PDF: ' . $e->getMessage()]);
    exit;
}

// ── Build HTML email body ─────────────────────────────────────
$appName      = APP_NAME;
$appUrl       = APP_URL;
$customerName = $inv['customer_name'];
$senderName   = $_SESSION['user_name'] ?? APP_NAME;

ob_start();
require __DIR__ . '/../includes/email_template.php';
$emailHtml = ob_get_clean();

// ── Send via PHPMailer ────────────────────────────────────────
$mail = new PHPMailer(true);
try {
    $mail->isSMTP();
    $mail->Host        = MAIL_HOST;
    $mail->SMTPAuth    = true;
    $mail->Username    = MAIL_USERNAME;
    $mail->Password    = MAIL_PASSWORD;
    $mail->SMTPSecure  = PHPMailer::ENCRYPTION_SMTPS;
    $mail->Port        = 465;
    $mail->Timeout     = 30;
    $mail->CharSet     = 'UTF-8';
    $mail->SMTPDebug   = SMTP::DEBUG_OFF;
    $mail->SMTPOptions = [
        'ssl' => [
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'allow_self_signed' => true,
        ],
    ];

    $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
    $mail->addAddress($toEmail);
    $mail->addReplyTo(MAIL_FROM_EMAIL, MAIL_FROM_NAME);

    $mail->isHTML(true);
    $mail->Subject = $subject;
    $mail->Body    = $emailHtml;
    $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>'], "\n", $emailHtml));

    $pdfFilename = 'Invoice-' . $inv['invoice_number'] . '.pdf';
    $mail->addStringAttachment($pdfContent, $pdfFilename, 'base64', 'application/pdf');

    $mail->send();

    $db->prepare("
        UPDATE invoices
        SET    status  = CASE WHEN status = 'draft' THEN 'sent' ELSE status END,
               sent_at = NOW()
        WHERE  id = :id AND account_id = :aid
    ")->execute([':id' => $invoiceId, ':aid' => $accountId]);

    $db->prepare("
        INSERT INTO email_logs
            (invoice_id, user_id, sent_by, recipient_email, subject, body, status)
        VALUES
            (:invoice_id, :user_id, :sent_by, :recipient_email, :subject, :body, 'sent')
    ")->execute([
        ':invoice_id'      => $invoiceId,
        ':user_id'         => $userId,
        ':sent_by'         => $userId,
        ':recipient_email' => $toEmail,
        ':subject'         => $subject,
        ':body'            => $message,
    ]);

    $newStatus = ($inv['status'] === 'draft') ? 'sent' : $inv['status'];

    echo json_encode([
        'success' => true,
        'message' => 'Invoice emailed successfully to ' . $toEmail . '.',
        'status'  => $newStatus,
    ]);

} catch (MailException $e) {
    $db->prepare("
        INSERT INTO email_logs
            (invoice_id, user_id, sent_by, recipient_email, subject, body, status, mailer_response)
        VALUES
            (:invoice_id, :user_id, :sent_by, :recipient_email, :subject, :body, 'failed', :mailer_response)
    ")->execute([
        ':invoice_id'       => $invoiceId,
        ':user_id'          => $userId,
        ':sent_by'          => $userId,
        ':recipient_email'  => $toEmail,
        ':subject'          => $subject,
        ':body'             => $message,
        ':mailer_response'  => $mail->ErrorInfo,
    ]);

    error_log('[InvoiceFlow][Email] SMTP failed: ' . $mail->ErrorInfo);
    echo json_encode([
        'success' => false,
        'message' => 'Email failed: ' . $mail->ErrorInfo,
    ]);
}