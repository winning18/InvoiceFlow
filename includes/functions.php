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
     * Truncates to a max length before a value reaches a VARCHAR column,
     * so an over-long direct API POST (bypassing the form's HTML
     * maxlength) gets silently capped instead of throwing a "Data too
     * long" DB error under strict SQL mode.
     */
    function capLen(string $value, int $max): string {
        return mb_substr($value, 0, $max);
    }

    /**
     * Validates an uploaded image by its actual decoded content — never
     * the client-supplied Content-Type header or filename extension,
     * both of which are attacker-controlled and were previously trusted
     * here, letting a .php file with a spoofed image/png header land in
     * a web-accessible uploads/ directory. Returns a safe extension
     * (e.g. ".png") derived from the real image bytes, or null if the
     * file isn't a genuine image of an allowed type.
     */
    function validateUploadedImage(array $file, int $maxSize, array $allowedTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP]): ?string {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return null;
        if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxSize) return null;
        if (!is_uploaded_file($file['tmp_name'] ?? '')) return null;

        $info = @getimagesize($file['tmp_name']);
        if ($info === false || !in_array($info[2], $allowedTypes, true)) return null;

        return image_type_to_extension($info[2]); // includes the leading dot, e.g. ".png"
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
    // Not logged in at all — send to the homepage, where the login
    // overlay modal (includes/public_footer.php) is available.
    if (empty($_SESSION['user_id'])) {
        setFlash('warning', 'Please sign in to continue.');
        redirect('/index.php');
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
     * Scoped per account so tenants never collide or reveal each
     * other's invoice volume via the sequence.
     */
    function generateInvoiceNumber(?int $accountId = null): string {
        $accountId ??= (int) ($_SESSION['account_id'] ?? 0);
        $db     = Database::getInstance();
        $prefix = 'INV-' . date('Ym') . '-';
        $stmt   = $db->prepare(
            "SELECT COUNT(*) FROM invoices
             WHERE account_id = :aid AND invoice_number LIKE :prefix"
        );
        $stmt->execute([':aid' => $accountId, ':prefix' => $prefix . '%']);
        $count = (int) $stmt->fetchColumn();
        return $prefix . str_pad($count + 1, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Format amount as currency string. Pass $currencyCode (e.g. from an
     * invoice's own `currency` column) to label it correctly — omitting it
     * keeps the old app-wide APP_CURRENCY_SYMBOL behavior for call sites
     * that don't have one record's currency to point to (e.g. dashboard
     * totals aggregated across invoices).
     */
    function formatCurrency(float $amount, ?string $currencyCode = null): string {
        $symbol = $currencyCode !== null ? getCurrencySymbol($currencyCode) : APP_CURRENCY_SYMBOL;
        return $symbol . number_format($amount, 2);
    }

    /**
     * Format MySQL date to readable string
     */
    function formatDate(?string $date): string {
        if (!$date || $date === '0000-00-00') return '—';
        return date('M d, Y', strtotime($date));
    }

    /**
     * Single source of truth for invoice-status colors (web + PDF, account
     * + guest) — the 4-color status palette only distinguishes Paid /
     * Pending / Overdue / Draft, so statuses that aren't literally one of
     * those four map onto whichever is closest: 'sent' and 'partial' are
     * still awaiting money (Pending); 'cancelled' and 'voided' are inert,
     * same as Draft.
     *
     * @return array{bg: string, text: string}
     */
    function getStatusColor(string $status): array {
        $map = [
            'draft'     => ['bg' => '#F1F5F9', 'text' => '#64748B'], // Draft
            'sent'      => ['bg' => '#FFFBEB', 'text' => '#D97706'], // Pending
            'partial'   => ['bg' => '#FFFBEB', 'text' => '#D97706'], // Pending
            'paid'      => ['bg' => '#ECFDF5', 'text' => '#059669'], // Paid
            'overdue'   => ['bg' => '#FFF1F2', 'text' => '#E11D48'], // Overdue
            'cancelled' => ['bg' => '#F1F5F9', 'text' => '#64748B'], // Draft
            'voided'    => ['bg' => '#F1F5F9', 'text' => '#64748B'], // Draft
        ];
        return $map[$status] ?? $map['draft'];
    }

    /**
     * Status badge HTML using getStatusColor() above.
     */
    function statusBadge(string $status): string {
        $sc = getStatusColor($status);
        return '<span class="badge rounded-pill px-3 py-2" style="background:' . e($sc['bg']) . ';color:' . e($sc['text']) . ';">'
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

    /**
     * Send an HTML email via PHPMailer/SMTP.
     * Caller must require_once vendor/autoload.php and config/mail.php
     * first (not done here, to avoid loading PHPMailer on every page).
     */
    function sendEmail(string $toEmail, string $toName, string $subject, string $htmlBody): bool {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host        = MAIL_HOST;
            $mail->SMTPAuth    = true;
            $mail->Username    = MAIL_USERNAME;
            $mail->Password    = MAIL_PASSWORD;
            $mail->SMTPSecure  = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port        = 465;
            $mail->Timeout     = 30;
            $mail->CharSet     = 'UTF-8';
            $mail->SMTPDebug   = \PHPMailer\PHPMailer\SMTP::DEBUG_OFF;
            $mail->SMTPOptions = [
                'ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true],
            ];

            $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
            $mail->addAddress($toEmail, $toName);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;
            $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>'], "\n", $htmlBody));
            $mail->send();

            return true;
        } catch (\Exception $e) {
            error_log('[InvoiceFlow] Email send failed: ' . $mail->ErrorInfo);
            return false;
        }
    }
}