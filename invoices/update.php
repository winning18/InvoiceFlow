<?php
/**
 * InvoiceFlow - Update Invoice
 * File: InvoiceFlow/invoices/update.php
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();

ini_set('display_errors', 1);
error_reporting(E_ALL);


header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}

if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Security token invalid.']);
    exit;
}

$accountId     = (int)   ($_SESSION['account_id'] ?? 0);
$invoiceId     = (int)   ($_POST['invoice_id']    ?? 0);
$customerId    = (int)   ($_POST['customer_id']   ?? 0);
$invoiceNumber = capLen(trim($_POST['invoice_number'] ?? ''), 50);
$issueDate     = trim(   $_POST['issue_date']     ?? '');
$dueDate       = trim(   $_POST['due_date']       ?? '');
$status        = trim(   $_POST['status']         ?? 'draft');
$validStatuses = ['draft','sent','paid','partial','overdue','cancelled'];
if (!in_array($status, $validStatuses, true)) $status = 'draft';
$notes         = trim(   $_POST['notes']          ?? '');
$terms         = trim(   $_POST['terms']          ?? '');
$subtotal      = max(0, (float) ($_POST['subtotal']      ?? 0));
$taxAmount     = max(0, (float) ($_POST['tax_amount']     ?? 0));
$discountCalc  = max(0, (float) ($_POST['discount_calc']  ?? 0));
$total         = max(0, (float) ($_POST['total']          ?? 0));
$items         = $_POST['items'] ?? [];

if ($invoiceId <= 0 || $customerId <= 0 || $invoiceNumber === '' || empty($items)) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields.']);
    exit;
}

// ── Validate + clean line items ───────────────────────────────
$ownProductIds = Database::getInstance()
    ->prepare("SELECT id FROM products WHERE account_id = :aid");
$ownProductIds->execute([':aid' => $accountId]);
$ownProductIds = $ownProductIds->fetchAll(PDO::FETCH_COLUMN);

$cleanItems = [];
foreach ($items as $item) {
    $productId   = (int)   ($item['product_id'] ?? 0);
    $description = trim(   $item['description'] ?? '');
    $unitPrice   = max(0, (float) ($item['unit_price'] ?? 0));
    $quantity    = (float) ($item['quantity']   ?? 0);
    $taxRate     = (float) ($item['tax_rate']   ?? 0);
    $amount      = max(0, (float) ($item['amount'] ?? 0));
    if ($productId <= 0 || $quantity <= 0 || !in_array($productId, $ownProductIds, true)) continue;
$cleanItems[] = compact('productId','description','unitPrice','quantity','amount');}

if (empty($cleanItems)) {
    echo json_encode(['success' => false, 'message' => 'No valid line items found.']);
    exit;
}

$db = Database::getInstance();

try {
    // Check invoice exists + not paid/cancelled
    $invCheck = $db->prepare("SELECT id, status FROM invoices WHERE id = :id AND account_id = :aid");
    $invCheck->execute([':id' => $invoiceId, ':aid' => $accountId]);
    $row = $invCheck->fetch();

    if (!$row) {
        echo json_encode(['success' => false, 'message' => 'Invoice not found.']);
        exit;
    }

    if (in_array($row['status'], ['paid', 'cancelled'])) {
        echo json_encode(['success' => false, 'message' => 'Paid or cancelled invoices cannot be edited.']);
        exit;
    }

    // Check customer belongs to this account
    $custCheck = $db->prepare("SELECT id FROM customers WHERE id = :id AND account_id = :aid");
    $custCheck->execute([':id' => $customerId, ':aid' => $accountId]);
    if (!$custCheck->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Customer not found.']);
        exit;
    }

    // Check invoice number uniqueness within this account (exclude self)
    $numCheck = $db->prepare("SELECT id FROM invoices WHERE account_id = :aid AND invoice_number = :num AND id != :id");
    $numCheck->execute([':aid' => $accountId, ':num' => $invoiceNumber, ':id' => $invoiceId]);
    if ($numCheck->fetch()) {
        echo json_encode(['success' => false, 'message' => "Invoice number '{$invoiceNumber}' already exists."]);
        exit;
    }

    $db->beginTransaction();

    // ── Update invoice ────────────────────────────────────────
    $db->prepare("
        UPDATE invoices SET
            customer_id      = :customer_id,
            invoice_number   = :invoice_number,
            issue_date       = :issue_date,
            due_date         = :due_date,
            status           = :status,
            subtotal         = :subtotal,
            tax_amount       = :tax_amount,
            discount_amount  = :discount_amount,
            total            = :total,
            balance_due      = :balance_due,
            notes            = :notes,
            terms            = :terms
        WHERE id = :id AND account_id = :aid
    ")->execute([
        ':customer_id'     => $customerId,
        ':invoice_number'  => $invoiceNumber,
        ':issue_date'      => $issueDate,
        ':due_date'        => $dueDate,
        ':status'          => $status,
        ':subtotal'        => round($subtotal,     2),
        ':tax_amount'      => round($taxAmount,    2),
        ':discount_amount' => round($discountCalc, 2),
        ':total'           => round($total,        2),
        ':balance_due'     => round($total,        2),
        ':notes'           => $notes ?: null,
        ':terms'           => $terms ?: null,
        ':id'              => $invoiceId,
        ':aid'             => $accountId,
    ]);

    // ── Delete old items + re-insert ──────────────────────────
    $db->prepare("DELETE FROM invoice_items WHERE invoice_id = :id")
       ->execute([':id' => $invoiceId]);

    $itemStmt = $db->prepare("
    INSERT INTO invoice_items
        (invoice_id, product_id, description, quantity, unit_price, total)
    VALUES
        (:invoice_id, :product_id, :description, :quantity, :unit_price, :total)
");

foreach ($cleanItems as $item) {
    $itemStmt->execute([
        ':invoice_id'  => $invoiceId,
        ':product_id'  => $item['productId'],
        ':description' => $item['description'] ?: '',
        ':quantity'    => $item['quantity'],
        ':unit_price'  => round($item['unitPrice'], 2),
        ':total'       => round($item['amount'],    2),
    ]);
}

    $db->commit();

    echo json_encode([
        'success'    => true,
        'invoice_id' => $invoiceId,
        'message'    => "Invoice {$invoiceNumber} updated successfully.",
    ]);

} catch (PDOException $e) {
    $db->rollBack();
    error_log('[InvoiceFlow][Update Invoice] ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error. Please try again.']);
}