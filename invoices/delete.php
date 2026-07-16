<?php
/**
 * InvoiceFlow - Delete Invoice (AJAX Handler)
 * File: InvoiceFlow/invoices/delete.php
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

$invoiceId = (int) ($_POST['invoice_id'] ?? 0);
if ($invoiceId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid invoice ID.']);
    exit;
}

$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];

try {
    $inv = $db->prepare(
        "SELECT invoice_number, status FROM invoices WHERE id = :id AND account_id = :aid"
    );
    $inv->execute([':id' => $invoiceId, ':aid' => $accountId]);
    $row = $inv->fetch();

    if (!$row) {
        echo json_encode(['success' => false, 'message' => 'Invoice not found.']);
        exit;
    }

    // Prevent deleting paid invoices
    if ($row['status'] === 'paid') {
        echo json_encode(['success' => false,
            'message' => 'Paid invoices cannot be deleted.']);
        exit;
    }

    $db->beginTransaction();

    // Delete line items first
    $db->prepare("DELETE FROM invoice_items WHERE invoice_id = :id")
       ->execute([':id' => $invoiceId]);

    // Delete invoice
    $db->prepare("DELETE FROM invoices WHERE id = :id AND account_id = :aid")
       ->execute([':id' => $invoiceId, ':aid' => $accountId]);

    $db->commit();

    echo json_encode([
        'success' => true,
        'message' => "Invoice {$row['invoice_number']} deleted."
    ]);

} catch (PDOException $e) {
    $db->rollBack();
    error_log('[InvoiceFlow][Delete Invoice] ' . $e->getMessage());
    echo json_encode(['success' => false,
        'message' => 'Database error. Please try again.']);
}