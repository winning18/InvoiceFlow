<?php
/**
 * InvoiceFlow - Cron: Purge Expired Guest Sessions
 * File: InvoiceFlow/cron/cron_guest_cleanup.php
 *
 * Deletes any guest_sessions row past its 1-hour expiry. Children
 * (guest_customers, guest_products, guest_invoices, guest_invoice_items)
 * cascade automatically via FK ON DELETE CASCADE.
 *
 * Run every 5 minutes via cron (expiry is already enforced at
 * read-time by getGuestSession() — this just reclaims storage).
 * Crontab line (5-minute schedule, run separately from this file):
 * every 5th minute -> /Applications/XAMPP/xamppfiles/bin/php /Applications/XAMPP/xamppfiles/htdocs/InvoiceFlow/cron/cron_guest_cleanup.php >> /tmp/invoiceflow_guest_cleanup.log 2>&1
 */

define('CRON_MODE', true);
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/guest_session.php';

$db = Database::getInstance();

// Delete uploaded logo files for sessions about to be purged — the DB
// row disappears via cascade, but the file on disk needs an explicit unlink.
$logoStmt = $db->prepare("SELECT business_logo FROM guest_sessions WHERE expires_at <= NOW() AND business_logo IS NOT NULL");
$logoStmt->execute();
$filesDeleted = 0;
foreach ($logoStmt->fetchAll(PDO::FETCH_COLUMN) as $logoPath) {
    deleteGuestLogoFile($logoPath);
    $filesDeleted++;
}

$stmt = $db->prepare("DELETE FROM guest_sessions WHERE expires_at <= NOW()");
$stmt->execute();

echo "[" . date('Y-m-d H:i:s') . "] Purged {$stmt->rowCount()} expired guest session(s), removed {$filesDeleted} logo file(s).\n";
