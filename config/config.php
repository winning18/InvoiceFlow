<?php
/**
 * InvoiceFlow - App Configuration
 * File: invoiceflow/config/config.php
 */

// ── Environment ───────────────────────────────────────────────
define('APP_ENV', 'development');

// ── Application ───────────────────────────────────────────────
define('APP_NAME',            'InvoiceFlow');
define('APP_VERSION',         '1.0.0');

// !! CRITICAL FIX — match your EXACT folder name on disk !!
// macOS is case-sensitive. Folder = InvoiceFlow not invoiceflow
define('APP_URL', 'http://localhost/InvoiceFlow/');

define('APP_TIMEZONE',        'America/New_York');

// ── Currency ──────────────────────────────────────────────────
define('APP_CURRENCY',        'USD');
define('APP_CURRENCY_SYMBOL', '$');

// ── Tax ───────────────────────────────────────────────────────
define('TAX_RATE_DEFAULT',    10.0);

// ── Database ──────────────────────────────────────────────────
define('DB_HOST', '127.0.0.1');
define('DB_NAME',    'invoiceflow_db');
define('DB_USER',    'root');
define('DB_PASS',    '');
define('DB_CHARSET', 'utf8mb4');
define('DB_PORT',    '3306');

// ── Session ───────────────────────────────────────────────────
define('SESSION_LIFETIME', 3600);
define('SESSION_NAME',     'invoiceflow_session');

// ── Security ──────────────────────────────────────────────────
define('BCRYPT_COST', 12);

// ── Uploads ───────────────────────────────────────────────────
define('UPLOAD_DIR',           __DIR__ . '/../uploads/');
define('UPLOAD_MAX_SIZE',      2097152);
define('UPLOAD_ALLOWED_TYPES', ['image/jpeg', 'image/png', 'image/webp']);

// ── Pagination ────────────────────────────────────────────────
define('ROWS_PER_PAGE', 15);

// ── Error Reporting ───────────────────────────────────────────
if (APP_ENV === 'development') {
    ini_set('display_errors',         1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors',         0);
    ini_set('display_startup_errors', 0);
    ini_set('log_errors',             1);
    ini_set('error_log', __DIR__ . '/../logs/php_errors.log');
    error_reporting(E_ALL);
}