<?php
/**
 * InvoiceFlow - Payment Confirmation Email
 * File: InvoiceFlow/emails/payment_confirmation.php
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\SMTP;

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../vendor/autoload.php'; // adjust if autoload is elsewhere

/**
 * Send payment confirmation email with updated invoice PDF.
 *
 * @param int    $invoiceId
 * @param float  $amount           Payment amount just recorded
 * @param string $method           Payment method key (cash, bank_transfer, etc.)
 * @param string $paymentDate      Y-m-d date string
 * @param int    $userId           Staff user ID who recorded payment
 */
function sendPaymentConfirmation(int $invoiceId, float $amount, string $method, string $paymentDate, int $userId): void
{
    $db = Database::getInstance();

    // Fetch invoice + customer
    $stmt = $db->prepare("
        SELECT i.*,
               c.name    AS customer_name,
               c.company AS customer_company,
               c.email   AS customer_email
        FROM invoices i
        JOIN customers c ON c.id = i.customer_id
        WHERE i.id = :id
    ");
    $stmt->execute([':id' => $invoiceId]);
    $inv = $stmt->fetch();
    if (!$inv) {
        error_log("[InvoiceFlow][PaymentEmail] Invoice not found for ID {$invoiceId}");
        return;
    }

    if (empty($inv['customer_email']) || !filter_var($inv['customer_email'], FILTER_VALIDATE_EMAIL)) {
        error_log("[InvoiceFlow][PaymentEmail] Missing/invalid customer email for invoice {$invoiceId}");
        return;
    }

    $toEmail       = $inv['customer_email'];
    $customerName  = $inv['customer_name'];
    $invoiceNumber = $inv['invoice_number'] ?? $invoiceId;

    // Fetch line items
    $itemStmt = $db->prepare("
        SELECT ii.*, p.name AS product_name, p.unit
        FROM invoice_items ii
        LEFT JOIN products p ON p.id = ii.product_id
        WHERE ii.invoice_id = :id
        ORDER BY ii.id ASC
    ");
    $itemStmt->execute([':id' => $invoiceId]);
    $lineItems = $itemStmt->fetchAll();

    // Build updated PDF (reusing pdf_template.php logic)
    try {
        $isOverdue = ($inv['status'] !== 'paid' && $inv['due_date'] < date('Y-m-d'));
        $statusColors = [
            'draft'     => ['bg' => '#f1f5f9', 'text' => '#475569'],
            'sent'      => ['bg' => '#eff6ff', 'text' => '#1d4ed8'],
            'paid'      => ['bg' => '#f0fdf4', 'text' => '#15803d'],
            'partial'   => ['bg' => '#ecfeff', 'text' => '#0e7490'],
            'overdue'   => ['bg' => '#fef2f2', 'text' => '#b91c1c'],
            'cancelled' => ['bg' => '#f9fafb', 'text' => '#6b7280'],
        ];
        $sc = $statusColors[$inv['status']] ?? $statusColors['draft'];

        $custAddrLines = array_filter([
            $inv['customer_address'] ?? '',
            trim(($inv['customer_city'] ?? '') . ', ' . ($inv['customer_state'] ?? '')),
            trim(($inv['customer_zip'] ?? '') . ' ' . ($inv['customer_country'] ?? '')),
        ]);

        $logoHtml = '';

        ob_start();
        require __DIR__ . '/../invoices/pdf_template.php';
        $html = ob_get_clean();

        $options = new \Dompdf\Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);

        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $pdfContent = $dompdf->output();

    } catch (\Throwable $e) {
        error_log('[InvoiceFlow][PaymentEmail] PDF generation failed: ' . $e->getMessage());
        return;
    }

    // Build payment confirmation email body
    $appName  = APP_NAME;
    $appUrl   = APP_URL;
    $senderName = $_SESSION['user_name'] ?? APP_NAME;

    $balanceDue = (float) ($inv['balance_due'] ?? 0);
    $isFull     = $balanceDue <= 0.001;

    $methodLabels = [
        'cash'          => 'Cash',
        'bank_transfer' => 'Bank Transfer',
        'credit_card'   => 'Credit Card',
        'paypal'        => 'PayPal',
        'cheque'        => 'Cheque',
        'crypto'        => 'Crypto',
        'other'         => 'Other',
    ];
    $methodLabel = $methodLabels[$method] ?? $method;

    $subject = $isFull
        ? "Payment received – Invoice #{$invoiceNumber} paid in full"
        : "Partial payment received for Invoice #{$invoiceNumber}";

    $messageLines = [];
    $messageLines[] = "Dear {$customerName},";
    $messageLines[] = "";
    $messageLines[] = "We have received your " . ($isFull ? "full" : "partial") . " payment for Invoice #{$invoiceNumber}.";
    $messageLines[] = "";
    $messageLines[] = "Payment details:";
    $messageLines[] = "- Invoice: #{$invoiceNumber}";
    $messageLines[] = "- Amount paid: " . formatCurrency($amount);
    $messageLines[] = "- Payment date: " . date('M d, Y', strtotime($paymentDate));
    $messageLines[] = "- Payment method: {$methodLabel}";
    $messageLines[] = "";
    if ($isFull) {
        $messageLines[] = "Your invoice is now paid in full and there is no outstanding balance.";
    } else {
        $messageLines[] = "Your updated outstanding balance is " . formatCurrency($balanceDue) . ".";
    }
    $messageLines[] = "";
    $messageLines[] = "We have attached an updated copy of your invoice for your records.";
    $messageLines[] = "";
    $messageLines[] = "Best regards,";
    $messageLines[] = $senderName;
    $messageLines[] = $appName;

    $message = implode("\n", $messageLines);

    // Simple HTML wrapper for payment confirmation (reuse email_template style if you want)
    $emailHtml = nl2br(htmlspecialchars($message));

    // Send via PHPMailer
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
        $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $emailHtml));

        $pdfFilename = 'Invoice-' . $invoiceNumber . '.pdf';
        $mail->addStringAttachment($pdfContent, $pdfFilename, 'base64', 'application/pdf');

        $mail->send();

        // Log success (add a context/type column if you want to distinguish)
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

    } catch (MailException $e) {
        $db->prepare("
            INSERT INTO email_logs
            (invoice_id, user_id, sent_by, recipient_email, subject, body, status, mailer_response)
            VALUES
            (:invoice_id, :user_id, :sent_by, :recipient_email, :subject, :body, 'failed', :mailer_response)
        ")->execute([
            ':invoice_id'      => $invoiceId,
            ':user_id'         => $userId,
            ':sent_by'         => $userId,
            ':recipient_email' => $toEmail,
            ':subject'         => $subject,
            ':body'            => $message,
            ':mailer_response' => $mail->ErrorInfo,
        ]);
        error_log('[InvoiceFlow][PaymentEmail] SMTP failed: ' . $mail->ErrorInfo);
    }
}