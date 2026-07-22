<?php
/**
 * InvoiceFlow - Delete Customer (AJAX Handler)
 * File: InvoiceFlow/customers/delete.php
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

$customerId = (int) ($_POST['customer_id'] ?? 0);

if ($customerId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid customer ID.']);
    exit;
}

$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];

try {
    // Check if customer has any invoices
    $inUse = $db->prepare(
        "SELECT COUNT(*) FROM invoices WHERE customer_id = :id AND account_id = :aid"
    );
    $inUse->execute([':id' => $customerId, ':aid' => $accountId]);

    if ((int) $inUse->fetchColumn() > 0) {
        // Soft delete — set inactive instead
        $db->prepare(
            "UPDATE customers SET is_active = 0 WHERE id = :id AND account_id = :aid"
        )->execute([':id' => $customerId, ':aid' => $accountId]);

        echo json_encode([
            'success' => true,
            'message' => 'Customer has existing invoices — marked as inactive instead of deleted.'
        ]);
        exit;
    }

    // Safe to hard delete
    $customer = $db->prepare(
        "SELECT name FROM customers WHERE id = :id AND account_id = :aid"
    );
    $customer->execute([':id' => $customerId, ':aid' => $accountId]);
    $row = $customer->fetch();

    if (!$row) {
        echo json_encode(['success' => false,
            'message' => 'Customer not found.']);
        exit;
    }

    $db->prepare("DELETE FROM customers WHERE id = :id AND account_id = :aid")
       ->execute([':id' => $customerId, ':aid' => $accountId]);

    echo json_encode([
        'success' => true,
        'message' => "'{$row['name']}' has been deleted."
    ]);

} catch (PDOException $e) {
    error_log('[InvoiceFlow][Delete Customer] ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Database error. Please try again.'
    ]);
}