<?php
/**
 * InvoiceFlow - Paystack Payment Verification
 * File: InvoiceFlow/pay/verify.php
 * Called after Paystack popup callback
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/mail.php';
require_once __DIR__ . '/../vendor/autoload.php';

$payCfg    = require __DIR__ . '/../config/payment.php';
$db        = Database::getInstance();

$token     = trim($_GET['token']     ?? '');
$reference = trim($_GET['reference'] ?? '');

if (!$token || !$reference) {
    header('Location: ' . APP_URL); exit;
}

// ── Fetch invoice by token ─────────────────────────────────────
$stmt = $db->prepare("
    SELECT i.*, c.name AS customer_name, c.email AS customer_email, c.phone AS customer_phone
    FROM invoices i
    JOIN customers c ON c.id = i.customer_id
    WHERE i.payment_token = ? LIMIT 1
");
$stmt->execute([$token]);
$inv = $stmt->fetch();

if (!$inv) { header('Location: ' . APP_URL); exit; }

$invAccountId          = (int) $inv['account_id'];
$inv['business_name'] = getSetting('business_name', APP_NAME, $invAccountId);
$inv['biz_email']      = getSetting('business_email', '', $invAccountId);

// ── Prevent duplicate processing ──────────────────────────────
$dupCheck = $db->prepare("SELECT id FROM online_payments WHERE reference = ? AND status = 'success'");
$dupCheck->execute([$reference]);
if ($dupCheck->fetch()) {
    header('Location: ' . APP_URL . '/pay/success.php?token=' . urlencode($token) . '&ref=' . urlencode($reference));
    exit;
}

// ── Verify with Paystack API ──────────────────────────────────
$ch = curl_init('https://api.paystack.co/transaction/verify/' . rawurlencode($reference));
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => [
        'Authorization: Bearer ' . $payCfg['paystack_secret_key'],
        'Content-Type: application/json',
    ],
]);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$result = json_decode($response, true);

if ($httpCode !== 200 || !$result['status'] || $result['data']['status'] !== 'success') {
    header('Location: ' . APP_URL . '/pay/cancel.php?token=' . urlencode($token) . '&reason=verification_failed');
    exit;
}

// token and reference arrive as two independent, attacker-controlled GET
// params — without this check, a genuine reference paid against the
// attacker's own invoice could be replayed here with a different token
// to credit someone else's invoice instead. References are minted only
// server-side in pay/index.php as "INV-{invoice id}-...", so cross-check
// the *verified* reference Paystack just returned against the invoice id
// resolved from the token, not the raw GET reference.
$verifiedRef = $result['data']['reference'] ?? '';
if (!preg_match('/^INV-' . (int) $inv['id'] . '-/', $verifiedRef)) {
    error_log('[InvoiceFlow][PayVerify] reference/token mismatch: ref=' . $verifiedRef . ' expected invoice=' . $inv['id']);
    header('Location: ' . APP_URL . '/pay/cancel.php?token=' . urlencode($token) . '&reason=reference_mismatch');
    exit;
}

$txn       = $result['data'];
$paidKobo  = (int)$txn['amount'];
$paidAmt   = $paidKobo / 100;
$currency  = $txn['currency'];
$channel   = $txn['channel'] ?? 'unknown';
$payerEmail= $txn['customer']['email'] ?? $inv['customer_email'];
$payerName = $txn['customer']['first_name'] . ' ' . $txn['customer']['last_name'];
$paidAt    = date('Y-m-d H:i:s', strtotime($txn['paid_at'] ?? 'now'));
$meta      = json_encode($txn);

$balanceDue  = (float)$inv['balance_due'];
$payType     = ($paidAmt >= $balanceDue) ? 'full' : 'partial';

// ── Begin DB transaction ──────────────────────────────────────
$db->beginTransaction();
try {
    // 1. Insert online payment record
    $ins = $db->prepare("
        INSERT INTO online_payments
            (invoice_id, gateway, reference, amount, currency, type, status, channel, payer_email, payer_name, paid_at, meta)
        VALUES (?, 'paystack', ?, ?, ?, ?, 'success', ?, ?, ?, ?, ?)
    ");
    $ins->execute([
        $inv['id'], $reference, $paidAmt, $currency,
        $payType, $channel, $payerEmail, trim($payerName), $paidAt, $meta
    ]);

    // 2. Update invoice amounts + status
    $newAmountPaid = (float)$inv['amount_paid'] + $paidAmt;
    $newBalance    = max(0, (float)$inv['total'] - $newAmountPaid);
    $newStatus     = $newBalance <= 0 ? 'paid' : 'partial';

    $upd = $db->prepare("
        UPDATE invoices
        SET amount_paid = ?, balance_due = ?, status = ?, updated_at = NOW()
        WHERE id = ?
    ");
    $upd->execute([$newAmountPaid, $newBalance, $newStatus, $inv['id']]);

    // 3. Also insert into payments table (existing system)
    $insP = $db->prepare("
        INSERT INTO payments (invoice_id, amount, payment_date, method, reference, notes, recorded_by)
        SELECT ?, ?, ?, ?, ?, ?, user_id FROM invoices WHERE id = ?
    ");
    $methodMap = [
        'card'          => 'credit_card',
        'mobile_money'  => 'bank_transfer',
        'bank'          => 'bank_transfer',
        'ussd'          => 'bank_transfer',
        'bank_transfer' => 'bank_transfer',
    ];
    $mappedMethod = $methodMap[$channel] ?? 'other';
    $insP->execute([
        $inv['id'], $paidAmt, date('Y-m-d', strtotime($paidAt)),
        $mappedMethod, $reference,
        'Paystack online payment (' . ucfirst(str_replace('_',' ',$channel)) . ')',
        $inv['id']
    ]);

    $db->commit();

    // 4. Send emails
    sendCustomerReceipt($inv, $paidAmt, $newBalance, $reference, $channel, $currency, $payCfg);
    sendAdminAlert($inv, $paidAmt, $newBalance, $reference, $channel, $currency, $payCfg, $payerEmail);

} catch (Exception $e) {
    $db->rollBack();
    error_log('Payment verify error: ' . $e->getMessage());
    header('Location: ' . APP_URL . '/pay/cancel.php?token=' . urlencode($token) . '&reason=db_error');
    exit;
}

// ── Redirect to success ───────────────────────────────────────
header('Location: ' . APP_URL . '/pay/success.php?token=' . urlencode($token) . '&ref=' . urlencode($reference));
exit;

// ─────────────────────────────────────────────────────────────
// Email Functions
// ─────────────────────────────────────────────────────────────

function sendCustomerReceipt($inv, $paid, $balance, $ref, $channel, $currency, $cfg) {
    if (!$cfg['notify_customer_receipt'] || !$inv['customer_email']) return;
    $subject  = 'Payment Received – ' . $inv['invoice_number'];
    $template = require __DIR__ . '/../includes/emails/receipt.php';
    $body     = $template($inv, $paid, $balance, $ref, $channel, $currency);
    sendEmail($inv['customer_email'], $inv['customer_name'], $subject, $body);
}

function sendAdminAlert($inv, $paid, $balance, $ref, $channel, $currency, $cfg, $payerEmail) {
    if (!$cfg['notify_admin_on_payment'] || !$inv['biz_email']) return;
    $subject  = '💰 Payment Received – ' . $inv['invoice_number'];
    $template = require __DIR__ . '/../includes/emails/payment_alert.php';
    $body     = $template($inv, $paid, $balance, $ref, $channel, $currency, $payerEmail);
    sendEmail($inv['biz_email'], $inv['business_name'], $subject, $body);
}