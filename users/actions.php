<?php
/**
 * InvoiceFlow - User Management AJAX Actions
 * File: InvoiceFlow/users/actions.php
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/mail.php';
require_once __DIR__ . '/../vendor/autoload.php';

requireLogin();
requireAdmin();
header('Content-Type: application/json');

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\SMTP;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success'=>false,'message'=>'Invalid request.']); exit;
}
if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success'=>false,'message'=>'Security token invalid.']); exit;
}

$db        = Database::getInstance();
$action    = $_POST['action'] ?? '';
$selfId    = (int)$_SESSION['user_id'];
$accountId = (int)$_SESSION['account_id'];

/**
 * Generate a random secure password that always satisfies
 * validatePasswordComplexity() — one char from each required class is
 * seeded explicitly, since a purely random draw from a mixed pool can
 * (rarely but really) miss a whole class, e.g. an all-letters string.
 */
function generateRandomPassword(int $length = 12): string {
    $upper  = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower  = 'abcdefghjkmnpqrstuvwxyz';
    $digit  = '23456789';
    $symbol = '!@#$%^&*';
    $all    = $upper . $lower . $digit . $symbol;

    $pwd = [$upper[random_int(0, strlen($upper)-1)],
            $lower[random_int(0, strlen($lower)-1)],
            $digit[random_int(0, strlen($digit)-1)],
            $symbol[random_int(0, strlen($symbol)-1)]];

    for ($i = count($pwd); $i < $length; $i++) {
        $pwd[] = $all[random_int(0, strlen($all)-1)];
    }
    shuffle($pwd);
    return implode('', $pwd);
}

/**
 * Send welcome email with login info and temp password.
 */
function sendUserWelcomeEmail(array $user, string $plainPassword, int $adminId): void {
    $toEmail = $user['email'] ?? '';
    if (!$toEmail || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return;
    }

$appName  = APP_NAME;
$appUrl   = APP_URL;
$loginUrl = APP_URL . '/index.php';

    $subject = "Your {$appName} account has been created";

    $lines = [];
    $lines[] = "Hello {$user['name']},";
    $lines[] = "";
    $lines[] = "An account has been created for you on {$appName}.";
    $lines[] = "";
    $lines[] = "Login details:";
    $lines[] = "- URL: {$loginUrl}";
    $lines[] = "- Email: {$user['email']}";
    $lines[] = "- Temporary password: {$plainPassword}";
    $lines[] = "";
    $lines[] = "For security, you will be asked to change this password on your first login.";
    $lines[] = "";
    $lines[] = "Best regards,";
    $lines[] = $_SESSION['user_name'] ?? 'Admin';
    $lines[] = $appName;

    $message   = implode("\n", $lines);
    $emailHtml = nl2br(htmlspecialchars($message));

    $mail = new PHPMailer(true);
    $db   = Database::getInstance();

    try {
        $mail->isSMTP();
        $mail->Host       = MAIL_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = MAIL_USERNAME;
        $mail->Password   = MAIL_PASSWORD;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = 465;
        $mail->Timeout    = 30;
        $mail->CharSet    = 'UTF-8';
        $mail->SMTPDebug  = SMTP::DEBUG_OFF;
        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true,
            ],
        ];

        $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
        $mail->addAddress($toEmail);
        $mail->addReplyTo(MAIL_FROM_EMAIL, MAIL_FROM_NAME);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $emailHtml;
        $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $emailHtml));

        $mail->send();

        // Log success (no invoice_id, but we log the user context)
        $db->prepare("
            INSERT INTO email_logs
            (invoice_id, user_id, sent_by, recipient_email, subject, body, status)
            VALUES
            (NULL, :user_id, :sent_by, :recipient_email, :subject, :body, 'sent')
        ")->execute([
            ':user_id'         => $user['id'],
            ':sent_by'         => $adminId,
            ':recipient_email' => $toEmail,
            ':subject'         => $subject,
            ':body'            => $message,
        ]);

    } catch (MailException $e) {
        $db->prepare("
            INSERT INTO email_logs
            (invoice_id, user_id, sent_by, recipient_email, subject, body, status, mailer_response)
            VALUES
            (NULL, :user_id, :sent_by, :recipient_email, :subject, :body, 'failed', :mailer_response)
        ")->execute([
            ':user_id'         => $user['id'] ?? null,
            ':sent_by'         => $adminId,
            ':recipient_email' => $toEmail,
            ':subject'         => $subject,
            ':body'            => $message,
            ':mailer_response' => $mail->ErrorInfo,
        ]);

        error_log('[InvoiceFlow][UserWelcome] SMTP failed: ' . $mail->ErrorInfo);
    }
}

// ── CREATE ────────────────────────────────────────────────────
if ($action === 'create') {
    if (isSinglePlanAccount($accountId)) {
        echo json_encode(['success'=>false,'message'=>'Your plan includes 1 user seat. Upgrade to Business in Settings to add team members.']); exit;
    }
    if (isStaffSeatLimitReached($accountId)) {
        echo json_encode(['success'=>false,'message'=>"You've reached your plan's staff seat limit. Upgrade in Settings for more seats."]); exit;
    }

    $name     = trim($_POST['name']     ?? '');
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');
    $role     = in_array($_POST['role']??'', ['admin','staff']) ? $_POST['role'] : 'staff';
    $active   = isset($_POST['is_active']) ? (int)$_POST['is_active'] : 1;
    $mustChange = isset($_POST['must_change_password']) ? 1 : 0;

    if (!$name || !$email) {
        echo json_encode(['success'=>false,'message'=>'Name and email are required.']); exit;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success'=>false,'message'=>'Invalid email address.']); exit;
    }

    // If admin leaves password blank, generate one
    if ($password === '') {
        $password = generateRandomPassword(12);
    } else {
        $pwErrors = validatePasswordComplexity($password);
        if (!empty($pwErrors)) {
            echo json_encode(['success'=>false,'message'=>$pwErrors[0]]); exit;
        }
    }

    // Check duplicate email within this account
    $exists = $db->prepare("SELECT id FROM users WHERE email = :e AND account_id = :aid");
    $exists->execute([':e' => $email, ':aid' => $accountId]);
    if ($exists->fetch()) {
        echo json_encode(['success'=>false,'message'=>'A user with this email already exists.']); exit;
    }

    $stmt = $db->prepare("
        INSERT INTO users (account_id, name, email, password, role, is_active, must_change_password, created_at)
        VALUES (:aid, :name, :email, :pwd, :role, :active, :must_change, NOW())
    ");
    $stmt->execute([
        ':aid'         => $accountId,
        ':name'        => $name,
        ':email'       => $email,
        ':pwd'         => password_hash($password, PASSWORD_DEFAULT),
        ':role'        => $role,
        ':active'      => $active,
        ':must_change' => $mustChange,
    ]);

    $newUserId = (int)$db->lastInsertId();
    $userRow   = [
        'id'    => $newUserId,
        'name'  => $name,
        'email' => $email,
    ];

    // Send welcome email (best-effort; failure doesn't block user creation)
    try {
        sendUserWelcomeEmail($userRow, $password, $selfId);
    } catch (\Throwable $e) {
        error_log('[InvoiceFlow][UserWelcome] ' . $e->getMessage());
    }

    echo json_encode(['success'=>true,'message'=>"$name has been added to InvoiceFlow and will receive their login details via email."]);
    exit;
}

// ── UPDATE ────────────────────────────────────────────────────
if ($action === 'update') {
    $userId   = (int)($_POST['user_id'] ?? 0);
    $name     = trim($_POST['name']     ?? '');
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');
    $role     = in_array($_POST['role']??'', ['admin','staff']) ? $_POST['role'] : 'staff';
    $active   = isset($_POST['is_active']) ? (int)$_POST['is_active'] : 1;

    if ($userId <= 0) { echo json_encode(['success'=>false,'message'=>'Invalid user.']); exit; }
    if (!$name || !$email) { echo json_encode(['success'=>false,'message'=>'Name and email are required.']); exit; }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success'=>false,'message'=>'Invalid email address.']); exit;
    }

    // Prevent removing own admin role
    if ($userId === $selfId && $role !== 'admin') {
        echo json_encode(['success'=>false,'message'=>'You cannot remove your own admin role.']); exit;
    }

    // Check duplicate email within this account (exclude self)
    $exists = $db->prepare("SELECT id FROM users WHERE email = :e AND id != :id AND account_id = :aid");
    $exists->execute([':e'=>$email, ':id'=>$userId, ':aid'=>$accountId]);
    if ($exists->fetch()) {
        echo json_encode(['success'=>false,'message'=>'Another user already uses this email.']); exit;
    }

    if ($password) {
        $pwErrors = validatePasswordComplexity($password);
        if (!empty($pwErrors)) {
            echo json_encode(['success'=>false,'message'=>$pwErrors[0]]); exit;
        }
        $db->prepare("
            UPDATE users
            SET name=:n, email=:e, role=:r, is_active=:a,
                password=:p, must_change_password=1, updated_at=NOW()
            WHERE id=:id AND account_id=:aid
        ")->execute([
            ':n'=>$name,':e'=>$email,':r'=>$role,':a'=>$active,
            ':p'=>password_hash($password, PASSWORD_DEFAULT),':id'=>$userId,':aid'=>$accountId
        ]);
    } else {
        $db->prepare("
            UPDATE users
            SET name=:n, email=:e, role=:r, is_active=:a, updated_at=NOW()
            WHERE id=:id AND account_id=:aid
        ")->execute([
            ':n'=>$name,':e'=>$email,':r'=>$role,':a'=>$active,':id'=>$userId,':aid'=>$accountId
        ]);
    }

    echo json_encode(['success'=>true,'message'=>"$name's details have been updated."]);
    exit;
}

// ── TOGGLE STATUS ─────────────────────────────────────────────
if ($action === 'toggle_status') {
    $userId = (int)($_POST['user_id'] ?? 0);
    if ($userId <= 0)     { echo json_encode(['success'=>false,'message'=>'Invalid user.']); exit; }
    if ($userId===$selfId){ echo json_encode(['success'=>false,'message'=>'You cannot deactivate yourself.']); exit; }

    $user = $db->prepare("SELECT name, is_active FROM users WHERE id=:id AND account_id=:aid");
    $user->execute([':id'=>$userId, ':aid'=>$accountId]);
    $u = $user->fetch();
    if (!$u) { echo json_encode(['success'=>false,'message'=>'User not found.']); exit; }

    $newStatus = $u['is_active'] ? 0 : 1;
    $db->prepare("UPDATE users SET is_active=:s, updated_at=NOW() WHERE id=:id AND account_id=:aid")
       ->execute([':s'=>$newStatus, ':id'=>$userId, ':aid'=>$accountId]);

    $label = $newStatus ? 'activated' : 'deactivated';
    echo json_encode(['success'=>true,'message'=>"{$u['name']} has been $label."]);
    exit;
}

// ── DELETE ────────────────────────────────────────────────────
if ($action === 'delete') {
    $userId = (int)($_POST['user_id'] ?? 0);
    if ($userId <= 0)     { echo json_encode(['success'=>false,'message'=>'Invalid user.']); exit; }
    if ($userId===$selfId){ echo json_encode(['success'=>false,'message'=>'You cannot delete yourself.']); exit; }

    $user = $db->prepare("SELECT name, role FROM users WHERE id=:id AND account_id=:aid");
    $user->execute([':id'=>$userId, ':aid'=>$accountId]);
    $u = $user->fetch();
    if (!$u) { echo json_encode(['success'=>false,'message'=>'User not found.']); exit; }

    // Prevent deleting the last active admin
    if ($u['role'] === 'admin') {
        $adminCountStmt = $db->prepare("SELECT COUNT(*) FROM users WHERE account_id=:aid AND role='admin' AND is_active=1");
        $adminCountStmt->execute([':aid' => $accountId]);
        $adminCount = $adminCountStmt->fetchColumn();
        if ($adminCount <= 1) {
            echo json_encode(['success'=>false,'message'=>'Cannot delete the last admin account.']); exit;
        }
    }

    // Unlink references before DELETE:
    // email_logs.sent_by
    $db->prepare("UPDATE email_logs SET sent_by = NULL WHERE sent_by = :id")
       ->execute([':id' => $userId]);

    // invoices.user_id
    $db->prepare("UPDATE invoices SET user_id = NULL WHERE user_id = :id")
       ->execute([':id' => $userId]);

    // payments.recorded_by
    $db->prepare("UPDATE payments SET recorded_by = NULL WHERE recorded_by = :id")
       ->execute([':id' => $userId]);

    // Finally delete user
    $db->prepare("DELETE FROM users WHERE id = :id AND account_id = :aid")->execute([':id' => $userId, ':aid' => $accountId]);
    echo json_encode(['success'=>true,'message'=>"{$u['name']} has been deleted."]);
    exit;
}

echo json_encode(['success'=>false,'message'=>'Unknown action.']);