<?php
/**
 * InvoiceFlow - Subscription Plan Catalogue
 * File: InvoiceFlow/includes/plans.php
 * Single source of truth for pricing/index.php and the signup flow.
 * NOTE: these slugs still need matching Paystack subscription plan
 * codes created in the Paystack dashboard before checkout can charge
 * anyone for real (see config/payment.php).
 */
return [
    'single' => [
        'label'    => 'Single User',
        'tagline'  => 'For freelancers and solo business owners.',
        'features' => [
            'Unlimited invoices',
            'Saved customers & products',
            'PDF download & email sending',
            'Online payment links (Paystack)',
            'Dashboard & reports',
            '1 user seat',
        ],
        'tiers' => [
            'single_7d' => ['label' => '7 Days',   'price' => 5.99],
            'single_1m' => ['label' => '1 Month',  'price' => 16.99],
            'single_3m' => ['label' => '3 Months', 'price' => 49.99],
            'single_6m' => ['label' => '6 Months', 'price' => 99.99, 'best' => true],
            'single_1y' => ['label' => '1 Year',   'price' => 199.99],
        ],
    ],
    'business' => [
        'label'    => 'Business',
        'tagline'  => 'For small teams billing at scale.',
        'features' => [
            'Everything in Single User',
            'Multiple staff user seats',
            'Role-based access (admin/staff)',
            'Team invoice assignment',
            'Advanced reports',
            'Priority support',
        ],
        'tiers' => [
            'business_3m' => ['label' => '3 Months', 'price' => 79.99],
            'business_6m' => ['label' => '6 Months', 'price' => 150.99, 'best' => true],
            'business_1y' => ['label' => '1 Year',   'price' => 299.99],
        ],
    ],
];
