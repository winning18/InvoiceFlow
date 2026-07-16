<?php
/**
 * InvoiceFlow - Save Product (Add + Edit AJAX Handler)
 * File: InvoiceFlow/products/save.php
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();

header('Content-Type: application/json');

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}

// CSRF check
if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Security token invalid.']);
    exit;
}

// ── Sanitize inputs ───────────────────────────────────────────
$productId     = (int) ($_POST['product_id']    ?? 0);
$name          = trim($_POST['name']            ?? '');
$category      = trim($_POST['category']        ?? '');
$description   = trim($_POST['description']     ?? '');
$price         = (float) ($_POST['price']       ?? 0);
$stockQuantity = (int)   ($_POST['stock_quantity'] ?? 0);
$unit          = trim($_POST['unit']            ?? 'pcs');
$taxRate       = (float) ($_POST['tax_rate']    ?? 10.00);
$isActive      = (int)   ($_POST['is_active']   ?? 1);

// ── Server-side validation ────────────────────────────────────
if ($name === '') {
    echo json_encode(['success' => false, 'message' => 'Product name is required.']);
    exit;
}
if ($price < 0) {
    echo json_encode(['success' => false, 'message' => 'Price cannot be negative.']);
    exit;
}
if ($taxRate < 0 || $taxRate > 100) {
    echo json_encode(['success' => false, 'message' => 'Tax rate must be between 0 and 100.']);
    exit;
}

// ── Handle Image Upload ───────────────────────────────────────
$imageName = null;
$uploadDir = __DIR__ . '/../uploads/products/';

// Create upload dir if it doesn't exist
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

if (!empty($_FILES['product_image']['name'])) {
    $file     = $_FILES['product_image'];
    $allowed  = ['image/jpeg', 'image/png', 'image/webp'];
    $maxSize  = 2097152; // 2MB

    if (!in_array($file['type'], $allowed)) {
        echo json_encode(['success' => false,
            'message' => 'Invalid image type. Use JPG, PNG or WebP.']);
        exit;
    }
    if ($file['size'] > $maxSize) {
        echo json_encode(['success' => false,
            'message' => 'Image too large. Maximum size is 2MB.']);
        exit;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false,
            'message' => 'Image upload failed. Please try again.']);
        exit;
    }

    // Generate unique filename
    $ext       = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $imageName = uniqid('prod_', true) . '.' . $ext;

    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $imageName)) {
        echo json_encode(['success' => false,
            'message' => 'Could not save image. Check uploads/products/ permissions.']);
        exit;
    }
}

$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];

try {
    if ($productId > 0) {
        // ── UPDATE existing product ───────────────────────────
        // Check product exists
        $check = $db->prepare(
            "SELECT id, product_image FROM products WHERE id = :id AND account_id = :aid"
        );
        $check->execute([':id' => $productId, ':aid' => $accountId]);
        $existing = $check->fetch();

        if (!$existing) {
            echo json_encode(['success' => false,
                'message' => 'Product not found.']);
            exit;
        }

        // If new image uploaded, delete old one
        if ($imageName && $existing['product_image']) {
            $oldPath = $uploadDir . $existing['product_image'];
            if (file_exists($oldPath)) {
                unlink($oldPath);
            }
        }

        // Use existing image if no new one uploaded
        $finalImage = $imageName ?? $existing['product_image'];

        $stmt = $db->prepare(
            "UPDATE products SET
                name           = :name,
                category       = :category,
                description    = :description,
                price          = :price,
                stock_quantity = :stock_quantity,
                unit           = :unit,
                tax_rate       = :tax_rate,
                is_active      = :is_active,
                product_image  = :product_image
             WHERE id = :id AND account_id = :aid"
        );
        $stmt->execute([
            ':name'           => $name,
            ':category'       => $category ?: null,
            ':description'    => $description ?: null,
            ':price'          => $price,
            ':stock_quantity' => $stockQuantity,
            ':unit'           => $unit,
            ':tax_rate'       => $taxRate,
            ':is_active'      => $isActive,
            ':product_image'  => $finalImage,
            ':id'             => $productId,
            ':aid'            => $accountId,
        ]);

        echo json_encode([
            'success' => true,
            'message' => "'{$name}' has been updated successfully."
        ]);

    } else {
        // ── INSERT new product ────────────────────────────────
        $stmt = $db->prepare(
            "INSERT INTO products
                (account_id, name, category, description, price,
                 stock_quantity, unit, tax_rate,
                 is_active, product_image)
             VALUES
                (:aid, :name, :category, :description, :price,
                 :stock_quantity, :unit, :tax_rate,
                 :is_active, :product_image)"
        );
        $stmt->execute([
            ':aid'            => $accountId,
            ':name'           => $name,
            ':category'       => $category ?: null,
            ':description'    => $description ?: null,
            ':price'          => $price,
            ':stock_quantity' => $stockQuantity,
            ':unit'           => $unit,
            ':tax_rate'       => $taxRate,
            ':is_active'      => $isActive,
            ':product_image'  => $imageName,
        ]);

        echo json_encode([
            'success' => true,
            'message' => "'{$name}' has been added successfully."
        ]);
    }

} catch (PDOException $e) {
    error_log('[InvoiceFlow][Products] ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Database error. Please try again.'
    ]);
}