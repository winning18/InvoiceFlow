<?php
/**
 * InvoiceFlow - Delete Product (AJAX Handler)
 * File: InvoiceFlow/products/delete.php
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

$productId = (int) ($_POST['product_id'] ?? 0);

if ($productId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid product ID.']);
    exit;
}

$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];

try {
    // Confirm product belongs to this account
    $product = $db->prepare(
        "SELECT name, product_image FROM products WHERE id = :id AND account_id = :aid"
    );
    $product->execute([':id' => $productId, ':aid' => $accountId]);
    $row = $product->fetch();

    if (!$row) {
        echo json_encode(['success' => false, 'message' => 'Product not found.']);
        exit;
    }

    // Check if product is used in any invoice items
    $inUse = $db->prepare(
        "SELECT COUNT(*) FROM invoice_items WHERE product_id = :id"
    );
    $inUse->execute([':id' => $productId]);

    if ((int) $inUse->fetchColumn() > 0) {
        // Don't hard delete — set inactive instead
        $db->prepare(
            "UPDATE products SET is_active = 0 WHERE id = :id AND account_id = :aid"
        )->execute([':id' => $productId, ':aid' => $accountId]);

        echo json_encode([
            'success' => true,
            'message' => 'Product is used in invoices — marked as inactive instead of deleted.'
        ]);
        exit;
    }

    // Delete image file if exists
    if ($row['product_image']) {
        $imgPath = __DIR__ . '/../uploads/products/' . $row['product_image'];
        if (file_exists($imgPath)) {
            unlink($imgPath);
        }
    }

    // Delete from DB
    $db->prepare("DELETE FROM products WHERE id = :id AND account_id = :aid")
       ->execute([':id' => $productId, ':aid' => $accountId]);

    echo json_encode([
        'success' => true,
        'message' => "'{$row['name']}' has been deleted."
    ]);

} catch (PDOException $e) {
    error_log('[InvoiceFlow][Delete Product] ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Database error. Please try again.'
    ]);
}