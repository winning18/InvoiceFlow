$ cat > /tmp/invoiceflow_pay/pay/webhook.php << 'PHPEOF'
<?php
/**
 * InvoiceFlow - Paystack Webhook Handler
 * File: InvoiceFlow/pay/webhook.php
 *
 * Set this URL in Paystack Dashboard → Settings → API & Webhooks
 * URL: https://yourdomain.com/InvoiceFlow/pay/webhook.php
 */
require_once __DIR__ . '/../config/app.php';
$payCfg = require __DIR__ . '/../config/payment.php';

// ── Only accept POST ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); exit;
}

// ── Validate Paystack signature ───────────────────────────────
$input     = file_get_contents('php://input');
$signature = $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '';
$expected  = hash_hmac('sha512', $input, $payCfg['paystack_webhook_secret']);

if (!hash_equals($expected, $signature)) {
    http_response_code(401);
    error_log('Paystack webhook: invalid signature');
    exit;
}

$event = json_decode($input, true);
if (!$event) { http_response_code(400); exit; }

// ── Acknowledge immediately ───────────────────────────────────
http_response_code(200);
echo 'OK';

// ── Handle events ─────────────────────────────────────────────
$db = Database::getInstance();

switch ($event['event'] ?? '') {

    case 'charge.success':
        $txn       = $event['data'];
        $reference = $txn['reference'];

        // Duplicate guard
        $dup = $db->prepare("SELECT id FROM online_payments WHERE reference = ? AND status = 'success'");
        $dup->execute([$reference]);
        if ($dup->fetch()) break;

        // Find invoice via metadata token or reference pattern
        $token = $txn['metadata']['token'] ?? null;
        if ($token) {
            $stmt = $db->prepare("SELECT * FROM invoices WHERE payment_token = ? LIMIT 1");
            $stmt->execute([$token]);
        } else {
            // Try matching by reference prefix INV-{id}-
            preg_match('/^INV-(\d+)-/', $reference, $m);
            if (!isset($m[1])) break;
            $stmt = $db->prepare("SELECT * FROM invoices WHERE id = ? LIMIT 1");
            $stmt->execute([$m[1]]);
        }
        $inv = $stmt->fetch();
        if (!$inv) break;

        $paidAmt   = $txn['amount'] / 100;
        $currency  = $txn['currency'];
        $channel   = $txn['channel'] ?? 'unknown';
        $paidAt    = date('Y-m-d H:i:s', strtotime($txn['paid_at'] ?? 'now'));
        $email     = $txn['customer']['email'] ?? '';
        $name      = trim(($txn['customer']['first_name'] ?? '') . ' ' . ($txn['customer']['last_name'] ?? ''));

        $balanceDue = (float)$inv['balance_due'];
        $payType    = ($paidAmt >= $balanceDue) ? 'full' : 'partial';

        $db->beginTransaction();
        try {
            // Insert online payment
            $ins = $db->prepare("
                INSERT IGNORE INTO online_payments
                    (invoice_id, gateway, reference, amount, currency, type, status, channel, payer_email, payer_name, paid_at, meta)
                VALUES (?, 'paystack', ?, ?, ?, ?, 'success', ?, ?, ?, ?, ?)
            ");
            $ins->execute([
                $inv['id'], $reference, $paidAmt, $currency,
                $payType, $channel, $email, $name, $paidAt, json_encode($txn)
            ]);

            // Update invoice
            $newPaid    = (float)$inv['amount_paid'] + $paidAmt;
            $newBalance = max(0, (float)$inv['total'] - $newPaid);
            $newStatus  = $newBalance <= 0 ? 'paid' : 'partial';

            $db->prepare("
                UPDATE invoices SET amount_paid=?, balance_due=?, status=?, updated_at=NOW() WHERE id=?
            ")->execute([$newPaid, $newBalance, $newStatus, $inv['id']]);

            $db->commit();
        } catch (Exception $e) {
            $db->rollBack();
            error_log('Webhook DB error: ' . $e->getMessage());
        }
        break;

    case 'charge.failed':
        $reference = $event['data']['reference'] ?? null;
        if ($reference) {
            $db->prepare("UPDATE online_payments SET status='failed' WHERE reference=?")->execute([$reference]);
        }
        break;

    case 'refund.processed':
        $reference = $event['data']['transaction_reference'] ?? null;
        $amount    = ($event['data']['amount'] ?? 0) / 100;
        if ($reference) {
            $db->prepare("
                UPDATE online_payments SET status='refunded' WHERE reference=?
            ")->execute([$reference]);
            // Optionally reopen invoice — log for manual review
            error_log('Refund processed for ref: ' . $reference . ' amount: ' . $amount);
        }
        break;
}

exit;
PHPEOF
echo "pay/webhook.php done"
pay/webhook.php done