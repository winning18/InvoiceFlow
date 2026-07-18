<?php
/**
 * InvoiceFlow - Foreign Exchange Helpers
 * File: InvoiceFlow/includes/fx_helper.php
 * Rates are cached in the exchange_rates table (see config/fx.php for the
 * provider/base currency) and refreshed by cron/cron_fx_rates.php.
 */

if (!function_exists('fetchLatestRates')) {

    /**
     * Calls the FX provider for fresh rates against config/fx.php's
     * base_currency. Used only by cron/cron_fx_rates.php to refill the
     * exchange_rates cache — request-time code should call
     * getExchangeRate() instead.
     *
     * @return array<string,float> currency code => rate, or [] on failure.
     */
    function fetchLatestRates(): array {
        $fxCfg = require __DIR__ . '/../config/fx.php';

        if (str_contains($fxCfg['api_key'], 'REPLACE')) {
            error_log('[InvoiceFlow][FX] No API key configured in config/fx.php — skipping fetch.');
            return [];
        }

        $url = rtrim($fxCfg['api_base_url'], '/') . '/' . $fxCfg['api_key'] . '/latest/' . $fxCfg['base_currency'];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $result = json_decode((string) $response, true);

        if ($httpCode !== 200 || ($result['result'] ?? '') !== 'success' || empty($result['conversion_rates'])) {
            error_log('[InvoiceFlow][FX] Rate fetch failed (HTTP ' . $httpCode . '): ' . substr((string) $response, 0, 300));
            return [];
        }

        return $result['conversion_rates'];
    }

}

if (!function_exists('getExchangeRate')) {

    /**
     * Reads a cached rate (units of $currency per 1 base_currency).
     * Returns null if the currency is the base currency (rate is trivially
     * 1.0), or if no cached rate exists yet — callers must decide their own
     * fallback (this project's convention: fall back to base_currency).
     */
    function getExchangeRate(string $currency): ?float {
        $fxCfg    = require __DIR__ . '/../config/fx.php';
        $currency = strtoupper(trim($currency));

        if ($currency === $fxCfg['base_currency']) {
            return 1.0;
        }

        $stmt = Database::getInstance()->prepare(
            "SELECT rate FROM exchange_rates WHERE currency = :currency"
        );
        $stmt->execute([':currency' => $currency]);
        $rate = $stmt->fetchColumn();

        return $rate !== false ? (float) $rate : null;
    }

}

if (!function_exists('convertFromUsd')) {

    /**
     * Converts an amount in config/fx.php's base_currency (USD) to
     * $toCurrency using the cached rate. Returns null (not a silent
     * fallback) when no rate is available, so callers can explicitly
     * decide to bill in the base currency instead.
     */
    function convertFromUsd(float $amountUsd, string $toCurrency): ?float {
        $rate = getExchangeRate($toCurrency);

        return $rate === null ? null : round($amountUsd * $rate, 2);
    }

}
