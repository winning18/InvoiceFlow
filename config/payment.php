<?php
/**
 * InvoiceFlow - Paystack Payment Configuration
 * File: InvoiceFlow/config/payment.php
 */
return [
    'paystack_public_key'     => 'pk_test_REPLACE_WITH_YOUR_PUBLIC_KEY',
    'paystack_secret_key'     => 'sk_test_REPLACE_WITH_YOUR_SECRET_KEY',
    'paystack_webhook_secret' => 'REPLACE_WITH_YOUR_WEBHOOK_SECRET',
    'default_currency'        => 'GHS',
    'supported_currencies'    => ['GHS', 'USD', 'GBP', 'EUR'],
    'payment_page_title'      => 'Secure Payment',
    'payment_page_color'      => '#0d6efd',
    'token_expires_days'      => null,
    'allow_partial'           => true,
    'min_partial_percent'     => 10,
    'notify_admin_on_payment' => true,
    'notify_customer_receipt' => true,
];