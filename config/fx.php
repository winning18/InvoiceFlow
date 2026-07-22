<?php
/**
 * InvoiceFlow - Foreign Exchange Configuration
 * File: InvoiceFlow/config/fx.php
 * Rates are quoted as "units of X per 1 base_currency" — plans.php prices
 * are in base_currency, so converting to another currency is price * rate.
 */
return [
    'provider'        => 'exchangerate-api.com',
    'api_key'         => 'REPLACE_WITH_YOUR_EXCHANGERATE_API_KEY',
    'api_base_url'    => 'https://v6.exchangerate-api.com/v6',
    'base_currency'   => 'USD',
    'cache_ttl_hours' => 24,
];
