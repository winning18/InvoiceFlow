<?php
/**
 * InvoiceFlow - Update Invoice Status (AJAX)
 * File: InvoiceFlow/invoices/update_status.php
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}

if (!verifyCsrf($_POST['csrftoken'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Security token invalid.']);
    exit;
}

$invoiceId = (int) ($_POST['invoiceid'] ?? 0);
$status    = trim($_POST['status'] ?? '');
$valid     = ['draft', 'sent', 'paid', 'partial', 'overdue', 'cancelled', 'voided'];

if ($invoiceId <= 0 || !in_array($status, $valid, true)) {
    echo json_encode(['success' => false, 'message' => 'Invalid data.']);
    exit;
}

$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];

try {
    $inv = $db->prepare("
        SELECT invoice_number, total
        FROM invoices
        WHERE id = :id AND account_id = :aid
    ");
    $inv->execute([':id' => $invoiceId, ':aid' => $accountId]);
    $row = $inv->fetch();

    if (!$row) {
        echo json_encode(['success' => false, 'message' => 'Invoice not found.']);
        exit;
    }

    $balanceDue = match ($status) {
        'paid', 'voided' => '0.00',
        default          => (float) $row['total'],
    };

    $voidReason = ($status === 'voided')
        ? (mb_substr(trim($_POST['void_reason'] ?? ''), 0, 255) ?: null)
        : null;

    $db->prepare("
        UPDATE invoices
        SET status = :status,
            balance_due = :balance_due,
            void_reason = :void_reason
        WHERE id = :id AND account_id = :aid
    ")->execute([
        ':status'      => $status,
        ':balance_due' => $balanceDue,
        ':void_reason' => $voidReason,
        ':id'          => $invoiceId,
        ':aid'         => $accountId,
    ]);

    echo json_encode([
        'success' => true,
        'message' => "Invoice {$row['invoice_number']} marked as {$status}.",
    ]);

} catch (PDOException $e) {
    error_log('InvoiceFlow::UpdateStatus - ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error. Please try again.']);
}