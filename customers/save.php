<?php
/**
 * InvoiceFlow - Save Customer (Add + Edit AJAX Handler)
 * File: InvoiceFlow/customers/save.php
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

// ── Sanitize Inputs ───────────────────────────────────────────
$customerId = (int)   ($_POST['customer_id'] ?? 0);
$name       = capLen(trim($_POST['name']     ?? ''), 150);
$email      = capLen(trim($_POST['email']    ?? ''), 150);
$phone      = capLen(trim($_POST['phone']    ?? ''), 30);
$company    = capLen(trim($_POST['company']  ?? ''), 150);
$address    = trim($_POST['address']         ?? '');
$city       = capLen(trim($_POST['city']     ?? ''), 100);
$state      = capLen(trim($_POST['state']    ?? ''), 100);
$zip        = capLen(trim($_POST['zip']      ?? ''), 20);
$country    = capLen(trim($_POST['country']  ?? 'United States'), 100);
$notes      = trim($_POST['notes']           ?? '');
$isActive   = (int) ($_POST['is_active']     ?? 1);

// ── Server-side Validation ────────────────────────────────────
if ($name === '') {
    echo json_encode(['success' => false,
        'message' => 'Customer name is required.']);
    exit;
}
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false,
        'message' => 'A valid email address is required.']);
    exit;
}

$db        = Database::getInstance();
$accountId = (int) $_SESSION['account_id'];

try {
    // Check email uniqueness within this account (exclude self on edit)
    $emailCheck = $db->prepare(
        "SELECT id FROM customers
         WHERE account_id = :aid AND email = :email AND id != :id"
    );
    $emailCheck->execute([':aid' => $accountId, ':email' => $email, ':id' => $customerId]);
    if ($emailCheck->fetch()) {
        echo json_encode(['success' => false,
            'message' => 'A customer with this email already exists.']);
        exit;
    }

    if ($customerId > 0) {
        // ── UPDATE ────────────────────────────────────────────
        $check = $db->prepare(
            "SELECT id FROM customers WHERE id = :id AND account_id = :aid"
        );
        $check->execute([':id' => $customerId, ':aid' => $accountId]);
        if (!$check->fetch()) {
            echo json_encode(['success' => false,
                'message' => 'Customer not found.']);
            exit;
        }

        $stmt = $db->prepare("
            UPDATE customers SET
                name       = :name,
                email      = :email,
                phone      = :phone,
                company    = :company,
                address    = :address,
                city       = :city,
                state      = :state,
                zip        = :zip,
                country    = :country,
                notes      = :notes,
                is_active  = :is_active
            WHERE id = :id AND account_id = :aid
        ");
        $stmt->execute([
            ':name'      => $name,
            ':email'     => $email,
            ':phone'     => $phone      ?: null,
            ':company'   => $company    ?: null,
            ':address'   => $address    ?: null,
            ':city'      => $city       ?: null,
            ':state'     => $state      ?: null,
            ':zip'       => $zip        ?: null,
            ':country'   => $country    ?: 'United States',
            ':notes'     => $notes      ?: null,
            ':is_active' => $isActive,
            ':id'        => $customerId,
            ':aid'       => $accountId,
        ]);

        echo json_encode([
            'success' => true,
            'message' => "'{$name}' has been updated successfully."
        ]);

    } else {
        // ── INSERT ────────────────────────────────────────────
        $stmt = $db->prepare("
            INSERT INTO customers
                (account_id, name, email, phone, company, address,
                 city, state, zip, country, notes, is_active)
            VALUES
                (:aid, :name, :email, :phone, :company, :address,
                 :city, :state, :zip, :country, :notes, :is_active)
        ");
        $stmt->execute([
            ':aid'       => $accountId,
            ':name'      => $name,
            ':email'     => $email,
            ':phone'     => $phone      ?: null,
            ':company'   => $company    ?: null,
            ':address'   => $address    ?: null,
            ':city'      => $city       ?: null,
            ':state'     => $state      ?: null,
            ':zip'       => $zip        ?: null,
            ':country'   => $country    ?: 'United States',
            ':notes'     => $notes      ?: null,
            ':is_active' => $isActive,
        ]);

        echo json_encode([
            'success' => true,
            'message' => "'{$name}' has been added successfully."
        ]);
    }

} catch (PDOException $e) {
    error_log('[InvoiceFlow][Customers] ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Database error. Please try again.'
    ]);
}