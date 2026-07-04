<?php
/**
 * InvoiceFlow - Record Payment (AJAX)
 * File: InvoiceFlow/payments/record.php
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();
require_once __DIR__ . '/../emails/payment_confirmation.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']); exit;
}
if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Security token invalid.']); exit;
}

$invoiceId   = (int)   ($_POST['invoice_id']   ?? 0);
$amount      = (float) ($_POST['amount']        ?? 0);
$paymentDate = trim($_POST['payment_date']      ?? '');
$method      = trim($_POST['method']            ?? 'bank_transfer');
$reference   = trim($_POST['reference']         ?? '');
$notes       = trim($_POST['notes']             ?? '');
$userId      = (int)   ($_SESSION['user_id']    ?? 0);

$validMethods = ['cash','bank_transfer','credit_card','paypal','cheque','crypto','other'];

if ($invoiceId <= 0)                          { echo json_encode(['success'=>false,'message'=>'Invalid invoice.']); exit; }
if ($amount <= 0)                             { echo json_encode(['success'=>false,'message'=>'Amount must be greater than zero.']); exit; }
if (!$paymentDate || !strtotime($paymentDate)){ echo json_encode(['success'=>false,'message'=>'Invalid payment date.']); exit; }
if (!in_array($method, $validMethods))        { echo json_encode(['success'=>false,'message'=>'Invalid payment method.']); exit; }

$db = Database::getInstance();

// Fetch invoice
$stmt = $db->prepare("SELECT * FROM invoices WHERE id = :id");
$stmt->execute([':id' => $invoiceId]);
$inv = $stmt->fetch();
if (!$inv) { echo json_encode(['success'=>false,'message'=>'Invoice not found.']); exit; }
if ($inv['status'] === 'cancelled') { echo json_encode(['success'=>false,'message'=>'Cannot record payment on a cancelled invoice.']); exit; }

$balanceDue = (float) $inv['balance_due'];
if ($amount > $balanceDue + 0.001) {
    echo json_encode(['success'=>false,'message'=>'Payment amount ($'.number_format($amount,2).') exceeds balance due ($'.number_format($balanceDue,2).').']);
    exit;
}

try {
    $db->beginTransaction();

    // Insert payment
    $db->prepare("
        INSERT INTO payments (invoice_id, amount, payment_date, method, reference, notes, recorded_by)
        VALUES (:invoice_id, :amount, :payment_date, :method, :reference, :notes, :recorded_by)
    ")->execute([
        ':invoice_id'   => $invoiceId,
        ':amount'       => $amount,
        ':payment_date' => $paymentDate,
        ':method'       => $method,
        ':reference'    => $reference ?: null,
        ':notes'        => $notes     ?: null,
        ':recorded_by'  => $userId,
    ]);

    // Recalculate totals from payments table
    $totalPaid = (float) $db->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id = :id")
        ->execute([':id' => $invoiceId]) ? $db->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id = $invoiceId")->fetchColumn() : 0;

    $totalPaidStmt = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id = :id");
    $totalPaidStmt->execute([':id' => $invoiceId]);
    $totalPaid  = (float) $totalPaidStmt->fetchColumn();
    $newBalance = max(0, (float)$inv['total'] - $totalPaid);

    // Determine new status
    if ($newBalance <= 0.001) {
        $newStatus = 'paid';
        $paidAt    = date('Y-m-d H:i:s');
    } elseif ($totalPaid > 0) {
        $newStatus = 'partial';
        $paidAt    = null;
    } else {
        $newStatus = $inv['status'];
        $paidAt    = null;
    }

    $db->prepare("
        UPDATE invoices
        SET amount_paid = :amount_paid,
            balance_due = :balance_due,
            status      = :status,
            paid_at     = CASE WHEN :paid_at IS NOT NULL THEN :paid_at2 ELSE paid_at END,
            updated_at  = NOW()
        WHERE id = :id
    ")->execute([
        ':amount_paid' => $totalPaid,
        ':balance_due' => $newBalance,
        ':status'      => $newStatus,
        ':paid_at'     => $paidAt,
        ':paid_at2'    => $paidAt,
        ':id'          => $invoiceId,
    ]);

    $db->commit();


    $db->commit();

// Send payment confirmation email (best-effort; failures shouldn't break API)
try {
    sendPaymentConfirmation($invoiceId, $amount, $method, $paymentDate, $userId);
} catch (\Throwable $e) {
    error_log('[InvoiceFlow][PaymentEmail] ' . $e->getMessage());
}

echo json_encode([
    'success'     => true,
    'message'     => 'Payment of $'.number_format($amount,2).' recorded successfully.',
    'new_status'  => $newStatus,
    'amount_paid' => number_format($totalPaid, 2),
    'balance_due' => number_format($newBalance, 2),
]);

    echo json_encode([
        'success'     => true,
        'message'     => 'Payment of $'.number_format($amount,2).' recorded successfully.',
        'new_status'  => $newStatus,
        'amount_paid' => number_format($totalPaid, 2),
        'balance_due' => number_format($newBalance, 2),
    ]);

} catch (\Throwable $e) {
    $db->rollBack();
    error_log('[InvoiceFlow][Payment] ' . $e->getMessage());
    echo json_encode(['success'=>false,'message'=>'Failed to record payment. Please try again.']);
}
