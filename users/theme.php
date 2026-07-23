<?php
/**
 * InvoiceFlow - Save Theme Preference (AJAX)
 * File: InvoiceFlow/users/theme.php
 *
 * Used by both the account-menu quick switcher (includes/navbar.php)
 * and the Preferences card on users/profile.php.
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}
if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Security token invalid.']);
    exit;
}

$pref = validThemePreference($_POST['theme'] ?? 'system');

Database::getInstance()
    ->prepare("UPDATE users SET theme_preference = :pref, updated_at = NOW() WHERE id = :id")
    ->execute([':pref' => $pref, ':id' => (int) $_SESSION['user_id']]);

setThemeCookie($pref);

echo json_encode(['success' => true, 'theme' => $pref]);
