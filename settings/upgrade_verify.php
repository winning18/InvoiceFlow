<?php
/**
 * InvoiceFlow - Upgrade Payment Verification (AJAX)
 * File: InvoiceFlow/settings/upgrade_verify.php
 *
 * Existing-account counterpart to auth/signup_verify.php: same
 * test-mode / real-Paystack verification logic, but UPDATEs the
 * logged-in user's account in place instead of INSERTing a new one.
 * plan_started_at resets to now — invoice-limit counting starts fresh
 * for the new term (see includes/functions.php's
 * getInvoiceCountForCurrentTerm()).
 */
require_once __DIR__ . '/../config/app.php';

header('Content-Type: application/json');

requireLogin();
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}

$accountId = (int) $_SESSION['account_id'];
$planSlug  = trim($_POST['plan_slug'] ?? '');
$reference = trim($_POST['reference'] ?? '');

$tier = getPlanTier($planSlug);
if (!$tier || !$reference) {
    echo json_encode(['success' => false, 'message' => 'Invalid plan or payment reference.']);
    exit;
}

$payCfg   = require __DIR__ . '/../config/payment.php';
$testMode = str_contains($payCfg['paystack_public_key'], 'REPLACE');

if ($testMode) {
    $paymentOk = ($_POST['simulate_result'] ?? '') === 'success';
} else {
    $ch = curl_init('https://api.paystack.co/transaction/verify/' . rawurlencode($reference));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $payCfg['paystack_secret_key']],
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $result    = json_decode($response, true);
    $paymentOk = ($httpCode === 200 && !empty($result['status']) && ($result['data']['status'] ?? '') === 'success');
}

if (!$paymentOk) {
    echo json_encode(['success' => false, 'message' => 'Payment could not be confirmed. Please try again.']);
    exit;
}

$expiresAt = getPlanExpiryDate($planSlug);

Database::getInstance()->prepare("
    UPDATE accounts
       SET plan_slug = :plan,
           subscription_status = 'active',
           subscription_expires_at = :expires,
           plan_started_at = NOW(),
           reminder_7d_sent = 0,
           reminder_3d_sent = 0,
           reminder_1d_sent = 0
     WHERE id = :id
")->execute([
    ':plan'    => $planSlug,
    ':expires' => $expiresAt,
    ':id'      => $accountId,
]);

echo json_encode(['success' => true, 'plan_slug' => $planSlug]);
