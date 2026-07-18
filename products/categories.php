<?php
/**
 * InvoiceFlow - Manage Product Categories (AJAX Handler)
 * File: InvoiceFlow/products/categories.php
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

$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];
$action    = $_POST['action'] ?? '';

try {
    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            echo json_encode(['success' => false, 'message' => 'Category name is required.']);
            exit;
        }
        if (mb_strlen($name) > 100) {
            echo json_encode(['success' => false, 'message' => 'Category name is too long.']);
            exit;
        }

        $exists = $db->prepare("SELECT id FROM categories WHERE account_id = :aid AND name = :name");
        $exists->execute([':aid' => $accountId, ':name' => $name]);
        if ($exists->fetch()) {
            echo json_encode(['success' => false, 'message' => 'That category already exists.']);
            exit;
        }

        $db->prepare("INSERT INTO categories (account_id, name) VALUES (:aid, :name)")
           ->execute([':aid' => $accountId, ':name' => $name]);

        echo json_encode(['success' => true, 'id' => (int) $db->lastInsertId(), 'name' => $name]);
        exit;
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $cat = $db->prepare("SELECT name FROM categories WHERE id = :id AND account_id = :aid");
        $cat->execute([':id' => $id, ':aid' => $accountId]);
        $row = $cat->fetch();

        if (!$row) {
            echo json_encode(['success' => false, 'message' => 'Category not found.']);
            exit;
        }

        $inUse = $db->prepare("SELECT COUNT(*) FROM products WHERE account_id = :aid AND category = :name");
        $inUse->execute([':aid' => $accountId, ':name' => $row['name']]);
        $productCount = (int) $inUse->fetchColumn();

        $db->prepare("DELETE FROM categories WHERE id = :id AND account_id = :aid")
           ->execute([':id' => $id, ':aid' => $accountId]);

        echo json_encode([
            'success' => true,
            'message' => $productCount > 0
                ? "Category deleted. {$productCount} product(s) keep their existing category label."
                : 'Category deleted.',
        ]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unknown action.']);

} catch (PDOException $e) {
    error_log('[InvoiceFlow][Categories] ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error. Please try again.']);
}
