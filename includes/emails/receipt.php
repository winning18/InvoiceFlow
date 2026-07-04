<?php
/**
 * InvoiceFlow - Customer Payment Receipt Email Template
 * File: InvoiceFlow/includes/emails/receipt.php
 */
return function($inv, $paid, $balance, $ref, $channel, $currency) {
    $fmt        = fn($n) => number_format((float)$n, 2);
    $bizName    = htmlspecialchars($inv['business_name'] ?? 'InvoiceFlow');
    $custName   = htmlspecialchars($inv['customer_name'] ?? 'Customer');
    $invNum     = htmlspecialchars($inv['invoice_number'] ?? '');
    $chanLabel  = ucwords(str_replace('_', ' ', $channel ?? 'Online'));
    $isPartial  = $balance > 0;
    $payUrl     = APP_URL . '/pay/?token=' . urlencode($inv['payment_token'] ?? '');
    $date       = date('F d, Y \a\t H:i');
    $statusColor = $isPartial ? '#f59e0b' : '#10b981';
    $statusBg    = $isPartial ? '#fef3c7' : '#d1fae5';

    ob_start(); ?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f3f4f6;font-family:'Segoe UI',Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:32px 16px;">
  <tr><td align="center">
  <table width="100%" cellpadding="0" cellspacing="0"
         style="max-width:560px;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,0.07);">

    <!-- Header -->
    <tr>
      <td style="background:#0d6efd;padding:28px 32px;text-align:center;">
        <div style="font-size:22px;font-weight:700;color:#ffffff;"><?= $bizName ?></div>
        <div style="font-size:13px;color:rgba(255,255,255,0.8);margin-top:4px;">Payment Receipt</div>
      </td>
    </tr>

    <!-- Status Banner -->
    <tr>
      <td style="background:<?= $statusBg ?>;padding:14px 32px;text-align:center;">
        <span style="background:<?= $statusColor ?>;color:#fff;font-size:12px;font-weight:600;
                     padding:4px 14px;border-radius:99px;">
          <?= $isPartial ? '⚡ PARTIAL PAYMENT RECEIVED' : '✅ PAYMENT CONFIRMED' ?>
        </span>
      </td>
    </tr>

    <!-- Body -->
    <tr>
      <td style="padding:32px;">
        <p style="margin:0 0 20px;font-size:15px;color:#374151;">
          Hi <strong><?= $custName ?></strong>,<br><br>
          <?php if ($isPartial): ?>
            We've received your partial payment for invoice <strong><?= $invNum ?></strong>.
            There is still a remaining balance to be settled.
          <?php else: ?>
            Your payment for invoice <strong><?= $invNum ?></strong> has been fully settled. Thank you! 🎉
          <?php endif; ?>
        </p>

        <!-- Amount Box -->
        <table width="100%" cellpadding="0" cellspacing="0"
               style="background:#f9fafb;border-radius:10px;border:1px solid #e5e7eb;margin-bottom:24px;">
          <tr><td style="padding:20px 24px;">
            <table width="100%" cellpadding="0" cellspacing="0">
              <tr>
                <td style="font-size:13px;color:#6b7280;padding-bottom:10px;">Amount Paid</td>
                <td align="right" style="font-size:22px;font-weight:800;color:#10b981;padding-bottom:10px;">
                  <?= $currency ?> <?= $fmt($paid) ?>
                </td>
              </tr>
              <?php if ($isPartial): ?>
              <tr>
                <td colspan="2" style="border-top:1px solid #e5e7eb;padding-top:10px;"></td>
              </tr>
              <tr>
                <td style="font-size:13px;color:#6b7280;">Remaining Balance</td>
                <td align="right" style="font-size:17px;font-weight:700;color:#f59e0b;">
                  <?= $currency ?> <?= $fmt($balance) ?>
                </td>
              </tr>
              <?php endif; ?>
            </table>
          </td></tr>
        </table>

        <!-- Detail rows -->
        <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:28px;">
          <?php foreach ([
            ['Invoice',    $invNum],
            ['Reference',  $ref],
            ['Method',     $chanLabel],
            ['Date',       $date],
            ['Status',     $isPartial ? 'Partially Paid' : 'Fully Paid'],
          ] as [$l,$v]): ?>
          <tr>
            <td style="font-size:13px;color:#6b7280;padding:7px 0;border-bottom:1px solid #f3f4f6;"><?= $l ?></td>
            <td align="right" style="font-size:13px;font-weight:600;color:#111827;padding:7px 0;border-bottom:1px solid #f3f4f6;">
              <?= htmlspecialchars($v) ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </table>

        <?php if ($isPartial): ?>
        <!-- Pay remaining CTA -->
        <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:24px;">
          <tr><td align="center">
            <a href="<?= $payUrl ?>"
               style="display:inline-block;background:#0d6efd;color:#fff;text-decoration:none;
                      font-size:15px;font-weight:600;padding:14px 36px;border-radius:8px;">
              Pay Remaining Balance →
            </a>
            <div style="margin-top:8px;font-size:11px;color:#9ca3af;">
              Or: <a href="<?= $payUrl ?>" style="color:#0d6efd;"><?= $payUrl ?></a>
            </div>
          </td></tr>
        </table>
        <?php endif; ?>

        <p style="font-size:13px;color:#6b7280;margin:0;">
          Keep reference <strong><?= htmlspecialchars($ref) ?></strong> for your records.
        </p>
      </td>
    </tr>

    <!-- Footer -->
    <tr>
      <td style="background:#f9fafb;border-top:1px solid #e5e7eb;padding:20px 32px;text-align:center;">
        <div style="font-size:12px;color:#9ca3af;">Auto-generated by <?= $bizName ?> · Powered by Paystack</div>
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