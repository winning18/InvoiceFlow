<?php
/**
 * InvoiceFlow - Delete Payment (AJAX)
 * File: InvoiceFlow/payments/delete.php
 */
require_once __DIR__ . '/../config/app.php';
requireLogin();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success'=>false,'message'=>'Invalid request.']); exit;
}
if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success'=>false,'message'=>'Security token invalid.']); exit;
}

$paymentId = (int)($_POST['payment_id'] ?? 0);
if ($paymentId <= 0) { echo json_encode(['success'=>false,'message'=>'Invalid payment.']); exit; }

$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];

$stmt = $db->prepare("SELECT * FROM payments WHERE id = :id AND account_id = :aid");
$stmt->execute([':id' => $paymentId, ':aid' => $accountId]);
$payment = $stmt->fetch();
if (!$payment) { echo json_encode(['success'=>false,'message'=>'Payment not found.']); exit; }

$invoiceId = (int)$payment['invoice_id'];

try {
    $db->beginTransaction();

    $db->prepare("DELETE FROM payments WHERE id = :id")->execute([':id' => $paymentId]);

    // Recalculate
    $totalPaidStmt = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id = :id");
    $totalPaidStmt->execute([':id' => $invoiceId]);
    $totalPaid  = (float) $totalPaidStmt->fetchColumn();

    $invStmt = $db->prepare("SELECT total, status FROM invoices WHERE id = :id AND account_id = :aid");
    $invStmt->execute([':id' => $invoiceId, ':aid' => $accountId]);
    $inv = $invStmt->fetch();

    $newBalance = max(0, (float)$inv['total'] - $totalPaid);

    if ($newBalance <= 0.001) {
        $newStatus = 'paid';
    } elseif ($totalPaid > 0) {
        $newStatus = 'partial';
    } else {
        $newStatus = 'sent';
    }

    $db->prepare("
        UPDATE invoices
        SET amount_paid = :amount_paid,
            balance_due = :balance_due,
            status      = :status,
            paid_at     = CASE WHEN :status2 != 'paid' THEN NULL ELSE paid_at END,
            updated_at  = NOW()
        WHERE id = :id AND account_id = :aid
    ")->execute([
        ':amount_paid' => $totalPaid,
        ':balance_due' => $newBalance,
        ':status'      => $newStatus,
        ':status2'     => $newStatus,
        ':id'          => $invoiceId,
        ':aid'         => $accountId,
    ]);

    $db->commit();

    echo json_encode([
        'success'     => true,
        'message'     => 'Payment deleted successfully.',
        'new_status'  => $newStatus,
        'amount_paid' => number_format($totalPaid, 2),
        'balance_due' => number_format($newBalance, 2),
    ]);

} catch (\Throwable $e) {
    $db->rollBack();
    error_log('[InvoiceFlow][Payment Delete] ' . $e->getMessage());
    echo json_encode(['success'=>false,'message'=>'Failed to delete payment.']);
}
