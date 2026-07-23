<?php
/**
 * InvoiceFlow - Save Invoice (AJAX Handler)
 * File: InvoiceFlow/invoices/save.php
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success'=>false,'message'=>'Invalid request.']);
    exit;
}
if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success'=>false,'message'=>'Security token invalid.']);
    exit;
}

$accountId = (int) ($_SESSION['account_id'] ?? 0);
if (isSubscriptionExpired($accountId)) {
    echo json_encode(['success'=>false,'message'=>'Your subscription has expired. Renew your plan in Settings to create new invoices.']);
    exit;
}
if (isInvoiceLimitReached($accountId)) {
    echo json_encode(['success'=>false,'message'=>"You've reached your plan's invoice limit for this billing term. Upgrade your plan in Settings to create more invoices."]);
    exit;
}

// ── Inputs ────────────────────────────────────────────────────
$userId        = (int)   ($_SESSION['user_id']     ?? 0);
$customerId    = (int)   ($_POST['customer_id']    ?? 0);
$issueDate     = trim($_POST['issue_date']         ?? '');
$dueDate       = trim($_POST['due_date']           ?? '');
$status        = trim($_POST['status']             ?? 'draft');
$currency      = strtoupper(trim($_POST['currency'] ?? ''));
$notes         = trim($_POST['notes']              ?? '');
$internalNotes = trim($_POST['terms']              ?? '');
$subtotal      = max(0, (float) ($_POST['subtotal']      ?? 0));
$taxAmount     = max(0, (float) ($_POST['tax_amount']     ?? 0));
$discountCalc  = max(0, (float) ($_POST['discount_calc']  ?? 0));
$total         = max(0, (float) ($_POST['total']          ?? 0));
$items         = $_POST['items'] ?? [];

// ── Always generate fresh invoice number server-side ──────────
$invoiceNumber = generateInvoiceNumber($accountId);

$validStatuses = ['draft','sent','paid','partial','overdue','cancelled'];
if (!in_array($status, $validStatuses)) $status = 'draft';
if (!preg_match('/^[A-Z]{3}$/', $currency)) $currency = getSetting('default_currency', 'USD', $accountId);

// ── Validation ────────────────────────────────────────────────
if ($userId <= 0) {
    echo json_encode(['success'=>false,'message'=>'Session expired. Please log in again.']);
    exit;
}
if ($customerId <= 0) {
    echo json_encode(['success'=>false,'message'=>'Please select a customer.']);
    exit;
}
$custCheck = Database::getInstance()->prepare("SELECT id FROM customers WHERE id = :id AND account_id = :aid");
$custCheck->execute([':id' => $customerId, ':aid' => $accountId]);
if (!$custCheck->fetch()) {
    echo json_encode(['success'=>false,'message'=>'Customer not found.']);
    exit;
}
if ($issueDate === '' || $dueDate === '') {
    echo json_encode(['success'=>false,'message'=>'Issue date and due date are required.']);
    exit;
}
if (empty($items)) {
    echo json_encode(['success'=>false,'message'=>'At least one line item is required.']);
    exit;
}

// ── Clean line items ──────────────────────────────────────────
$ownProductsStmt = Database::getInstance()
    ->prepare("SELECT id, name FROM products WHERE account_id = :aid");
$ownProductsStmt->execute([':aid' => $accountId]);
$ownProducts   = $ownProductsStmt->fetchAll(PDO::FETCH_KEY_PAIR); // id => name
$ownProductIds = array_keys($ownProducts);

$cleanItems = [];
foreach ($items as $item) {
    $productId    = (int)   ($item['product_id'] ?? 0);
    $description  = trim($item['description']    ?? '');
    $unitPrice    = max(0, (float) ($item['unit_price'] ?? 0));
    $quantity     = (float) ($item['quantity']   ?? 0);
    $rawSubtotal  = $unitPrice * $quantity;
    $itemDiscount = max(0, min((float) ($item['discount'] ?? 0), $rawSubtotal));
    $itemTotal    = round($rawSubtotal - $itemDiscount, 2);
    if ($productId <= 0 || $quantity <= 0 || !in_array($productId, $ownProductIds, true)) continue;
    // invoice_items.description is NOT NULL — a product with no
    // description of its own, added without the user typing one in,
    // must not resolve to '' -> null and crash the whole save.
    if ($description === '') $description = $ownProducts[$productId];
    $cleanItems[] = [
        'productId'   => $productId,
        'description' => $description,
        'unitPrice'   => $unitPrice,
        'quantity'    => $quantity,
        'discount'    => $itemDiscount,
        'total'       => $itemTotal,
    ];
}

if (empty($cleanItems)) {
    echo json_encode(['success'=>false,'message'=>'Please add at least one valid line item.']);
    exit;
}

$db = Database::getInstance();

try {
    $db->beginTransaction();

    // ── Insert invoice ────────────────────────────────────────
    $stmt = $db->prepare("
        INSERT INTO invoices (
            account_id, user_id, customer_id, invoice_number,
            issue_date, due_date, status, currency,
            subtotal, tax_amount, discount,
            total, balance_due, notes, internal_notes
        ) VALUES (
            :account_id, :user_id, :customer_id, :invoice_number,
            :issue_date, :due_date, :status, :currency,
            :subtotal, :tax_amount, :discount,
            :total, :balance_due, :notes, :internal_notes
        )
    ");
    $stmt->execute([
        ':account_id'     => $accountId,
        ':user_id'        => $userId,
        ':customer_id'    => $customerId,
        ':invoice_number' => $invoiceNumber,
        ':issue_date'     => $issueDate,
        ':due_date'       => $dueDate,
        ':status'         => $status,
        ':currency'       => $currency,
        ':subtotal'       => round($subtotal,     2),
        ':tax_amount'     => round($taxAmount,    2),
        ':discount'       => round($discountCalc, 2),
        ':total'          => round($total,        2),
        ':balance_due'    => round($total,        2),
        ':notes'          => $notes         ?: null,
        ':internal_notes' => $internalNotes ?: null,
    ]);

    $invoiceId = (int) $db->lastInsertId();

    // ── Insert line items ─────────────────────────────────────
    $itemStmt = $db->prepare("
        INSERT INTO invoice_items (
            invoice_id, product_id, description,
            quantity, unit_price, discount, total
        ) VALUES (
            :invoice_id, :product_id, :description,
            :quantity, :unit_price, :discount, :total
        )
    ");
    foreach ($cleanItems as $item) {
        $itemStmt->execute([
            ':invoice_id'  => $invoiceId,
            ':product_id'  => $item['productId'],
            ':description' => $item['description'],
            ':quantity'    => $item['quantity'],
            ':unit_price'  => round($item['unitPrice'], 2),
            ':discount'    => round($item['discount'],  2),
            ':total'       => round($item['total'],     2),
        ]);
    }

    $db->commit();

    echo json_encode([
        'success'    => true,
        'invoice_id' => $invoiceId,
        'message'    => "Invoice {$invoiceNumber} created successfully."
    ]);

} catch (PDOException $e) {
    $db->rollBack();
    error_log('[InvoiceFlow][Save Invoice] ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Database error. Please try again.'
    ]);
}
