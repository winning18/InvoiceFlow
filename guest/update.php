<?php
/**
 * InvoiceFlow - Guest Invoice Update (edit)
 * File: InvoiceFlow/guest/update.php
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/guest_session.php';
require_once __DIR__ . '/../includes/guest_invoice_helpers.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}
if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Security token invalid. Please refresh and try again.']);
    exit;
}

$guest     = getGuestSession();
$db        = Database::getInstance();
$invoiceId = (int) ($_POST['invoice_id'] ?? 0);

$stmt = $db->prepare("SELECT id FROM guest_invoices WHERE id = :id AND guest_session_id = :sid");
$stmt->execute([':id' => $invoiceId, ':sid' => $guest['id']]);
if (!$stmt->fetch()) {
    echo json_encode(['success' => false, 'message' => 'Invoice not found (it may have expired).']);
    exit;
}

$items = buildGuestInvoiceItems((int) $guest['id'], $_POST['items'] ?? []);
if (empty($items)) {
    echo json_encode(['success' => false, 'message' => 'Please add at least one product or service.']);
    exit;
}

try {
    $customerId = resolveGuestCustomer((int) $guest['id'], $_POST);
} catch (InvalidArgumentException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}

updateGuestBusinessInfo(
    (int) $guest['id'],
    trim($_POST['business_name']    ?? ''),
    trim($_POST['business_email']   ?? ''),
    trim($_POST['business_phone']   ?? ''),
    trim($_POST['business_address'] ?? ''),
    trim($_POST['business_state']   ?? ''),
    trim($_POST['business_zip']     ?? ''),
    trim($_POST['business_country'] ?? '')
);

if (($_POST['remove_logo'] ?? '0') === '1') {
    updateGuestBusinessLogo((int) $guest['id'], null);
} elseif (!empty($_POST['logo_data'])) {
    updateGuestBusinessLogo((int) $guest['id'], $_POST['logo_data']);
}

$subtotal  = array_sum(array_column($items, 'total'));
$taxRate   = max(0, min(100, (float) ($_POST['tax_rate'] ?? 0)));
$taxAmount = round($subtotal * $taxRate / 100, 2);
$total     = round($subtotal + $taxAmount, 2);
$status    = in_array($_POST['status'] ?? '', ['draft', 'sent'], true) ? $_POST['status'] : 'draft';
$issueDate = $_POST['issue_date'] ?? date('Y-m-d');
$dueDate   = $_POST['due_date']   ?? date('Y-m-d', strtotime('+14 days'));
$notes     = trim($_POST['notes'] ?? '');
$currency  = strtoupper(trim($_POST['currency'] ?? ''));
if (!preg_match('/^[A-Z]{3}$/', $currency)) $currency = 'USD';

$db->beginTransaction();
try {
    $upd = $db->prepare("
        UPDATE guest_invoices SET
            guest_customer_id = :cid, issue_date = :issue, due_date = :due, currency = :currency,
            subtotal = :subtotal, tax_rate = :tax_rate, tax_amount = :tax_amount,
            total = :total, status = :status, notes = :notes
        WHERE id = :id AND guest_session_id = :sid
    ");
    $upd->execute([
        ':cid'        => $customerId,
        ':issue'      => $issueDate,
        ':due'        => $dueDate,
        ':currency'   => $currency,
        ':subtotal'   => $subtotal,
        ':tax_rate'   => $taxRate,
        ':tax_amount' => $taxAmount,
        ':total'      => $total,
        ':status'     => $status,
        ':notes'      => $notes ?: null,
        ':id'         => $invoiceId,
        ':sid'        => $guest['id'],
    ]);

    // Replace line items wholesale — simpler and correct for a full-form edit
    $db->prepare("DELETE FROM guest_invoice_items WHERE guest_invoice_id = :id")
       ->execute([':id' => $invoiceId]);

    $itemStmt = $db->prepare("
        INSERT INTO guest_invoice_items
            (guest_invoice_id, guest_product_id, description, quantity, unit_price, unit, total, sort_order)
        VALUES
            (:iid, :pid, :desc, :qty, :price, :unit, :total, :sort)
    ");
    foreach ($items as $i => $item) {
        $itemStmt->execute([
            ':iid'   => $invoiceId,
            ':pid'   => $item['product_id'],
            ':desc'  => $item['description'],
            ':qty'   => $item['quantity'],
            ':price' => $item['unit_price'],
            ':unit'  => $item['unit'],
            ':total' => $item['total'],
            ':sort'  => $i,
        ]);
    }

    $db->commit();
    echo json_encode(['success' => true, 'invoice_id' => $invoiceId]);

} catch (\Exception $e) {
    $db->rollBack();
    error_log('[InvoiceFlow][Guest] Update failed: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Something went wrong updating your invoice.']);
}
