<?php
/**
 * InvoiceFlow - Signup Payment Verification (AJAX)
 * File: InvoiceFlow/auth/signup_verify.php
 *
 * On success: creates the `accounts` row (subscription active) and stashes
 * its id in session so signup_password.php can create the first admin user.
 * On failure: emails the applicant a reminder to complete payment, and
 * lets the client retry from the same payment page.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/mail.php';
require_once __DIR__ . '/../vendor/autoload.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}

if (empty($_SESSION['signup']['plan']) || empty($_SESSION['signup']['email'])) {
    echo json_encode(['success' => false, 'message' => 'Your signup session expired. Please start again.']);
    exit;
}

$plans     = require __DIR__ . '/../includes/plans.php';
$payCfg    = require __DIR__ . '/../config/payment.php';
$signup    = $_SESSION['signup'];
$planSlug  = $signup['plan'];
$reference = trim($_POST['reference'] ?? '');

$chosen   = null;
$category = null;
$termMonths = ['single_1m' => 1, 'single_3m' => 3, 'single_6m' => 6, 'single_1y' => 12,
               'business_3m' => 3, 'business_6m' => 6, 'business_1y' => 12][$planSlug] ?? 1;

foreach ($plans as $plan) {
    if (isset($plan['tiers'][$planSlug])) {
        $chosen   = $plan['tiers'][$planSlug];
        $category = $plan['label'];
        break;
    }
}
if (!$chosen || !$reference) {
    echo json_encode(['success' => false, 'message' => 'Invalid plan or payment reference.']);
    exit;
}

$testMode = str_contains($payCfg['paystack_public_key'], 'REPLACE');

// ── Determine payment success ───────────────────────────────
if ($testMode) {
    $paymentOk = ($_POST['simulate_result'] ?? '') === 'success';
} else {
    // Real Paystack verification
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

$db = Database::getInstance();

if (!$paymentOk) {
    // Save the lead + send a failure notice instantly; user can retry on the same page
    try {
        $template = require __DIR__ . '/../includes/emails/subscription_failed.php';
        $body     = $template([
            'full_name'  => $signup['full_name'],
            'category'   => $category,
            'tier_label' => $chosen['label'] ?? '',
            'amount'     => $signup['amount']   ?? $chosen['price'] ?? 0,
            'currency'   => $signup['currency'] ?? 'USD',
        ]);
        sendEmail($signup['email'], $signup['full_name'], 'Payment unsuccessful — ' . APP_NAME . ' subscription', $body);
    } catch (\Throwable $e) {
        error_log('[InvoiceFlow][Signup] failure email failed: ' . $e->getMessage());
    }
    echo json_encode(['success' => false, 'message' => 'Your payment was not successful. Please try again.']);
    exit;
}

// ── Payment succeeded: create the account (not the user yet — no password) ──
try {
    // Reuse the value signup_payment.php detected — that's what was actually
    // charged, so it must be what gets saved.
    $countryCode = $_SESSION['signup']['country_code'] ?? detectCountryCodeFromIp($_SERVER['REMOTE_ADDR'] ?? null);
    $currency    = $_SESSION['signup']['currency']     ?? getCurrencyFromCountryCode($countryCode);

    $stmt = $db->prepare("
        INSERT INTO accounts (business_name, country_code, plan_slug, subscription_status, subscription_expires_at)
        VALUES (:name, :cc, :plan, 'active', DATE_ADD(CURDATE(), INTERVAL :months MONTH))
    ");
    $stmt->execute([
        ':name'   => $signup['full_name'] . "'s Business",
        ':cc'     => $countryCode,
        ':plan'   => $planSlug,
        ':months' => $termMonths,
    ]);
    $accountId = (int) $db->lastInsertId();

    // Invoicing default_currency intentionally stays unset here — getSetting()
    // falls back to 'USD' until the merchant explicitly picks another one in
    // Settings. It's independent of $currency above, which is only what was
    // charged at signup, not what new invoices should default to.
    $_SESSION['pending_account_id']  = $accountId;
    $_SESSION['signup']['currency']  = $currency;
    $_SESSION['signup']['reference'] = $reference;

    // Sent instantly — don't wait for password creation, which the
    // customer might not finish in this same visit.
    try {
        $template = require __DIR__ . '/../includes/emails/subscription_confirmed.php';
        $body     = $template([
            'full_name'  => $signup['full_name'],
            'category'   => $category,
            'tier_label' => $chosen['label'] ?? '',
            'amount'     => $signup['amount'] ?? $chosen['price'] ?? 0,
            'currency'   => $currency,
            'reference'  => $reference,
            'expires_at' => date('Y-m-d', strtotime("+{$termMonths} months")),
        ]);
        sendEmail($signup['email'], $signup['full_name'], 'Subscription confirmed — ' . APP_NAME, $body);
    } catch (\Throwable $e) {
        error_log('[InvoiceFlow][Signup] confirmation email failed: ' . $e->getMessage());
    }

    echo json_encode(['success' => true, 'account_id' => $accountId]);

} catch (\Throwable $e) {
    error_log('[InvoiceFlow][Signup] account creation failed: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Something went wrong finishing your signup. Please try again.']);
}
