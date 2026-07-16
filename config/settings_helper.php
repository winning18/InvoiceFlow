<?php
/**
 * InvoiceFlow - Settings Helper
 * File: InvoiceFlow/config/settings_helper.php
 *
 * Include once in config/app.php or at the top of any page that needs settings.
 * Provides: getSetting(), getAllSettings()
 *
 * Multi-tenant: settings are scoped per account_id. $accountId defaults to
 * the logged-in user's session account when omitted; public pages (pay/*)
 * must pass the invoice's account_id explicitly. Cached per-account so a
 * single script run (e.g. cron/cron_reminders.php looping multiple
 * accounts) never mixes one tenant's settings into another's.
 */

function getSetting(string $key, string $default = '', ?int $accountId = null): string {
    static $cache = [];
    $accountId ??= (int) ($_SESSION['account_id'] ?? 0);

    if (!isset($cache[$accountId])) {
        try {
            $stmt = Database::getInstance()->prepare(
                "SELECT `key`, `value` FROM settings WHERE account_id = :aid"
            );
            $stmt->execute([':aid' => $accountId]);
            $cache[$accountId] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (\Throwable $e) {
            $cache[$accountId] = [];
        }
    }
    return $cache[$accountId][$key] ?? $default;
}

function getAllSettings(?int $accountId = null): array {
    static $cache = [];
    $accountId ??= (int) ($_SESSION['account_id'] ?? 0);

    if (!isset($cache[$accountId])) {
        try {
            $stmt = Database::getInstance()->prepare(
                "SELECT `key`, `value` FROM settings WHERE account_id = :aid"
            );
            $stmt->execute([':aid' => $accountId]);
            $cache[$accountId] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (\Throwable $e) {
            $cache[$accountId] = [];
        }
    }
    return $cache[$accountId];
}
