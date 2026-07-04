<?php
/**
 * InvoiceFlow - Cron: Auto Overdue Reminders
 * File: InvoiceFlow/cron/cron_reminders.php
 *
 * Run daily via cron:
 *   0 8 * * * /Applications/XAMPP/xamppfiles/bin/php /Applications/XAMPP/xamppfiles/htdocs/InvoiceFlow/cron/cron_reminders.php >> /tmp/invoiceflow_cron.log 2>&1
 *
 * Reminder schedule:
 *   Stage 1 — 1 day overdue   (sends once)
 *   Stage 2 — 7 days overdue  (sends once)
 *   Stage 3 — 14 days overdue (sends once)
 */

// Bootstrap without HTTP context
define('CRON_MODE', true);
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/mail.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

$db   = Database::getInstance();
$now  = date('Y-m-d');
$sent = 0;
$fail = 0;

// Reminder triggers: [days_overdue, stage, subject_prefix]
$triggers = [
    ['days' => 1,  'stage' => 1, 'prefix' => 'Payment Overdue'],
    ['days' => 7,  'stage' => 2, 'prefix' => '2nd Notice: Still Unpaid'],
    ['days' => 14, 'stage' => 3, 'prefix' => 'FINAL NOTICE'],
];

foreach ($triggers as $trigger) {
    $targetDate = date('Y-m-d', strtotime("-{$trigger['days']} days"));

    // Find invoices overdue exactly N days that haven't had a stage-N reminder sent
    $stmt = $db->prepare("
        SELECT i.*, c.name AS customer_name, c.email AS customer_email,
               c.company AS customer_company
        FROM invoices i
        JOIN customers c ON c.id = i.customer_id
        WHERE i.due_date = :target_date
          AND i.status NOT IN ('paid','cancelled','draft')
          AND c.email IS NOT NULL AND c.email != ''
          AND i.id NOT IN (
              SELECT invoice_id FROM email_logs
              WHERE subject LIKE :stage_pattern
                AND status = 'sent'
          )
    ");
    $stmt->execute([
        ':target_date'   => $targetDate,
        ':stage_pattern' => '%' . $trigger['prefix'] . '%',
    ]);
    $invoices = $stmt->fetchAll();

    foreach ($invoices as $inv) {
        $stage       = $trigger['stage'];
        $daysOverdue = $trigger['days'];
        $customerName= $inv['customer_name'];
        $toEmail     = $inv['customer_email'];
        $senderName  = APP_NAME;
        $appName     = APP_NAME;
        $appUrl      = APP_URL;

        $subject = $trigger['prefix'] . ": Invoice #{$inv['invoice_number']}";

        ob_start();
        require __DIR__ . '/../includes/reminder_template.php';
        $emailHtml = ob_get_clean();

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
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $emailHtml;
            $mail->AltBody = strip_tags(str_replace(['<br>','<br/>'],"\n",$emailHtml));
            $mail->send();

            // Update status to overdue
            $db->prepare("UPDATE invoices SET status='overdue', updated_at=NOW() WHERE id=:id AND status NOT IN ('paid','partial','cancelled')")
               ->execute([':id' => $inv['id']]);

            // Log it
            $db->prepare("
                INSERT INTO email_logs (invoice_id, user_id, sent_by, recipient_email, subject, body, status)
                VALUES (:iid, 0, 0, :email, :subject, :body, 'sent')
            ")->execute([
                ':iid'     => $inv['id'],
                ':email'   => $toEmail,
                ':subject' => $subject,
                ':body'    => "[Stage {$stage} Auto-Reminder] $subject",
            ]);

            echo "[" . date('Y-m-d H:i:s') . "] ✅ Stage $stage reminder → #{$inv['invoice_number']} → $toEmail\n";
            $sent++;

        } catch (\Exception $e) {
            echo "[" . date('Y-m-d H:i:s') . "] ❌ FAILED #{$inv['invoice_number']} → $toEmail: {$e->getMessage()}\n";
            $fail++;
        }

        $mail->clearAddresses();
    }
}

echo "[" . date('Y-m-d H:i:s') . "] Done. Sent: $sent | Failed: $fail\n";
