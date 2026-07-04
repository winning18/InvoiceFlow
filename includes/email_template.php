<?php
/**
 * InvoiceFlow - HTML Email Template
 * File: InvoiceFlow/includes/email_template.php
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice <?= htmlspecialchars($inv['invoice_number']) ?></title>
</head>
<body style="margin:0;padding:0;background:#f4f6fc;font-family:'Segoe UI',Helvetica,Arial,sans-serif;">

<table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6fc;padding:40px 0;">
  <tr>
    <td align="center">
      <table width="600" cellpadding="0" cellspacing="0"
             style="background:#ffffff;border-radius:12px;box-shadow:0 4px 24px rgba(0,0,0,.08);overflow:hidden;">

        <!-- Header -->
        <tr>
          <td style="background:linear-gradient(135deg,#667eea 0,#764ba2 100%);padding:32px 40px;text-align:center;">
            <h1 style="margin:0;color:#ffffff;font-size:26px;font-weight:700;letter-spacing:-0.3px;">
              <?= htmlspecialchars($appName) ?>
            </h1>
            <p style="margin:6px 0 0;color:rgba(255,255,255,.75);font-size:12px;text-transform:uppercase;letter-spacing:.1em;">
              Professional Invoicing
            </p>
          </td>
        </tr>

        <!-- Invoice badge -->
        <tr>
          <td style="padding:32px 40px 0;text-align:center;">
            <span style="display:inline-block;background:#f0f4ff;color:#667eea;font-size:13px;font-weight:700;padding:6px 20px;border-radius:99px;letter-spacing:.04em;">
              INVOICE <?= htmlspecialchars($inv['invoice_number']) ?>
            </span>
          </td>
        </tr>

        <!-- Greeting + message -->
        <tr>
          <td style="padding:24px 40px 0;">
            <p style="margin:12px 0 0;font-size:14px;color:#4b5563;line-height:1.7;">
              <?= nl2br(htmlspecialchars($message)) ?>
            </p>
          </td>
        </tr>

        <!-- Invoice summary card -->
        <tr>
          <td style="padding:28px 40px 0;">
            <table width="100%" cellpadding="0" cellspacing="0"
                   style="background:#f9fafb;border-radius:8px;border:1px solid #e5e7eb;overflow:hidden;">

              <!-- Invoice Number -->
              <tr>
                <td style="padding:16px 20px;border-bottom:1px solid #e5e7eb;">
                  <table width="100%" cellpadding="0" cellspacing="0"><tr>
                    <td style="font-size:11px;color:#9ca3af;text-transform:uppercase;letter-spacing:.08em;">Invoice Number</td>
                    <td align="right" style="font-size:13px;font-weight:700;color:#111827;"><?= htmlspecialchars($inv['invoice_number']) ?></td>
                  </tr></table>
                </td>
              </tr>

              <!-- Issue Date -->
              <tr>
                <td style="padding:16px 20px;border-bottom:1px solid #e5e7eb;">
                  <table width="100%" cellpadding="0" cellspacing="0"><tr>
                    <td style="font-size:11px;color:#9ca3af;text-transform:uppercase;letter-spacing:.08em;">Issue Date</td>
                    <td align="right" style="font-size:13px;font-weight:600;color:#374151;"><?= date('F d, Y', strtotime($inv['issue_date'])) ?></td>
                  </tr></table>
                </td>
              </tr>

              <!-- Due Date -->
              <tr>
                <td style="padding:16px 20px;border-bottom:1px solid #e5e7eb;">
                  <table width="100%" cellpadding="0" cellspacing="0"><tr>
                    <td style="font-size:11px;color:#9ca3af;text-transform:uppercase;letter-spacing:.08em;">Due Date</td>
                    <td align="right" style="font-size:13px;font-weight:600;color:#374151;"><?= date('F d, Y', strtotime($inv['due_date'])) ?></td>
                  </tr></table>
                </td>
              </tr>

              <!-- Amount Due -->
              <tr>
                <td style="padding:16px 20px;background:#667eea;">
                  <table width="100%" cellpadding="0" cellspacing="0"><tr>
                    <td style="font-size:13px;color:rgba(255,255,255,.85);font-weight:600;">Amount Due</td>
                    <td align="right" style="font-size:20px;font-weight:700;color:#ffffff;">
                      <?= htmlspecialchars('$' . number_format((float)$inv['balance_due'], 2)) ?>
                    </td>
                  </tr></table>
                </td>
              </tr>

            </table>
          </td>
        </tr>

        <!-- ✅ PAY THIS INVOICE ONLINE — inside the card, above sign-off -->
        <?php if (!empty($paymentUrl)): ?>
        <tr>
          <td style="padding:28px 40px 0;text-align:center;">
            <p style="margin:0 0 4px;font-size:15px;font-weight:700;color:#111827;">
              🧾 Pay This Invoice Online
            </p>
            <p style="margin:0 0 16px;font-size:13px;color:#6b7280;">
              Pay securely with Card, Mobile Money, or Bank Transfer.
            </p>
            <a href="<?= htmlspecialchars($paymentUrl) ?>"
               style="display:inline-block;background:#667eea;color:#ffffff;font-size:15px;font-weight:700;
                      padding:14px 40px;border-radius:8px;text-decoration:none;letter-spacing:.02em;">
              💳 Pay Now →
            </a>
            <p style="margin:12px 0 0;font-size:12px;color:#9ca3af;">
              Or copy this link:
              <a href="<?= htmlspecialchars($paymentUrl) ?>"
                 style="color:#667eea;word-break:break-all;text-decoration:none;">
                <?= htmlspecialchars($paymentUrl) ?>
              </a>
            </p>
          </td>
        </tr>
        <?php endif; ?>

        <!-- PDF note -->
        <tr>
          <td style="padding:20px 40px 0;">
            <p style="margin:0;font-size:13px;color:#6b7280;background:#fffbeb;border:1px solid #fcd34d;border-radius:6px;padding:12px 16px;">
              📎 <strong>Your invoice PDF is attached</strong> to this email. Please review and contact us if you have any questions.
            </p>
          </td>
        </tr>

        <!-- Divider -->
        <tr>
          <td style="padding:28px 40px 0;">
            <hr style="border:none;border-top:1px solid #e5e7eb;margin:0;">
          </td>
        </tr>

        <!-- Sender sign-off -->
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
          <td style="background:#f9fafb;padding:16px 40px;border-top:1px solid #e5e7eb;text-align:center;">
            <p style="margin:0;font-size:11px;color:#9ca3af;">
              This invoice was sent via <?= htmlspecialchars($appName) ?>. &nbsp;&middot;&nbsp; <?= date('Y') ?>
            </p>
          </td>
        </tr>

      </table>
    </td>
  </tr>
</table>

</body>
</html>