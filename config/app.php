<?php
/**
 * InvoiceFlow - Master Bootstrap
 * File: invoiceflow/config/app.php
 *
 * This file ONLY loads config, database, and functions.
 * It does NOT perform any redirects or session checks.
 * Protected pages call requireLogin() themselves.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/../includes/functions.php';

/**
 * Require admin role for a page.
 * Assumes requireLogin() is defined in includes/functions.php.
 */
function requireAdmin(): void {
    requireLogin();
    if (($_SESSION['user_role'] ?? '') !== 'admin') {
        setFlash('danger', 'Access denied. Admins only.');
        redirect('/dashboard/index.php');
    }
}

// Set timezone
date_default_timezone_set(APP_TIMEZONE);

require_once __DIR__ . '/settings_helper.php';
require_once __DIR__ . '/../includes/currency_helper.php';
require_once __DIR__ . '/../includes/fx_helper.php';
require_once __DIR__ . '/../includes/geo_helper.php';

// Start session once — no redirects here
ini_set('session.cookie_httponly', 1);
ini_set('session.use_strict_mode', 1);
ini_set('session.cookie_samesite', 'Strict');
ini_set('session.gc_maxlifetime',  SESSION_LIFETIME);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}