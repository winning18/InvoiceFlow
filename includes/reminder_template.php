<?php
/**
 * InvoiceFlow - Reminder Email Template
 * File: InvoiceFlow/includes/reminder_template.php
 *
 * Variables: $inv, $customerName, $senderName, $appName, $appUrl,
 *            $daysOverdue, $stage, $stageLabel
 */

$stageColors = [
    0 => ['bg'=>'#3b82f6', 'light'=>'#eff6ff', 'border'=>'#bfdbfe', 'label'=>'Payment Due Soon'],
    1 => ['bg'=>'#f59e0b', 'light'=>'#fffbeb', 'border'=>'#fde68a', 'label'=>'Payment Overdue'],
    2 => ['bg'=>'#ef4444', 'light'=>'#fef2f2', 'border'=>'#fecaca', 'label'=>'Second Notice'],
    3 => ['bg'=>'#7f1d1d', 'light'=>'#fef2f2', 'border'=>'#fca5a5', 'label'=>'Final Notice'],
];
$sc = $stageColors[$stage];

$overdueText = $daysOverdue <= 0
    ? 'is due on <strong>'.date('F d, Y', strtotime($inv['due_date'])).'</strong>'
    : 'was due on <strong>'.date('F d, Y', strtotime($inv['due_date'])).'</strong> — <strong>'.$daysOverdue.' day'.($daysOverdue!==1?'s':'').' overdue</strong>';

$urgencyMessage = match($stage) {
    0 => "This is a friendly reminder that the above invoice is due soon. Please arrange payment at your earliest convenience.",
    1 => "This invoice is now overdue. Please process payment as soon as possible to avoid any disruption to your account.",
    2 => "Despite our previous reminder, this invoice remains unpaid. We kindly request that you settle this balance immediately.",
    3 => "This is a final notice. Immediate payment is required. Please contact us urgently if you are experiencing difficulties.",
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title><?= htmlspecialchars($subject) ?></title>
</head>
<body style="margin:0;padding:0;background:#f4f6fc;font-family:'Segoe UI',Helvetica,Arial,sans-serif;">

<table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6fc;padding:40px 0;">
  <tr><td align="center">
    <table width="600" cellpadding="0" cellspacing="0"
           style="background:#ffffff;border-radius:12px;
                  box-shadow:0 4px 24px rgba(0,0,0,.08);overflow:hidden;">

      <!-- Header -->
      <tr>
        <td style="background:<?= $sc['bg'] ?>;padding:28px 40px;text-align:center;">
          <p style="margin:0 0 4px;color:rgba(255,255,255,.8);font-size:11px;
                    text-transform:uppercase;letter-spacing:.12em;">
            <?= htmlspecialchars($appName) ?>
          </p>
          <h1 style="margin:0;color:#ffffff;font-size:22px;font-weight:700;">
            <?= $sc['label'] ?>
          </h1>
        </td>
      </tr>

      <!-- Invoice badge -->
      <tr>
        <td style="padding:28px 40px 0;text-align:center;">
          <span style="display:inline-block;background:<?= $sc['light'] ?>;
                       color:<?= $sc['bg'] ?>;font-size:13px;font-weight:700;
                       padding:6px 20px;border-radius:99px;border:1px solid <?= $sc['border'] ?>;
                       letter-spacing:.04em;">
            INVOICE #<?= htmlspecialchars($inv['invoice_number']) ?>
          </span>
        </td>
      </tr>

      <!-- Body -->
      <tr>
        <td style="padding:24px 40px 0;">
          <p style="margin:0;font-size:16px;color:#1f2937;font-weight:600;">
            Hi <?= htmlspecialchars($customerName) ?>,
          </p>
          <p style="margin:12px 0 0;font-size:14px;color:#4b5563;line-height:1.8;">
            <?= $urgencyMessage ?>
          </p>
        </td>
      </tr>

      <!-- Invoice summary -->
      <tr>
        <td style="padding:24px 40px 0;">
          <table width="100%" cellpadding="0" cellspacing="0"
                 style="background:#f9fafb;border-radius:8px;
                        border:1px solid #e5e7eb;overflow:hidden;">
            <tr>
              <td style="padding:14px 20px;border-bottom:1px solid #e5e7eb;">
                <table width="100%" cellpadding="0" cellspacing="0"><tr>
                  <td style="font-size:11px;color:#9ca3af;text-transform:uppercase;letter-spacing:.08em;">Invoice Number</td>
                  <td align="right" style="font-size:13px;font-weight:700;color:#111827;">#<?= htmlspecialchars($inv['invoice_number']) ?></td>
                </tr></table>
              </td>
            </tr>
            <tr>
              <td style="padding:14px 20px;border-bottom:1px solid #e5e7eb;">
                <table width="100%" cellpadding="0" cellspacing="0"><tr>
                  <td style="font-size:11px;color:#9ca3af;text-transform:uppercase;letter-spacing:.08em;">Due Date</td>
                  <td align="right" style="font-size:13px;font-weight:600;color:#374151;">
                    <?= date('F d, Y', strtotime($inv['due_date'])) ?>
                    <?php if ($daysOverdue > 0): ?>
                    <span style="color:<?= $sc['bg'] ?>;font-size:11px;margin-left:6px;">
                      (<?= $daysOverdue ?> day<?= $daysOverdue!==1?'s':'' ?> overdue)
                    </span>
                    <?php endif; ?>
                  </td>
                </tr></table>
              </td>
            </tr>
            <?php if ((float)$inv['amount_paid'] > 0): ?>
            <tr>
              <td style="padding:14px 20px;border-bottom:1px solid #e5e7eb;">
                <table width="100%" cellpadding="0" cellspacing="0"><tr>
                  <td style="font-size:11px;color:#9ca3af;text-transform:uppercase;letter-spacing:.08em;">Amount Paid</td>
                  <td align="right" style="font-size:13px;font-weight:600;color:#10b981;">
                    $<?= number_format((float)$inv['amount_paid'],2) ?>
                  </td>
                </tr></table>
              </td>
            </tr>
            <?php endif; ?>
            <tr>
              <td style="padding:16px 20px;background:<?= $sc['bg'] ?>;">
                <table width="100%" cellpadding="0" cellspacing="0"><tr>
                  <td style="font-size:13px;color:rgba(255,255,255,.85);font-weight:600;">Balance Due</td>
                  <td align="right" style="font-size:22px;font-weight:700;color:#ffffff;">
                    $<?= number_format((float)$inv['balance_due'],2) ?>
                  </td>
                </tr></table>
              </td>
            </tr>
          </table>
        </td>
      </tr>

      <?php if ($stage >= 2): ?>
      <!-- Urgent notice box -->
      <tr>
        <td style="padding:20px 40px 0;">
          <div style="background:<?= $sc['light'] ?>;border:1px solid <?= $sc['border'] ?>;
                      border-radius:8px;padding:14px 18px;">
            <p style="margin:0;font-size:13px;color:#374151;line-height:1.7;">
              ⚠️ <strong>Action Required:</strong>
              If you have already made this payment, please disregard this notice
              and send us your payment confirmation. Otherwise, please contact us
              immediately to resolve this matter.
            </p>
          </div>
        </td>
      </tr>
      <?php endif; ?>

      <!-- Divider -->
      <tr>
        <td style="padding:28px 40px 0;">
          <hr style="border:none;border-top:1px solid #e5e7eb;margin:0;">
        </td>
      </tr>

      <!-- Sign-off -->
      <tr>
        <td style="padding:20px 40px 32px;">
          <p style="margin:0;font-size:14px;color:#374151;">
            Best regards,<br>
            <strong><?= htmlspecialchars($senderName) ?></strong><br>
            <span style="color:#9ca3af;font-size:13px;"><?= htmlspecialchars($appName) ?></span>
          </p>
        </td>
      </tr>

      <!-- Footer -->
      <tr>
        <td style="background:#f9fafb;padding:16px 40px;
                   border-top:1px solid #e5e7eb;text-align:center;">
          <p style="margin:0;font-size:11px;color:#9ca3af;">
            This reminder was sent via <?= htmlspecialchars($appName) ?>.
            &nbsp;&middot;&nbsp;<?= date('Y') ?>
          </p>
        </td>
      </tr>

    </table>
  </td></tr>
</table>
</body>
</html>
