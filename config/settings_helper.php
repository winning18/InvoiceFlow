<?php
/**
 * InvoiceFlow - Settings Helper
 * File: InvoiceFlow/config/settings_helper.php
 *
 * Include once in config/app.php or at the top of any page that needs settings.
 * Provides: getSetting(), getAllSettings()
 */

function getSetting(string $key, string $default = ''): string {
    static $cache = null;
    if ($cache === null) {
        try {
            $cache = Database::getInstance()
                ->query("SELECT `key`, `value` FROM settings")
                ->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (\Throwable $e) {
            $cache = [];
        }
    }
    return $cache[$key] ?? $default;
}

function getAllSettings(): array {
    static $all = null;
    if ($all === null) {
        try {
            $all = Database::getInstance()
                ->query("SELECT `key`, `value` FROM settings")
                ->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (\Throwable $e) {
            $all = [];
        }
    }
    return $all;
}
