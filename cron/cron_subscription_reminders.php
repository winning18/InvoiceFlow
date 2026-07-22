<?php
/**
 * InvoiceFlow - Cron: Subscription Expiry Reminders
 * File: InvoiceFlow/cron/cron_subscription_reminders.php
 *
 * Run daily via cron:
 *   0 8 * * * /Applications/XAMPP/xamppfiles/bin/php /Applications/XAMPP/xamppfiles/htdocs/InvoiceFlow/cron/cron_subscription_reminders.php >> /tmp/invoiceflow_cron.log 2>&1
 *
 * Emails every active user on an account when that account's
 * subscription is 7, 3, or 1 day(s) from subscription_expires_at.
 * Each threshold fires once per account (accounts.reminder_Xd_sent
 * flags dedupe re-runs on the same day). Accounts already past their
 * expiry date are flipped to subscription_status = 'expired' here too
 * — the only other place that reads subscription_expires_at directly
 * is invoices/create.php's own live check, so this is just for
 * reporting/display consistency, not the enforcement path itself.
 */

define('CRON_MODE', true);
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/mail.php';
require_once __DIR__ . '/../vendor/autoload.php';

$db   = Database::getInstance();
$sent = 0;
$fail = 0;

$plans = require __DIR__ . '/../includes/plans.php';
function planLabelFor(array $plans, ?string $slug): string {
    foreach ($plans as $category) {
        if ($slug && isset($category['tiers'][$slug])) {
            return $category['label'] . ' — ' . $category['tiers'][$slug]['label'];
        }
    }
    return 'your plan';
}

// ── Flip past-due active accounts to 'expired' ─────────────────────
$db->prepare("
    UPDATE accounts
    SET subscription_status = 'expired'
    WHERE subscription_status = 'active'
      AND subscription_expires_at IS NOT NULL
      AND subscription_expires_at < CURDATE()
")->execute();

// ── Reminder thresholds ─────────────────────────────────────────────
$thresholds = [
    ['days' => 7, 'column' => 'reminder_7d_sent'],
    ['days' => 3, 'column' => 'reminder_3d_sent'],
    ['days' => 1, 'column' => 'reminder_1d_sent'],
];

foreach ($thresholds as $t) {
    $stmt = $db->prepare("
        SELECT id, business_name, plan_slug, subscription_expires_at
        FROM   accounts
        WHERE  subscription_status = 'active'
          AND  subscription_expires_at = DATE_ADD(CURDATE(), INTERVAL :days DAY)
          AND  {$t['column']} = 0
    ");
    $stmt->execute([':days' => $t['days']]);
    $accounts = $stmt->fetchAll();

    foreach ($accounts as $account) {
        $usersStmt = $db->prepare("SELECT name, email FROM users WHERE account_id = :aid AND is_active = 1");
        $usersStmt->execute([':aid' => $account['id']]);
        $users = $usersStmt->fetchAll();

        $planLabel = planLabelFor($plans, $account['plan_slug']);
        $template  = require __DIR__ . '/../includes/emails/subscription_expiring.php';
        $allOk     = true;

        foreach ($users as $user) {
            $body = $template([
                'name'       => $user['name'],
                'plan_label' => $planLabel,
                'days_left'  => $t['days'],
                'expires_at' => $account['subscription_expires_at'],
            ]);
            $subject = "Your {$planLabel} subscription expires in {$t['days']} day" . ($t['days'] === 1 ? '' : 's');

            if (sendEmail($user['email'], $user['name'], $subject, $body)) {
                echo "[" . date('Y-m-d H:i:s') . "] Sent {$t['days']}-day reminder -> {$user['email']} (account #{$account['id']})\n";
                $sent++;
            } else {
                echo "[" . date('Y-m-d H:i:s') . "] FAILED {$t['days']}-day reminder -> {$user['email']} (account #{$account['id']})\n";
                $fail++;
                $allOk = false;
            }
        }

        // Mark sent even on partial failure — avoids retry-storming a
        // permanently-bad address every day; failures are visible in
        // the log above for manual follow-up.
        $db->prepare("UPDATE accounts SET {$t['column']} = 1 WHERE id = :id")
           ->execute([':id' => $account['id']]);
        if (!$allOk) {
            error_log("[InvoiceFlow][SubscriptionReminders] Partial send failure for account #{$account['id']}");
        }
    }
}

echo "[" . date('Y-m-d H:i:s') . "] Done. Sent: $sent, Failed: $fail\n";
