<?php
/**
 * InvoiceFlow - Send Overdue Reminder (AJAX)
 * File: InvoiceFlow/invoices/send_reminder.php
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/mail.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception as MailException;

requireLogin();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success'=>false,'message'=>'Invalid request.']); exit;
}
if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success'=>false,'message'=>'Security token invalid.']); exit;
}

$invoiceId = (int)($_POST['invoice_id'] ?? 0);
$userId    = (int)($_SESSION['user_id'] ?? 0);
$accountId = (int)($_SESSION['account_id'] ?? 0);

if ($invoiceId <= 0) { echo json_encode(['success'=>false,'message'=>'Invalid invoice.']); exit; }

$db = Database::getInstance();

$stmt = $db->prepare("
    SELECT i.*, c.name AS customer_name, c.email AS customer_email,
           c.company AS customer_company
    FROM invoices i
    JOIN customers c ON c.id = i.customer_id
    WHERE i.id = :id AND i.account_id = :aid
");
$stmt->execute([':id' => $invoiceId, ':aid' => $accountId]);
$inv = $stmt->fetch();

if (!$inv)                              { echo json_encode(['success'=>false,'message'=>'Invoice not found.']); exit; }
if (!$inv['customer_email'])            { echo json_encode(['success'=>false,'message'=>'Customer has no email address.']); exit; }
if (in_array($inv['status'],['paid','cancelled'])) {
    echo json_encode(['success'=>false,'message'=>'Cannot send reminder for a '.$inv['status'].' invoice.']); exit;
}

// Determine reminder stage based on days overdue
$daysOverdue = (int) max(0, floor((time() - strtotime($inv['due_date'])) / 86400));
if ($daysOverdue <= 0)  $stage = 0; // not yet overdue — friendly nudge
elseif ($daysOverdue <= 7)  $stage = 1; // 1–7 days
elseif ($daysOverdue <= 14) $stage = 2; // 8–14 days
else                        $stage = 3; // 15+ days — urgent

$stageLabels = ['Upcoming Due','First Reminder','Second Reminder','Final Notice'];
$stageLabel  = $stageLabels[$stage];

// Build email content
$appName      = APP_NAME;
$appUrl       = APP_URL;
$customerName = $inv['customer_name'];
$senderName   = $_SESSION['user_name'] ?? APP_NAME;
$toEmail      = $inv['customer_email'];

$subject = match($stage) {
    0 => "Payment Reminder: Invoice #{$inv['invoice_number']} Due Soon",
    1 => "Overdue: Invoice #{$inv['invoice_number']} Payment Required",
    2 => "2nd Notice: Invoice #{$inv['invoice_number']} Still Unpaid",
    3 => "FINAL NOTICE: Invoice #{$inv['invoice_number']} Immediate Payment Required",
};

ob_start();
require __DIR__ . '/../includes/reminder_template.php';
$emailHtml = ob_get_clean();

// Send
$mail = new PHPMailer(true);
try {
    $mail->isSMTP();
    $mail->Host       = MAIL_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = MAIL_USERNAME;
    $mail->Password   = MAIL_PASSWORD;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
    $mail->Port       = 465;
    $mail->Timeout    = 30;
    $mail->CharSet    = 'UTF-8';
    $mail->SMTPDebug  = SMTP::DEBUG_OFF;
    $mail->SMTPOptions = [
        'ssl' => ['verify_peer'=>false,'verify_peer_name'=>false,'allow_self_signed'=>true]
    ];

    $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
    $mail->addAddress($toEmail, $customerName);
    $mail->addReplyTo(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
    $mail->isHTML(true);
    $mail->Subject = $subject;
    $mail->Body    = $emailHtml;
    $mail->AltBody = strip_tags(str_replace(['<br>','<br/>'],"\n",$emailHtml));
    $mail->send();

    // Update invoice status to overdue if past due
    if ($daysOverdue > 0 && !in_array($inv['status'], ['paid','partial','cancelled'])) {
        $db->prepare("UPDATE invoices SET status='overdue', updated_at=NOW() WHERE id=:id AND account_id=:aid")
           ->execute([':id' => $invoiceId, ':aid' => $accountId]);
    }

    // Log to email_logs
    $db->prepare("
        INSERT INTO email_logs
            (invoice_id, user_id, sent_by, recipient_email, subject, body, status)
        VALUES (:iid, :uid, :uid2, :email, :subject, :body, 'sent')
    ")->execute([
        ':iid'     => $invoiceId,
        ':uid'     => $userId,
        ':uid2'    => $userId,
        ':email'   => $toEmail,
        ':subject' => $subject,
        ':body'    => "[$stageLabel] $subject",
    ]);

    echo json_encode([
        'success' => true,
        'message' => "$stageLabel sent to $toEmail.",
        'stage'   => $stageLabel,
        'days_overdue' => $daysOverdue,
    ]);

} catch (MailException $e) {
    $db->prepare("
        INSERT INTO email_logs
            (invoice_id, user_id, sent_by, recipient_email, subject, body, status, mailer_response)
        VALUES (:iid, :uid, :uid2, :email, :subject, :body, 'failed', :err)
    ")->execute([
        ':iid'     => $invoiceId,
        ':uid'     => $userId,
        ':uid2'    => $userId,
        ':email'   => $toEmail,
        ':subject' => $subject,
        ':body'    => $subject,
        ':err'     => $mail->ErrorInfo,
    ]);
    error_log('[InvoiceFlow][Reminder] ' . $mail->ErrorInfo);
    echo json_encode(['success'=>false,'message'=>'Email failed: '.$mail->ErrorInfo]);
}
