<?php
/**
 * InvoiceFlow - Cron: Refresh Cached FX Rates
 * File: InvoiceFlow/cron/cron_fx_rates.php
 *
 * Pulls latest rates from the provider configured in config/fx.php and
 * upserts them into exchange_rates. Request-time code never calls the
 * provider directly — it reads this cache via getExchangeRate().
 *
 * Crontab line (daily, matches config/fx.php's cache_ttl_hours = 24):
 * 0 3 * * * /Applications/XAMPP/xamppfiles/bin/php /Applications/XAMPP/xamppfiles/htdocs/InvoiceFlow/cron/cron_fx_rates.php >> /tmp/invoiceflow_fx_rates.log 2>&1
 */

define('CRON_MODE', true);
require_once __DIR__ . '/../config/app.php';

$rates = fetchLatestRates();

if (empty($rates)) {
    echo "[" . date('Y-m-d H:i:s') . "] FX rate fetch failed — exchange_rates left unchanged.\n";
    exit(1);
}

$db = Database::getInstance();
$stmt = $db->prepare("
    INSERT INTO exchange_rates (currency, rate) VALUES (:currency, :rate)
    ON DUPLICATE KEY UPDATE rate = VALUES(rate)
");

$updated = 0;
foreach ($rates as $currency => $rate) {
    if (!preg_match('/^[A-Z]{3}$/', $currency) || !is_numeric($rate)) continue;
    $stmt->execute([':currency' => $currency, ':rate' => (float) $rate]);
    $updated++;
}

echo "[" . date('Y-m-d H:i:s') . "] Refreshed {$updated} exchange rate(s).\n";
