<?php
/**
 * ============================================================
 *  InvoiceFlow — PDO Database Connection (Singleton)
 *  File: config/database.php
 *
 *  USAGE:
 *      $db   = Database::getInstance();
 *      $stmt = $db->prepare("SELECT * FROM users WHERE id = :id");
 *      $stmt->execute([':id' => $id]);
 *      $user = $stmt->fetch();
 *
 *  PATTERN:
 *      Singleton — only ONE PDO connection is created per
 *      request lifecycle, no matter how many times
 *      Database::getInstance() is called.
 *
 *  REQUIRES:
 *      config/config.php must be loaded first (defines DB_*
 *      and APP_ENV constants used below).
 * ============================================================
 */

// Guard: prevent fatal error if file is accidentally included twice
if (class_exists('Database')) {
    return;
}

class Database
{
    /**
     * Holds the single static PDO instance.
     *
     * @var PDO|null
     */
    private static ?PDO $instance = null;

    // ── Block direct instantiation ────────────────────────────
    private function __construct() {}

    // ── Block cloning ─────────────────────────────────────────
    private function __clone() {}

    // ── Block unserialization ─────────────────────────────────
    public function __wakeup(): void
    {
        throw new \RuntimeException(
            'Database singleton cannot be unserialized.'
        );
    }

    // =========================================================
    /**
     * Returns the single shared PDO connection instance.
     * Creates the connection on first call; reuses it after.
     *
     * @return PDO  Active PDO connection
     */
    // =========================================================
    public static function getInstance(): PDO
    {
        // Only create the connection once per request
        if (self::$instance === null) {
            self::$instance = self::createConnection();
        }

        return self::$instance;
    }

    // =========================================================
    /**
     * Builds and returns a configured PDO connection.
     * Called internally only by getInstance().
     *
     * PDO Options explained:
     *  ERRMODE_EXCEPTION     — throw PDOException on any error
     *  FETCH_ASSOC           — fetch rows as associative arrays
     *  EMULATE_PREPARES=false — use REAL prepared statements
     *                          (prevents SQL injection at driver level)
     *  STRINGIFY_FETCHES=false — keep INT/FLOAT as native PHP types
     *
     * @return PDO
     */
    // =========================================================
    private static function createConnection(): PDO
    {
        // Build the DSN (Data Source Name)
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_CHARSET
        );

        // PDO driver options
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,   // real prepared statements
            PDO::ATTR_STRINGIFY_FETCHES  => false,   // preserve native PHP types
            PDO::ATTR_TIMEOUT            => 5,       // connection timeout in seconds
        //\Pdo\Mysql::ATTR_FOUND_ROWS => true,    // rowCount() counts matched rows
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);

            // Set session timezone to match application timezone
            $pdo->exec("SET time_zone = '+00:00'");

            return $pdo;

        } catch (PDOException $e) {
            self::handleConnectionError($e);
        }
    }

    // =========================================================
    /**
     * Handles a failed database connection gracefully.
     *
     * Development : displays full error details on screen.
     * Production  : logs the error silently and shows a
     *               user-friendly message — never exposes
     *               credentials or stack traces.
     *
     * @param  PDOException $e
     * @return never
     */
    // =========================================================
    private static function handleConnectionError(PDOException $e): never
    {
        // Always log the real error regardless of environment
        error_log(
            '[InvoiceFlow][DB] Connection failed — ' .
            date('Y-m-d H:i:s') . ' — ' .
            $e->getMessage()
        );

        if (APP_ENV === 'development') {
            // ── DEV: show full detail ─────────────────────────
            http_response_code(500);
            echo self::renderDevError($e);
        } else {
            // ── PRODUCTION: generic message only ─────────────
            http_response_code(500);
            echo self::renderProductionError();
        }

        exit(1);
    }

    // =========================================================
    /**
     * Renders a developer-friendly error page.
     * Only shown when APP_ENV === 'development'.
     *
     * @param  PDOException $e
     * @return string  HTML error page
     */
    // =========================================================
    private static function renderDevError(PDOException $e): string
    {
        $message = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        $dsn     = sprintf('mysql:host=%s;dbname=%s', DB_HOST, DB_NAME);

        return <<<HTML
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <title>Database Error — InvoiceFlow</title>
            <style>
                * { box-sizing: border-box; margin: 0; padding: 0; }
                body {
                    font-family: 'Segoe UI', sans-serif;
                    background: #f4f6fc;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    min-height: 100vh;
                    padding: 2rem;
                }
                .card {
                    background: #fff;
                    border-radius: 16px;
                    box-shadow: 0 8px 32px rgba(0,0,0,.12);
                    padding: 2.5rem;
                    max-width: 680px;
                    width: 100%;
                }
                .badge {
                    display: inline-block;
                    background: #fff3cd;
                    color: #856404;
                    font-size: .75rem;
                    font-weight: 600;
                    padding: .25rem .75rem;
                    border-radius: 99px;
                    margin-bottom: 1rem;
                    text-transform: uppercase;
                    letter-spacing: .05em;
                }
                h1 { font-size: 1.4rem; color: #dc3545; margin-bottom: .5rem; }
                p  { color: #6c757d; font-size: .9rem; margin-bottom: 1.5rem; }
                pre {
                    background: #1a1d2e;
                    color: #ff6b6b;
                    padding: 1.25rem 1.5rem;
                    border-radius: 10px;
                    font-size: .85rem;
                    overflow-x: auto;
                    line-height: 1.6;
                    margin-bottom: 1.5rem;
                }
                .checklist { list-style: none; }
                .checklist li {
                    padding: .4rem 0;
                    color: #495057;
                    font-size: .875rem;
                }
                .checklist li::before { content: '→ '; color: #667eea; font-weight: 700; }
                .footer {
                    margin-top: 1.5rem;
                    font-size: .75rem;
                    color: #adb5bd;
                    text-align: center;
                }
            </style>
        </head>
        <body>
            <div class="card">
                <span class="badge">Development Mode</span>
                <h1>🔌 Database Connection Failed</h1>
                <p>InvoiceFlow could not connect to MySQL. See the error below.</p>
                <pre>{$message}</pre>
                <p><strong>Connection attempted:</strong></p>
                <pre>{$dsn}</pre>
                <p><strong>Checklist:</strong></p>
                <ul class="checklist">
                    <li>Is XAMPP running? Start Apache <strong>and</strong> MySQL in the XAMPP Control Panel.</li>
                    <li>Does the database <strong>invoiceflow_db</strong> exist in phpMyAdmin?</li>
                    <li>Are <strong>DB_USER</strong> / <strong>DB_PASS</strong> correct in config/config.php?</li>
                    <li>Is MySQL running on port <strong>3306</strong>?</li>
                </ul>
                <div class="footer">
                    InvoiceFlow v{APP_VERSION} &mdash; This message only appears in development mode.
                </div>
            </div>
        </body>
        </html>
        HTML;
    }

    // =========================================================
    /**
     * Renders a safe, generic error page for production.
     * Shows NO technical details to the end user.
     *
     * @return string  HTML error page
     */
    // =========================================================
    private static function renderProductionError(): string
    {
        return <<<HTML
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <title>Service Unavailable — InvoiceFlow</title>
            <style>
                body {
                    font-family: 'Segoe UI', sans-serif;
                    background: #f4f6fc;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    min-height: 100vh;
                    text-align: center;
                    padding: 2rem;
                }
                h1 { font-size: 1.5rem; color: #343a40; margin-bottom: .75rem; }
                p  { color: #6c757d; max-width: 380px; line-height: 1.6; }
            </style>
        </head>
        <body>
            <div>
                <h1>⚠️ Service Temporarily Unavailable</h1>
                <p>
                    We're experiencing a technical issue. Please try again
                    in a few minutes. If the problem persists, contact support.
                </p>
            </div>
        </body>
        </html>
        HTML;
    }

    // =========================================================
    /**
     * Tests the current connection by running a lightweight
     * query. Useful for health-check endpoints.
     *
     * @return bool  true if connection is alive
     */
    // =========================================================
    public static function testConnection(): bool
    {
        try {
            self::getInstance()->query('SELECT 1');
            return true;
        } catch (PDOException) {
            return false;
        }
    }

    // =========================================================
    /**
     * Explicitly closes the PDO connection.
     * Normally not needed (PHP cleans up on shutdown),
     * but useful in long-running CLI scripts.
     */
    // =========================================================
    public static function closeConnection(): void
    {
        self::$instance = null;
    }

}