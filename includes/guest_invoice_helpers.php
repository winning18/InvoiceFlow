<?php
/**
 * InvoiceFlow - Guest Invoice Processing Helpers
 * File: InvoiceFlow/includes/guest_invoice_helpers.php
 * Shared by guest/save.php and guest/update.php.
 */

if (!function_exists('resolveGuestCustomer')) {

    /**
     * Returns a guest_customers.id for this session — either an existing
     * one (verified to belong to this session) or a newly created one.
     * @throws InvalidArgumentException if no valid customer can be resolved.
     */
    function resolveGuestCustomer(int $guestSessionId, array $post): int {
        $db         = Database::getInstance();
        $customerId = (int) ($post['customer_id'] ?? 0);

        if ($customerId > 0) {
            $stmt = $db->prepare("SELECT id FROM guest_customers WHERE id = :id AND guest_session_id = :sid");
            $stmt->execute([':id' => $customerId, ':sid' => $guestSessionId]);
            if ($stmt->fetch()) {
                return $customerId;
            }
        }

        $name = trim($post['customer_name'] ?? '');
        if ($name === '') {
            throw new InvalidArgumentException('Customer name is required.');
        }

        $stmt = $db->prepare("
            INSERT INTO guest_customers (guest_session_id, name, email, phone, address, state, zip, country)
            VALUES (:sid, :name, :email, :phone, :address, :state, :zip, :country)
        ");
        $stmt->execute([
            ':sid'     => $guestSessionId,
            ':name'    => $name,
            ':email'   => trim($post['customer_email']   ?? '') ?: null,
            ':phone'   => trim($post['customer_phone']   ?? '') ?: null,
            ':address' => trim($post['customer_address'] ?? '') ?: null,
            ':state'   => trim($post['customer_state']   ?? '') ?: null,
            ':zip'     => trim($post['customer_zip']     ?? '') ?: null,
            ':country' => trim($post['customer_country'] ?? '') ?: null,
        ]);
        return (int) $db->lastInsertId();
    }

    /**
     * Validates/normalizes posted line items, persisting any brand-new
     * product/service into guest_products so it's reusable later in the
     * same session. Returns a list of ready-to-insert item rows.
     */
    function buildGuestInvoiceItems(int $guestSessionId, array $postItems): array {
        $db    = Database::getInstance();
        $items = [];

        foreach ($postItems as $it) {
            $name      = trim($it['name'] ?? '');
            $price     = max(0, (float) ($it['price'] ?? 0));
            $unit      = trim($it['unit'] ?? '') ?: 'pcs';
            $qty       = (float) ($it['qty'] ?? 0);
            $productId = (int) ($it['product_id'] ?? 0);

            if ($name === '' || $qty <= 0) {
                continue; // skip incomplete rows
            }

            if ($productId > 0) {
                $stmt = $db->prepare("SELECT id FROM guest_products WHERE id = :id AND guest_session_id = :sid");
                $stmt->execute([':id' => $productId, ':sid' => $guestSessionId]);
                if (!$stmt->fetch()) {
                    $productId = 0;
                }
            }

            if ($productId === 0) {
                $ins = $db->prepare("
                    INSERT INTO guest_products (guest_session_id, name, price, unit)
                    VALUES (:sid, :name, :price, :unit)
                ");
                $ins->execute([':sid' => $guestSessionId, ':name' => $name, ':price' => $price, ':unit' => $unit]);
                $productId = (int) $db->lastInsertId();
            }

            $items[] = [
                'product_id'  => $productId,
                'description' => $name,
                'quantity'    => $qty,
                'unit_price'  => $price,
                'unit'        => $unit,
                'total'       => round($price * $qty, 2),
            ];
        }

        return $items;
    }
}
