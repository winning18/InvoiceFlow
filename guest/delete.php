<?php
/**
 * InvoiceFlow - Guest Invoice Delete
 * File: InvoiceFlow/guest/delete.php
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/guest_session.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}
if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Security token invalid.']);
    exit;
}

$guest     = getGuestSession();
$db        = Database::getInstance();
$invoiceId = (int) ($_POST['id'] ?? 0);

$stmt = $db->prepare("DELETE FROM guest_invoices WHERE id = :id AND guest_session_id = :sid");
$stmt->execute([':id' => $invoiceId, ':sid' => $guest['id']]);

echo json_encode(['success' => $stmt->rowCount() > 0]);
