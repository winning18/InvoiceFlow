<?php
/**
 * InvoiceFlow - Guest Invoice Send (email with PDF attached)
 * File: InvoiceFlow/guest/send.php
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/mail.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/guest_session.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception as MailException;
use Dompdf\Dompdf;
use Dompdf\Options;

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}
if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Security token invalid.']);
    exit;
}

$guest     = getGuestSession();
$db        = Database::getInstance();
$invoiceId = (int) ($_POST['id']    ?? 0);
$toEmail   = trim($_POST['email']   ?? '');

if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Please enter a valid recipient email address.']);
    exit;
}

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
    echo json_encode(['success' => false, 'message' => 'Invoice not found (it may have expired).']);
    exit;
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

// ── Build PDF ────────────────────────────────────────────────
ob_start();
require __DIR__ . '/../includes/guest_pdf_template.php';
$html = ob_get_clean();

$options = new Options();
$options->set('isHtml5ParserEnabled', true);
$options->set('isRemoteEnabled', true); // required for the base64 data: URI business logo
$options->set('defaultFont', 'Helvetica');
$options->setTempDir(__DIR__ . '/../storage/dompdf_tmp');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
$pdfContent = $dompdf->output();

// ── Build a short HTML email body ───────────────────────────
$bizName = e($inv['business_name'] ?: 'InvoiceFlow user');
$emailHtml = "
<div style='font-family:Arial,sans-serif;max-width:520px;margin:0 auto;'>
  <p>Hi " . e($inv['customer_name']) . ",</p>
  <p>{$bizName} has sent you invoice <strong>" . e($inv['invoice_number']) . "</strong> for
  <strong>" . formatCurrency((float) $inv['total'], $inv['currency']) . "</strong>, due " . formatDate($inv['due_date']) . ".</p>
  <p>The invoice PDF is attached to this email.</p>
  <p style='color:#9ca3af;font-size:12px;margin-top:24px;'>Sent via InvoiceFlow guest invoicing — " . APP_URL . "</p>
</div>";

// ── Send via PHPMailer ───────────────────────────────────────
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
        'ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true],
    ];

    $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
    $mail->addAddress($toEmail);
    if (!empty($inv['business_email']) && filter_var($inv['business_email'], FILTER_VALIDATE_EMAIL)) {
        $mail->addReplyTo($inv['business_email'], $inv['business_name'] ?: MAIL_FROM_NAME);
    }
    $mail->isHTML(true);
    $mail->Subject = 'Invoice ' . $inv['invoice_number'] . ' from ' . ($inv['business_name'] ?: 'InvoiceFlow');
    $mail->Body    = $emailHtml;
    $mail->AltBody = strip_tags($emailHtml);
    $mail->addStringAttachment($pdfContent, 'Guest-Invoice-' . $inv['invoice_number'] . '.pdf', 'base64', 'application/pdf');
    $mail->send();

    if ($inv['status'] === 'draft') {
        $db->prepare("UPDATE guest_invoices SET status = 'sent' WHERE id = :id")->execute([':id' => $invoiceId]);
    }

    echo json_encode(['success' => true, 'message' => 'Invoice emailed to ' . $toEmail . '.']);

} catch (MailException $e) {
    error_log('[InvoiceFlow][Guest] Send failed: ' . $mail->ErrorInfo);
    echo json_encode(['success' => false, 'message' => 'Email failed: ' . $mail->ErrorInfo]);
}
