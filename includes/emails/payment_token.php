<?php
/**
 * InvoiceFlow - Payment Token Helper
 * File: InvoiceFlow/includes/payment_token.php
 */

function ensurePaymentToken(int $invoiceId): string {
    $db  = Database::getInstance();
    $row = $db->prepare("SELECT payment_token FROM invoices WHERE id = ? LIMIT 1");
    $row->execute([$invoiceId]);
    $inv = $row->fetch();

    if (!empty($inv['payment_token'])) {
        return $inv['payment_token'];
    }

    $token = bin2hex(random_bytes(32)); // 64-char secure token

    $db->prepare("
        UPDATE invoices
        SET payment_token = ?, payment_token_created_at = NOW()
        WHERE id = ?
    ")->execute([$token, $invoiceId]);

    return $token;
}

function getPaymentUrl(int $invoiceId): string {
    $token = ensurePaymentToken($invoiceId);
    return APP_URL . '/pay/?token=' . urlencode($token);
}

function getPaymentQrUrl(int $invoiceId, int $size = 150): string {
    $payUrl = getPaymentUrl($invoiceId);
    return 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size
         . '&data=' . urlencode($payUrl)
         . '&color=0d6efd&bgcolor=ffffff&margin=6';
}