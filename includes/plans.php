<?php
/**
 * InvoiceFlow - Subscription Plan Catalogue
 * File: InvoiceFlow/includes/plans.php
 * Single source of truth for pricing/index.php, the signup/upgrade
 * flow, and the plan-limit gates in includes/functions.php
 * (getPlanTier(), getInvoiceLimit(), getStaffSeatLimit(), etc).
 * NOTE: these slugs still need matching Paystack subscription plan
 * codes created in the Paystack dashboard before checkout can charge
 * anyone for real (see config/payment.php).
 */
return [
    'single' => [
        'label'    => 'Single User',
        'tagline'  => 'For freelancers and solo business owners.',
        'features' => [
            'Saved customers & products',
            'PDF download & email sending',
            'Dashboard & reports',
        ],
        'tiers' => [
            'single_7d' => ['label' => '7 Days',   'price' => 5.99,   'invoice_limit' => 10,  'staff_seats' => 1],
            'single_1m' => ['label' => '1 Month',  'price' => 16.99,  'invoice_limit' => 30,  'staff_seats' => 1],
            'single_3m' => ['label' => '3 Months', 'price' => 49.99,  'invoice_limit' => 50,  'staff_seats' => 1],
            'single_6m' => ['label' => '6 Months', 'price' => 99.99,  'invoice_limit' => 100, 'staff_seats' => 1, 'best' => true],
            'single_1y' => ['label' => '1 Year',   'price' => 199.99, 'invoice_limit' => 200, 'staff_seats' => 1],
        ],
    ],
    'business' => [
        'label'    => 'Business',
        'tagline'  => 'For small teams billing at scale.',
        'features' => [
            'Everything in Single User',
            'Role-based access (admin/staff)',
            'Online payment links (Paystack)',
            'Team invoice assignment',
            'Advanced reports',
            'Priority support',
        ],
        'tiers' => [
            'business_3m' => ['label' => '3 Months', 'price' => 79.99,  'invoice_limit' => 120, 'staff_seats' => 5],
            'business_6m' => ['label' => '6 Months', 'price' => 150.99, 'invoice_limit' => 200, 'staff_seats' => 10, 'best' => true],
            'business_1y' => ['label' => '1 Year',   'price' => 299.99, 'invoice_limit' => 300, 'staff_seats' => 15],
        ],
    ],
];
