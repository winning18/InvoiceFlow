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
// Subscription term per plan slug — 'unit' + 'value' fed straight into a
// DateTime interval, so day-based tiers (7-day) and month-based tiers
// both compute an exact calendar expiry (not a day-count approximation
// of "1 month").
$termSpecs = [
    'single_7d'   => ['unit' => 'D', 'value' => 7],
    'single_1m'   => ['unit' => 'M', 'value' => 1],
    'single_3m'   => ['unit' => 'M', 'value' => 3],
    'single_6m'   => ['unit' => 'M', 'value' => 6],
    'single_1y'   => ['unit' => 'M', 'value' => 12],
    'business_3m' => ['unit' => 'M', 'value' => 3],
    'business_6m' => ['unit' => 'M', 'value' => 6],
    'business_1y' => ['unit' => 'M', 'value' => 12],
];
$termSpec = $termSpecs[$planSlug] ?? ['unit' => 'M', 'value' => 1];

$expiresAt = new DateTime('today');
$expiresAt->add(new DateInterval('P' . $termSpec['value'] . $termSpec['unit']));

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
        VALUES (:name, :cc, :plan, 'active', :expires)
    ");
    $stmt->execute([
        ':name'    => $signup['full_name'] . "'s Business",
        ':cc'      => $countryCode,
        ':plan'    => $planSlug,
        ':expires' => $expiresAt->format('Y-m-d'),
    ]);
    $accountId = (int) $db->lastInsertId();

    // Seed the new account's business settings from what they just entered
    // on the payment step, so Settings isn't blank on first login — the
    // merchant can still change any of this later.
    $billingCountry = capLen(trim($_POST['billing_country'] ?? ''), 100);
    $initialSettings = [
        'business_name'    => $signup['full_name'] . "'s Business",
        'business_email'   => $signup['email'],
        'business_phone'   => capLen(trim($_POST['billing_phone']   ?? ''), 30),
        'business_address' => trim($_POST['billing_address'] ?? ''),
        'business_city'    => capLen(trim($_POST['billing_city']    ?? ''), 100),
        'business_state'   => capLen(trim($_POST['billing_state']   ?? ''), 100),
        'business_zip'     => capLen(trim($_POST['billing_zip']     ?? ''), 20),
        'business_country' => $billingCountry !== '' ? $billingCountry : 'United States',
    ];
    $settingsStmt = $db->prepare("
        INSERT INTO settings (account_id, `key`, `value`) VALUES (:aid, :k, :v)
        ON DUPLICATE KEY UPDATE `value` = :v2
    ");
    foreach ($initialSettings as $key => $value) {
        $settingsStmt->execute([':aid' => $accountId, ':k' => $key, ':v' => $value, ':v2' => $value]);
    }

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
            'expires_at' => $expiresAt->format('Y-m-d'),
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
