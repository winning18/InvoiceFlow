<?php
/**
 * InvoiceFlow - Guest (No-Login, No-Subscription) Session Helper
 * File: InvoiceFlow/includes/guest_session.php
 *
 * A guest session is tracked independently of the PHP login session
 * (config/app.php's session_start()) via its own cookie + DB row, so
 * it works with no account and no login at all. Each row in
 * guest_sessions expires 1 hour after creation; cron/cron_guest_cleanup.php
 * purges expired rows (children cascade via FK).
 */

const GUEST_COOKIE_NAME   = 'invoiceflow_guest_token';
const GUEST_SESSION_TTL   = 3600; // 1 hour, in seconds
const GUEST_INVOICE_LIMIT = 3;    // max invoices per guest session

if (!function_exists('getGuestSession')) {

    /**
     * Returns the current guest session row, creating one (and setting
     * the guest cookie) if none exists or the existing one has expired.
     */
    function getGuestSession(): array {
        $db    = Database::getInstance();
        $token = $_COOKIE[GUEST_COOKIE_NAME] ?? '';

        if ($token !== '') {
            $stmt = $db->prepare("
                SELECT * FROM guest_sessions
                WHERE token = :token AND (expires_at IS NULL OR expires_at > NOW())
                LIMIT 1
            ");
            $stmt->execute([':token' => $token]);
            $session = $stmt->fetch();
            if ($session) {
                return $session;
            }
        }

        return createGuestSession();
    }

    /**
     * Creates a brand-new guest session row + cookie.
     */
    function createGuestSession(): array {
        $db    = Database::getInstance();
        $token = bin2hex(random_bytes(32));

        // expires_at stays NULL here — the 1-hour clock only starts once this
        // session's first invoice is saved (see startGuestSessionTimer()).
        $stmt = $db->prepare("
            INSERT INTO guest_sessions (token, ip_address, created_at, expires_at)
            VALUES (:token, :ip, NOW(), NULL)
        ");
        $stmt->execute([
            ':token' => $token,
            ':ip'    => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);

        setcookie(GUEST_COOKIE_NAME, $token, [
            'expires'  => time() + GUEST_SESSION_TTL,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        $_COOKIE[GUEST_COOKIE_NAME] = $token;

        $get = $db->prepare("SELECT * FROM guest_sessions WHERE token = :token LIMIT 1");
        $get->execute([':token' => $token]);
        return $get->fetch();
    }

    /**
     * Seconds remaining before the guest session expires. Returns 0 both
     * when already expired AND when the timer hasn't started yet (no
     * invoice saved, expires_at still NULL) — callers treat 0 as "don't
     * show a countdown."
     */
    function guestSessionSecondsLeft(array $session): int {
        if (empty($session['expires_at'])) return 0;
        // Database::createConnection() sets the MySQL session to UTC, so this
        // string is UTC wall-clock time — parse it as UTC explicitly. Without
        // the suffix, strtotime() reads it in APP_TIMEZONE (e.g. America/New_York),
        // inflating "1 hour left" into several hours.
        return max(0, strtotime($session['expires_at'] . ' UTC') - time());
    }

    /**
     * Starts the 1-hour retention clock the first time this session saves
     * an invoice. No-op on later invoices (COALESCE keeps the original
     * expiry) — the timer does not roll forward per invoice, matching the
     * "expires 1 hour after your first invoice" rule shown to the guest.
     * Also re-issues the guest cookie so it doesn't die before the DB
     * row does, in case the visitor browsed for a while before saving.
     */
    function startGuestSessionTimer(int $guestSessionId, string $token): void {
        $db = Database::getInstance();
        $stmt = $db->prepare("
            UPDATE guest_sessions
            SET expires_at = COALESCE(expires_at, DATE_ADD(NOW(), INTERVAL 1 HOUR))
            WHERE id = :id
        ");
        $stmt->execute([':id' => $guestSessionId]);

        setcookie(GUEST_COOKIE_NAME, $token, [
            'expires'  => time() + GUEST_SESSION_TTL,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }

    /**
     * Save/update the business info entered for this guest session.
     */
    function updateGuestBusinessInfo(
        int $guestSessionId, string $name, string $email, string $phone, string $address,
        string $state = '', string $zip = '', string $country = ''
    ): void {
        $db   = Database::getInstance();
        $stmt = $db->prepare("
            UPDATE guest_sessions
            SET business_name = :name, business_email = :email,
                business_phone = :phone, business_address = :address,
                business_state = :state, business_zip = :zip, business_country = :country
            WHERE id = :id
        ");
        $stmt->execute([
            ':name'    => $name,
            ':email'   => $email,
            ':phone'   => $phone,
            ':address' => $address,
            ':state'   => $state   ?: null,
            ':zip'     => $zip     ?: null,
            ':country' => $country ?: null,
            ':id'      => $guestSessionId,
        ]);
    }

    /**
     * Save, replace, or remove the logo for this guest session.
     * Accepts a base64-encoded PNG (optionally as a data: URI) and
     * validates it's a real image before writing it to disk. Pass
     * null to remove the current logo. The old file (if any) is
     * always deleted before writing the new one.
     *
     * @return string|null The new relative path, or null if removed/invalid.
     */
    function updateGuestBusinessLogo(int $guestSessionId, ?string $base64Png): ?string {
        $db = Database::getInstance();

        $stmt = $db->prepare("SELECT business_logo FROM guest_sessions WHERE id = :id");
        $stmt->execute([':id' => $guestSessionId]);
        $current = $stmt->fetchColumn() ?: null;

        if ($base64Png === null || $base64Png === '') {
            if ($current) deleteGuestLogoFile($current);
            $db->prepare("UPDATE guest_sessions SET business_logo = NULL WHERE id = :id")
               ->execute([':id' => $guestSessionId]);
            return null;
        }

        $data = trim($base64Png);
        if (str_starts_with($data, 'data:image')) {
            $comma = strpos($data, ',');
            if ($comma !== false) $data = substr($data, $comma + 1);
        }
        $data = preg_replace('/\s+/', '', $data);

        $binary = base64_decode($data, true);
        if ($binary === false || $binary === '' || strlen($binary) > 2 * 1024 * 1024) {
            return $current; // invalid or too large — keep whatever was already there
        }

        $img = @imagecreatefromstring($binary);
        if ($img === false) {
            return $current; // not a real image
        }
        imagedestroy($img);

        $filename = 'logo_' . bin2hex(random_bytes(8)) . '.png';
        $relPath  = 'uploads/guest_logos/' . $filename;
        $uploadDir = __DIR__ . '/../uploads/guest_logos/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        if (@file_put_contents($uploadDir . $filename, $binary) === false) {
            error_log('[InvoiceFlow][GuestLogo] Failed to write ' . $uploadDir . $filename . ' — check directory permissions.');
            return $current; // write failed — keep whatever was already there, don't touch the DB
        }

        // Only now that the new file is safely on disk do we drop the old one
        if ($current) deleteGuestLogoFile($current);

        $db->prepare("UPDATE guest_sessions SET business_logo = :logo WHERE id = :id")
           ->execute([':logo' => $relPath, ':id' => $guestSessionId]);

        return $relPath;
    }

    /**
     * Deletes a guest logo file from disk given its stored relative path.
     */
    function deleteGuestLogoFile(?string $relPath): void {
        if (!$relPath) return;
        $fullPath = __DIR__ . '/../' . $relPath;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    /**
     * How many invoices this guest session has already created.
     */
    function guestInvoiceCount(int $guestSessionId): int {
        $db   = Database::getInstance();
        $stmt = $db->prepare("SELECT COUNT(*) FROM guest_invoices WHERE guest_session_id = :id");
        $stmt->execute([':id' => $guestSessionId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * True once the guest has hit the 3-invoices-per-session cap.
     */
    function guestInvoiceLimitReached(int $guestSessionId): bool {
        return guestInvoiceCount($guestSessionId) >= GUEST_INVOICE_LIMIT;
    }

    /**
     * Generate a guest invoice number, distinct from the real INV-* scheme.
     */
    function generateGuestInvoiceNumber(): string {
        return 'GUEST-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(2)));
    }
}
