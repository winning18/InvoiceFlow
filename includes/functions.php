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
     * True once an account's subscription_expires_at has passed —
     * checked live against the date rather than trusting
     * subscription_status, since that only gets flipped to 'expired'
     * by the daily cron and shouldn't be the sole gate. NULL expiry
     * (legacy/manual accounts with no subscription lifecycle) never
     * counts as expired. A cancelled-but-not-yet-expired account keeps
     * access until this date too — cancellation only stops renewal.
     */
    function isSubscriptionExpired(int $accountId): bool {
        $stmt = Database::getInstance()->prepare(
            "SELECT subscription_expires_at FROM accounts WHERE id = :id"
        );
        $stmt->execute([':id' => $accountId]);
        $expiresAt = $stmt->fetchColumn();
        return $expiresAt !== false && $expiresAt !== null && $expiresAt < date('Y-m-d');
    }

    /**
     * Looks up a tier (e.g. 'single_7d', 'business_3m') in
     * includes/plans.php and returns it with a 'group' key
     * ('single'|'business') merged in. Null for an unrecognized or
     * missing slug — legacy/manually-created accounts have no
     * plan_slug and are meant to fail OPEN (unrestricted), same as
     * isSubscriptionExpired() treats a null expiry as "not expired".
     */
    function getPlanTier(?string $planSlug): ?array {
        if (!$planSlug) return null;
        static $plans = null;
        $plans ??= require __DIR__ . '/plans.php';
        foreach ($plans as $group => $plan) {
            if (isset($plan['tiers'][$planSlug])) {
                return $plan['tiers'][$planSlug] + ['group' => $group, 'plan_label' => $plan['label']];
            }
        }
        return null;
    }

    /**
     * The tier for a given account, or null (see getPlanTier()).
     */
    function getAccountPlanTier(int $accountId): ?array {
        $stmt = Database::getInstance()->prepare("SELECT plan_slug FROM accounts WHERE id = :id");
        $stmt->execute([':id' => $accountId]);
        return getPlanTier($stmt->fetchColumn() ?: null);
    }

    /**
     * True only for a recognized single-user-plan account. Legacy
     * accounts with no/unknown plan_slug are NOT treated as single —
     * they fail open and keep whatever access they already had.
     */
    function isSinglePlanAccount(int $accountId): bool {
        $tier = getAccountPlanTier($accountId);
        return $tier !== null && $tier['group'] === 'single';
    }

    /**
     * Invoices created since the account's current plan term started
     * (accounts.plan_started_at — set at signup and at every upgrade).
     * Falls back to counting all-time if plan_started_at is unset
     * (shouldn't happen post-migration, but keeps this safe either way).
     */
    function getInvoiceCountForCurrentTerm(int $accountId): int {
        $stmt = Database::getInstance()->prepare("
            SELECT COUNT(*) FROM invoices i
            JOIN accounts a ON a.id = i.account_id
            WHERE i.account_id = :aid
              AND (a.plan_started_at IS NULL OR i.created_at >= a.plan_started_at)
        ");
        $stmt->execute([':aid' => $accountId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * True once the account has reached (or passed) its plan tier's
     * invoice_limit for the current term. False for legacy/unknown
     * plans (no limit to enforce) — mirrors getPlanTier()'s fail-open
     * behavior.
     */
    function isInvoiceLimitReached(int $accountId): bool {
        $tier = getAccountPlanTier($accountId);
        if ($tier === null || !isset($tier['invoice_limit'])) return false;
        return getInvoiceCountForCurrentTerm($accountId) >= $tier['invoice_limit'];
    }

    /**
     * Active (non-deactivated) user seats currently on the account.
     */
    function getStaffSeatCount(int $accountId): int {
        $stmt = Database::getInstance()->prepare(
            "SELECT COUNT(*) FROM users WHERE account_id = :aid AND is_active = 1"
        );
        $stmt->execute([':aid' => $accountId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * True once the account has reached (or passed) its plan tier's
     * staff_seats limit. False for legacy/unknown plans.
     */
    function isStaffSeatLimitReached(int $accountId): bool {
        $tier = getAccountPlanTier($accountId);
        if ($tier === null || !isset($tier['staff_seats'])) return false;
        return getStaffSeatCount($accountId) >= $tier['staff_seats'];
    }

    /**
     * Subscription term length for a plan slug, as a 'Y-m-d' expiry
     * date computed from today. Shared by auth/signup_verify.php (new
     * account) and settings/upgrade_verify.php (existing account) so
     * the two purchase paths can never drift apart on term length.
     * Day-based for the 7-day tier, calendar-month-based for the rest.
     */
    function getPlanExpiryDate(string $planSlug): string {
        $termSpecs = [
            'single_7d'   => ['unit' => 'D', 'value' => 7],
            'single_1m'   => ['unit' => 'M', 'value' => 1],
            'single_3m'   => ['unit' => 'M', 'value' => 3],
            'single_6m'   => ['unit' => 'M', 'value' => 6],
            'single_1y'   => ['unit' => 'M', 'value' => 12],
            'business_3m' => ['unit' => 'M', 'value' => 3],
            'business_6m' => ['unit' => 'M', 'value' => 6],
            'business_1y' => ['unit' => 'M', 'value' => 12],
        ];
        $spec = $termSpecs[$planSlug] ?? ['unit' => 'M', 'value' => 1];
        $expiresAt = new DateTime('today');
        $expiresAt->add(new DateInterval('P' . $spec['value'] . $spec['unit']));
        return $expiresAt->format('Y-m-d');
    }

    /**
     * Password complexity policy shared by every password field in the
     * app (signup, reset, profile change-password, staff creation):
     * 8+ chars, at least one uppercase, one lowercase, one digit, one
     * symbol. Returns a list of human-readable error strings — empty
     * means the password passes.
     */
    function validatePasswordComplexity(string $password): array {
        $errors = [];
        if (strlen($password) < 8)               $errors[] = 'Password must be at least 8 characters.';
        if (!preg_match('/[A-Z]/', $password))    $errors[] = 'Password must include at least one uppercase letter.';
        if (!preg_match('/[a-z]/', $password))    $errors[] = 'Password must include at least one lowercase letter.';
        if (!preg_match('/[0-9]/', $password))    $errors[] = 'Password must include at least one number.';
        if (!preg_match('/[^A-Za-z0-9]/', $password)) $errors[] = 'Password must include at least one symbol (e.g. ! @ # $ %).';
        return $errors;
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
     *
     * @deprecated for new call sites — this renders a literal inline
     * style="background:#hex" attribute, which no CSS dark-mode rule
     * can ever override (inline styles beat any stylesheet selector).
     * Kept only because it's still called from a couple of places;
     * new web UI should use statusBadgeHtml() below instead, which is
     * class-based and themes correctly. This function is NOT used by
     * PDF or email rendering (those call getStatusColor() directly),
     * so it's safe to leave as-is rather than risk that surface.
     */
    function statusBadge(string $status): string {
        $sc = getStatusColor($status);
        return '<span class="badge rounded-pill px-3 py-2" style="background:' . e($sc['bg']) . ';color:' . e($sc['text']) . ';">'
             . ucfirst(e($status))
             . '</span>';
    }

    /**
     * ── Web-only status badge system ─────────────────────────────
     * Separate from getStatusColor()/statusBadge() above on purpose:
     * those two are shared with PDF and email rendering, which must
     * never change with the app's theme (hard requirement). Nothing
     * below this point is called from invoices/pdf.php,
     * includes/guest_pdf_template.php, or any includes/emails/*.php
     * template — grep before wiring a new caller to any of these in
     * from those surfaces.
     *
     * Statuses are never encoded by color alone: every badge carries
     * both an icon and a text label. 'cancelled'/'voided' render with
     * the same muted treatment as 'draft' — they're terminal, inert
     * states, not part of the five-stage lifecycle.
     */

    /** The five-stage invoice lifecycle, in order — never alphabetical. */
    function getStatusLifecycleOrder(): array {
        return ['draft', 'sent', 'partial', 'overdue', 'paid'];
    }

    /**
     * @return array{class: string, label: string, icon: string}
     */
    function getStatusMeta(string $status): array {
        $map = [
            'draft'     => ['class' => 'draft',   'label' => 'Draft',     'icon' => 'bi-file-earmark'],
            'sent'      => ['class' => 'sent',     'label' => 'Sent',      'icon' => 'bi-send'],
            'partial'   => ['class' => 'partial',  'label' => 'Partial',  'icon' => 'bi-pie-chart'],
            'overdue'   => ['class' => 'overdue',  'label' => 'Overdue',  'icon' => 'bi-exclamation-triangle'],
            'paid'      => ['class' => 'paid',     'label' => 'Paid',     'icon' => 'bi-check-circle'],
            'cancelled' => ['class' => 'draft',    'label' => 'Cancelled','icon' => 'bi-slash-circle'],
            'voided'    => ['class' => 'draft',    'label' => 'Voided',   'icon' => 'bi-slash-circle'],
        ];
        return $map[$status] ?? $map['draft'];
    }

    /**
     * Themeable status badge for the web UI — a CSS class instead of
     * an inline style, so it responds to html.dark like everything
     * else. Pass $amountPaid/$total for 'partial' so the badge shows
     * "Partial — 45.00 of 120.00" plus a small progress track, not
     * just a color: partial is the one status where hue alone tells
     * the viewer nothing actionable.
     */
    function statusBadgeHtml(string $status, ?float $amountPaid = null, ?float $total = null, ?string $currencyCode = null): string {
        $meta = getStatusMeta($status);
        $label = e($meta['label']);

        if ($status === 'partial' && $amountPaid !== null && $total !== null && $total > 0) {
            $pct   = max(0, min(100, ($amountPaid / $total) * 100));
            $label = 'Partial — ' . e(formatCurrency($amountPaid, $currencyCode)) . ' of ' . e(formatCurrency($total, $currencyCode));
            return '<span class="status-badge status-badge--' . $meta['class'] . '">'
                 . '<i class="bi ' . $meta['icon'] . '"></i> ' . $label
                 . '<span class="status-badge-track"><span style="width:' . round($pct) . '%"></span></span>'
                 . '</span>';
        }

        return '<span class="status-badge status-badge--' . $meta['class'] . '">'
             . '<i class="bi ' . $meta['icon'] . '"></i> ' . $label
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

    /**
     * Generates and emails a 6-digit login verification code, expiring
     * in 5 minutes. Invalidates any previous outstanding code for the
     * same user first, so only the most recently sent code is valid.
     */
    function sendLoginOtp(int $userId, string $email, string $name): bool {
        $db   = Database::getInstance();
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $db->prepare("DELETE FROM login_otps WHERE user_id = :uid AND used_at IS NULL")
           ->execute([':uid' => $userId]);
        $db->prepare("
            INSERT INTO login_otps (user_id, code_hash, expires_at)
            VALUES (:uid, :hash, DATE_ADD(NOW(), INTERVAL 5 MINUTE))
        ")->execute([':uid' => $userId, ':hash' => hash('sha256', $code)]);

        require_once __DIR__ . '/../config/mail.php';
        require_once __DIR__ . '/../vendor/autoload.php';

        $body = 'Hi ' . e($name) . ',<br><br>'
              . 'Your ' . e(APP_NAME) . ' login code is:<br>'
              . '<div style="font-size:28px;font-weight:bold;letter-spacing:6px;margin:14px 0;">' . e($code) . '</div>'
              . 'This code expires in 5 minutes.<br><br>'
              . 'If you did not try to log in, you can safely ignore this email.';

        return sendEmail($email, $name, 'Your ' . APP_NAME . ' login code', $body);
    }

    /**
     * ── Theme preference ─────────────────────────────────────────
     * Three states: 'light' | 'dark' | 'system'. The cookie (not the
     * DB) is what includes/header.php reads to decide the <html> class
     * on every request, so the correct theme renders server-side
     * before any CSS loads — no client-side lookup, no flash. The DB
     * column (users.theme_preference) is only for cross-device persistence;
     * completeLogin() copies it into the cookie at sign-in time.
     */
    function validThemePreference(string $pref): string {
        return in_array($pref, ['light', 'dark', 'system'], true) ? $pref : 'system';
    }

    function setThemeCookie(string $pref): void {
        setcookie('if_theme', validThemePreference($pref), [
            'expires'  => time() + (86400 * 400), // ~13 months, browser cap
            'path'     => '/',
            'httponly' => false, // the tiny system-preference script needs to read/confirm it client-side
            'samesite' => 'Lax',
        ]);
    }

    /**
     * 'dark' -> render class="dark" immediately, no flash.
     * 'light' -> render no class, nothing further to do.
     * 'system' -> server genuinely cannot know the OS preference; render
     * no class and let the inline head script (see header.php) add it
     * synchronously before first paint.
     */
    function resolveThemeClass(): string {
        $pref = validThemePreference($_COOKIE['if_theme'] ?? 'system');
        return $pref === 'dark' ? 'dark' : '';
    }

    function currentThemePreference(): string {
        return validThemePreference($_COOKIE['if_theme'] ?? 'system');
    }

    /**
     * Finishes authenticating a user who has already passed both the
     * password check and (when applicable) email OTP verification —
     * shared by auth/login_process.php (no OTP configured) and
     * auth/verify_otp.php (OTP confirmed) so there is exactly one place
     * that establishes a logged-in session.
     */
    function completeLogin(array $user, bool $rememberMe): never {
        $db = Database::getInstance();

        // Regenerate session ID — prevent session fixation
        session_regenerate_id(true);

        $_SESSION['user_id']     = (int) $user['id'];
        $_SESSION['account_id']  = (int) $user['account_id'];
        $_SESSION['user_name']   =       $user['name'];
        $_SESSION['user_email']  =       $user['email'];
        $_SESSION['user_role']   =       $user['role'];
        $_SESSION['user_avatar'] = $user['avatar'] ?? null;

        // Mirror the account's saved theme choice into the cookie so a
        // fresh browser/device renders the right theme from the very
        // first authenticated page — no flash, no client-side lookup.
        setThemeCookie($user['theme_preference'] ?? 'system');

        // Force password change on first login if required
        if (!empty($user['must_change_password'])) {
            $_SESSION['force_password_change'] = true;
            $db->prepare("UPDATE users SET last_login = NOW() WHERE id = :id")->execute([':id' => $user['id']]);
            redirect('/users/profile.php?change_password=1');
        }

        // ── Remember Me ──────────────────────────────────────────
        if ($rememberMe) {
            setcookie('remember_email', $user['email'], [
                'expires'  => time() + (86400 * 30),
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
        } else {
            setcookie('remember_email', '', time() - 3600, '/');
        }

        $db->prepare("UPDATE users SET last_login = NOW() WHERE id = :id")->execute([':id' => $user['id']]);

        redirect('/dashboard/index.php');
    }
}