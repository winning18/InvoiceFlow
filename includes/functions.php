<?php
/**
 * InvoiceFlow - Global Helper Functions
 * File: invoiceflow/includes/functions.php
 */

if (!function_exists('e')) {

    /**
     * XSS-safe output escaping
     */
    function e(mixed $value): string {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * HTTP Redirect
     * NOTE: No session_write_close() here — that was causing
     * the session to reset between pages.
     */
    function redirect(string $path): never {
        // Always treat $path as an app-relative path (e.g. '/auth/login.php')
        header('Location: ' . APP_URL . $path);
        exit;
    }

    /**
     * requireLogin()
     * Call this at the top of EVERY protected page.
     * If user is not logged in, send them to login page.
     * Strictly enforces first-login password change when required.
     */
    function requireLogin(): void
{
    // Not logged in at all
    if (empty($_SESSION['user_id'])) {
        setFlash('warning', 'Please sign in to continue.');
        redirect('/auth/login.php');
    }

    // Enforce forced password change
    $force = !empty($_SESSION['force_password_change']);

    if ($force) {
        // Current URL path (no query string)
        $currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '';

        // Are we already on the profile page?
        $isProfile = str_ends_with($currentPath, '/users/profile.php');

        // Did the URL include ?change_password=1
        $wantsChange = isset($_GET['change_password']) && $_GET['change_password'] == '1';

        // If user tries to go anywhere else, push them back to forced-change page
        if (!$isProfile || !$wantsChange) {
            redirect('/users/profile.php?change_password=1');
        }
    }
}

    /**
     * Store a one-time flash message
     */
    function setFlash(string $type, string $message): void {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }

    /**
     * Retrieve and clear flash message
     */
    function getFlash(): ?array {
        if (!empty($_SESSION['flash'])) {
            $flash = $_SESSION['flash'];
            unset($_SESSION['flash']);
            return $flash;
        }
        return null;
    }

    /**
     * Generate CSRF token
     */
    function csrfToken(): string {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Verify CSRF token — timing-safe
     */
    function verifyCsrf(string $token): bool {
        return !empty($_SESSION['csrf_token'])
            && hash_equals($_SESSION['csrf_token'], $token);
    }

    /**
     * Generate next invoice number: INV-YYYYMM-XXXX
     */
    function generateInvoiceNumber(): string {
        $db     = Database::getInstance();
        $prefix = 'INV-' . date('Ym') . '-';
        $stmt   = $db->prepare(
            "SELECT COUNT(*) FROM invoices
             WHERE invoice_number LIKE :prefix"
        );
        $stmt->execute([':prefix' => $prefix . '%']);
        $count = (int) $stmt->fetchColumn();
        return $prefix . str_pad($count + 1, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Format amount as currency string
     */
    function formatCurrency(float $amount): string {
        return APP_CURRENCY_SYMBOL . number_format($amount, 2);
    }

    /**
     * Format MySQL date to readable string
     */
    function formatDate(?string $date): string {
        if (!$date || $date === '0000-00-00') return '—';
        return date('M d, Y', strtotime($date));
    }

    /**
     * Bootstrap status badge HTML
     */
    function statusBadge(string $status): string {
        $map = [
            'draft'     => 'secondary',
            'sent'      => 'primary',
            'paid'      => 'success',
            'partial'   => 'info',
            'overdue'   => 'danger',
            'cancelled' => 'dark',
        ];
        $color = $map[$status] ?? 'secondary';
        return '<span class="badge bg-' . $color
             . ' rounded-pill px-3 py-2">'
             . ucfirst(e($status))
             . '</span>';
    }

    /**
     * Check user role
     */
    function hasRole(string $role): bool {
        return ($_SESSION['user_role'] ?? '') === $role;
    }

    /**
     * Check if admin
     */
    function isAdmin(): bool {
        return hasRole('admin');
    }
}