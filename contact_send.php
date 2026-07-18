<?php
/**
 * InvoiceFlow - Contact Form Handler
 * File: InvoiceFlow/contact_send.php
 */
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/mail.php';
require_once __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf_token'] ?? '')) {
    redirect('/contact.php');
}

$name    = trim($_POST['name']    ?? '');
$email   = trim($_POST['email']   ?? '');
$phone   = trim($_POST['phone']   ?? '');
$message = trim($_POST['message'] ?? '');

if ($name === '' || $message === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    setFlash('danger', 'Please fill in all fields with a valid email address.');
    redirect('/contact.php');
}

$to = COMPANY_EMAIL;

$mail = new PHPMailer(true);
try {
    $mail->isSMTP();
    $mail->Host        = MAIL_HOST;
    $mail->SMTPAuth    = true;
    $mail->Username    = MAIL_USERNAME;
    $mail->Password    = MAIL_PASSWORD;
    $mail->SMTPSecure  = PHPMailer::ENCRYPTION_SMTPS;
    $mail->Port        = 465;
    $mail->CharSet     = 'UTF-8';
    $mail->SMTPDebug   = SMTP::DEBUG_OFF;
    $mail->SMTPOptions = [
        'ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true],
    ];

    $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
    $mail->addAddress($to);
    $mail->addReplyTo($email, $name);
    $mail->Subject = 'Contact Form — ' . $name;
    $mail->Body    = "From: {$name} <{$email}>" . ($phone !== '' ? "\nPhone: {$phone}" : '') . "\n\n{$message}";
    $mail->send();

    setFlash('success', 'Thanks — your message has been sent. We\'ll get back to you soon.');
} catch (\Exception $e) {
    error_log('[InvoiceFlow][Contact] Send failed: ' . $mail->ErrorInfo);
    setFlash('danger', 'Sorry, something went wrong sending your message. Please try again later.');
}

redirect('/contact.php');
