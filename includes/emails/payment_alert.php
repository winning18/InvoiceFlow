<?php
/**
 * InvoiceFlow - Admin Payment Alert Email
 * File: InvoiceFlow/includes/emails/payment_alert.php
 */
return function($inv, $paid, $balance, $ref, $channel, $currency, $payerEmail) {
    $fmt       = fn($n) => number_format((float)$n, 2);
    $bizName   = htmlspecialchars($inv['business_name'] ?? 'InvoiceFlow');
    $custName  = htmlspecialchars($inv['customer_name'] ?? 'Customer');
    $invNum    = htmlspecialchars($inv['invoice_number'] ?? '');
    $chanLabel = ucwords(str_replace('_', ' ', $channel ?? 'Online'));
    $isPartial = $balance > 0;
    $date      = date('F d, Y \a\t H:i');
    $invoiceUrl= APP_URL . '/invoices/view.php?id=' . ($inv['id'] ?? '');

    ob_start(); ?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f3f4f6;font-family:'Segoe UI',Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:32px 16px;">
  <tr><td align="center">
  <table width="100%" cellpadding="0" cellspacing="0"
         style="max-width:560px;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,0.07);">

    <!-- Header -->
    <tr>
      <td style="background:#111827;padding:24px 32px;">
        <div style="font-size:12px;color:#9ca3af;text-transform:uppercase;letter-spacing:1px;margin-bottom:4px;">
          InvoiceFlow · Admin Alert
        </div>
        <div style="font-size:20px;font-weight:700;color:#fff;">
          💰 Payment <?= $isPartial ? 'Partially ' : '' ?>Received
        </div>
      </td>
    </tr>

    <!-- Amount -->
    <tr>
      <td style="background:<?= $isPartial ? '#fef3c7' : '#d1fae5' ?>;padding:20px 32px;text-align:center;">
        <div style="font-size:13px;color:#6b7280;margin-bottom:4px;">Amount Received</div>
        <div style="font-size:34px;font-weight:800;color:<?= $isPartial ? '#d97706' : '#059669' ?>;">
          <?= $currency ?> <?= $fmt($paid) ?>
        </div>
        <?php if ($isPartial): ?>
        <div style="font-size:13px;color:#d97706;margin-top:4px;">
          Balance remaining: <?= $currency ?> <?= $fmt($balance) ?>
        </div>
        <?php else: ?>
        <div style="font-size:13px;color:#059669;margin-top:6px;">Invoice fully settled ✓</div>
        <?php endif; ?>
      </td>
    </tr>

    <!-- Details -->
    <tr>
      <td style="padding:28px 32px;">
        <p style="font-size:14px;color:#374151;margin:0 0 20px;">
          <strong><?= $custName ?></strong> just made a payment online. Details below:
        </p>

        <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:24px;">
          <?php foreach ([
            ['Customer',       $custName],
            ['Email',          $payerEmail ?: '—'],
            ['Invoice',        $invNum],
            ['Reference',      $ref],
            ['Method',         $chanLabel],
            ['Date & Time',    $date],
            ['Status',         $isPartial ? 'Partial Payment' : 'Fully Paid'],
          ] as [$l,$v]): ?>
          <tr>
            <td style="font-size:13px;color:#6b7280;padding:8px 0;border-bottom:1px solid #f3f4f6;width:40%;"><?= $l ?></td>
            <td style="font-size:13px;font-weight:600;color:#111827;padding:8px 0;border-bottom:1px solid #f3f4f6;">
              <?= htmlspecialchars($v) ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </table>

        <table width="100%" cellpadding="0" cellspacing="0">
          <tr><td align="center">
            <a href="<?= $invoiceUrl ?>"
               style="display:inline-block;background:#111827;color:#fff;text-decoration:none;
                      font-size:14px;font-weight:600;padding:13px 32px;border-radius:8px;">
              View Invoice in Dashboard →
            </a>
          </td></tr>
        </table>
      </td>
    </tr>

    <!-- Footer -->
    <tr>
      <td style="background:#f9fafb;border-top:1px solid #e5e7eb;padding:16px 32px;text-align:center;">
        <div style="font-size:12px;color:#9ca3af;">Automated alert · <?= $bizName ?> · InvoiceFlow</div>
      </td>
    </tr>
  </table>
  </td></tr>
</table>
</body>
</html>
<?php
    return ob_get_clean();
};