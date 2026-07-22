<?php
/**
 * InvoiceFlow - PDF HTML Template
 * File: InvoiceFlow/invoices/pdf_template.php
 *
 * IMPORTANT: No Bootstrap, no external CSS.
 * Dompdf uses inline <style> only.
 * All layout uses tables — most reliable in Dompdf.
 * No flexbox, no grid, no external fonts.
 */

// ── Pull business settings ────────────────────────────────────
$bizName    = getSetting('business_name', APP_NAME);
$bizEmail   = getSetting('business_email');
$bizPhone   = getSetting('business_phone');
$bizAddress = getSetting('business_address');
$bizCity    = getSetting('business_city');
$bizState   = getSetting('business_state');
$bizZip     = getSetting('business_zip');
$bizCountry = getSetting('business_country');
$bizWebsite = getSetting('business_website');
$bizLogo    = getSetting('business_logo');
$invFooter  = getSetting('invoice_footer', 'Thank you for your business!');
$dueDays    = getSetting('default_due_days', '30');

// Build logo HTML for Dompdf (must be absolute file path, not URL)
$logoHtml = '';
if ($bizLogo) {
    $absLogo = realpath(__DIR__ . '/../' . $bizLogo);
    if ($absLogo && file_exists($absLogo)) {
        $ext  = strtolower(pathinfo($absLogo, PATHINFO_EXTENSION));
        $mime = $ext === 'svg' ? 'image/svg+xml' : 'image/' . $ext;
        $b64  = base64_encode(file_get_contents($absLogo));
        $logoHtml = '<img src="data:' . $mime . ';base64,' . $b64 . '" '
                  . 'style="max-height:55px;max-width:160px;object-fit:contain;" alt="Logo">';
    }
}

// Build business address lines
$bizAddrLines = array_filter([
    $bizAddress,
    trim($bizCity . ($bizState ? ', ' . $bizState : '') . ($bizZip ? ' ' . $bizZip : '')),
    $bizCountry,
]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<style>

/* ── Reset ──────────────────────────────────────────── */
* { margin:0; padding:0; box-sizing:border-box; }

/* Type scale (PDF column, pt — not a 1:1 px->pt map) — role: size/weight
   title 20pt/500 · total 14pt/500 · heading 11pt/500
   body 9.5pt/400 · label 8pt/400 · fine print 7.5pt/400
   Mirrored in includes/guest_pdf_template.php and, in px, in the web views. */
body {
    font-family: 'Inter', 'DejaVu Sans', Helvetica, Arial, sans-serif;
    font-size: 9.5pt;
    font-weight: 400;
    color: #1f2937;
    background: #ffffff;
    line-height: 1.5;
}

.page { padding: 40px 48px; }

/* ── Header ─────────────────────────────────────────── */
.header-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 24px;
}
.header-table td { vertical-align: top; padding: 0; }

.brand-name {
    font-size: 20pt;
    font-weight: 500;
    line-height: 1.3;
    color: #3730A3;
    letter-spacing: -0.3px;
}
.brand-sub {
    font-size: 8pt;
    font-weight: 400;
    color: #9ca3af;
    margin-top: 3px;
    text-transform: uppercase;
    letter-spacing: 0.08em;
}
.inv-title {
    font-size: 20pt;
    font-weight: 500;
    line-height: 1.3;
    color: #1f2937;
    text-align: right;
    letter-spacing: -0.5px;
}
.inv-number {
    font-size: 8pt;
    font-weight: 400;
    color: #6b7280;
    text-align: right;
    margin-top: 4px;
    font-variant-numeric: tabular-nums;
}
.status-badge {
    display: inline-block;
    padding: 3px 12px;
    border-radius: 30px;
    font-size: 8pt;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.1em;
}

/* ── Gradient divider ───────────────────────────────── */
.divider-gradient {
    height: 3px;
    background: #3730A3;
    margin: 18px 0;
    border: none;
}
.divider-light {
    height: 1px;
    background: #e5e7eb;
    margin: 18px 0;
    border: none;
}

/* ── Meta strip (dates) ─────────────────────────────── */
.meta-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 24px;
    background: #f9fafb;
    border-radius: 6px;
    font-variant-numeric: tabular-nums;
}
.meta-table td {
    padding: 10px 16px;
    border-right: 1px solid #e5e7eb;
    vertical-align: top;
}
.meta-table td:last-child { border-right: none; }
.meta-label {
    font-size: 8pt;
    font-weight: 400;
    text-transform: uppercase;
    letter-spacing: 0.12em;
    color: #9ca3af;
    display: block;
    margin-bottom: 4px;
}
.meta-value {
    font-size: 9.5pt;
    font-weight: 400;
    color: #111827;
}
.meta-value.overdue { color: #dc2626; }
.meta-value.accent  { color: #3730A3; font-size: 14pt; font-weight: 500; }

/* ── Bill From / Bill To ────────────────────────────── */
.address-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 24px;
}
.address-table td {
    width: 50%;
    vertical-align: top;
    padding: 0;
    padding-right: 20px;
}
.address-table td:last-child {
    padding-right: 0;
    padding-left: 20px;
    border-left: 1px solid #e5e7eb;
}
.section-label {
    font-size: 8pt;
    font-weight: 400;
    text-transform: uppercase;
    letter-spacing: 0.12em;
    color: #9ca3af;
    margin-bottom: 8px;
}
.addr-name {
    font-size: 9.5pt;
    font-weight: 600; /* SemiBold — deliberate emphasis exception so the
                          name doesn't disappear into the address below it */
    color: #111827;
    margin-bottom: 4px;
}
.addr-detail {
    font-size: 9.5pt;
    font-weight: 400;
    color: #4b5563;
    line-height: 1.5;
}

/* ── Line items table ───────────────────────────────── */
.items-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 2px;
    font-variant-numeric: tabular-nums;
}
.items-table thead tr {
    background: #3730A3;
}
.items-table thead th {
    color: #ffffff;
    font-size: 8pt;
    font-weight: 400;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    padding: 9px 10px;
    text-align: left;
}
.items-table thead th.text-right { text-align: right; }

.items-table tbody tr {
    border-bottom: 1px solid #f3f4f6;
}
.items-table tbody tr.row-even {
    background: #f9fafb;
}
.items-table tbody td {
    padding: 9px 10px;
    font-size: 9.5pt;
    font-weight: 400;
    line-height: 1.3;
    color: #374151;
    vertical-align: top;
}
.items-table tbody td.text-right { text-align: right; }
.item-name {
    font-size: 9.5pt;
    font-weight: 500; /* emphasis exception, same reasoning as .addr-name */
    color: #111827;
}
.item-desc {
    font-size: 7.5pt;
    font-weight: 400;
    color: #9ca3af;
    margin-top: 2px;
}

/* ── Totals ─────────────────────────────────────────── */
.totals-outer {
    width: 100%;
    margin-top: 4px;
}
.totals-table {
    float: right;
    width: 260px;
    border-collapse: collapse;
    margin-top: 12px;
    font-variant-numeric: tabular-nums;
}
.totals-table td {
    padding: 5px 10px;
    font-size: 9.5pt;
    font-weight: 400;
    line-height: 1.3;
    vertical-align: middle;
}
.t-label  { color: #6b7280; text-align: left; }
.t-amount { text-align: right; font-weight: 400; color: #111827; }
.t-discount { text-align: right; font-weight: 400; color: #dc2626; }
.grand-row td {
    border-top: 2px solid #e5e7eb;
    padding-top: 10px;
    padding-bottom: 10px;
    font-size: 14pt;
    font-weight: 500;
}
.grand-row .t-label  { color: #111827; }
.grand-row .t-amount { color: #3730A3; font-size: 14pt; }

.balance-row td {
    background: #fef2f2;
    color: #dc2626;
    font-weight: 500;
    font-size: 14pt;
}
.paid-row td { color: #16a34a; font-weight: 500; font-size: 9.5pt; }
.clearfix::after { content: ""; display: table; clear: both; }

/* ── Notes + Terms ──────────────────────────────────── */
.notes-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 28px;
}
.notes-table td {
    width: 50%;
    vertical-align: top;
    padding-right: 18px;
}
.notes-table td:last-child {
    padding-right: 0;
    padding-left: 18px;
    border-left: 1px solid #e5e7eb;
}
.notes-box {
    background: #f9fafb;
    border-radius: 5px;
    padding: 10px 12px;
    font-size: 9.5pt;
    font-weight: 400;
    color: #4b5563;
    line-height: 1.5;
}

/* ── Footer ─────────────────────────────────────────── */
.pdf-footer {
    margin-top: 32px;
    padding-top: 12px;
    border-top: 1px solid #e5e7eb;
    text-align: center;
    font-size: 7.5pt;
    font-weight: 400;
    color: #9ca3af;
    line-height: 1.5;
}

</style>
</head>
<body>
<div class="page">

    <!-- ════ HEADER ════════════════════════════════════ -->
    <table class="header-table">
        <tr>
            <td style="width:55%;">
                <?php if ($logoHtml): ?>
                    <?= $logoHtml ?>
                    <div class="brand-sub"><?= e($bizName) ?></div>
                <?php else: ?>
                    <div class="brand-name"><?= e($bizName) ?></div>
                    <div class="brand-sub">Professional Invoicing</div>
                <?php endif; ?>
            </td>
            <td style="width:45%; text-align:right;">
                <div class="inv-title">INVOICE</div>
                <div class="inv-number"># <?= e($inv['invoice_number']) ?></div>
                <div style="margin-top:8px;">
                    <span class="status-badge"
                          style="background:<?= $sc['bg'] ?>;color:<?= $sc['text'] ?>;">
                        <?= strtoupper($inv['status']) ?>
                    </span>
                </div>
            </td>
        </tr>
    </table>

    <div class="divider-gradient"></div>

    <!-- ════ META STRIP ════════════════════════════════ -->
    <table class="meta-table">
        <tr>
            <td>
                <span class="meta-label">Invoice Date</span>
                <span class="meta-value"><?= formatDate($inv['issue_date']) ?></span>
            </td>
            <td>
                <span class="meta-label">Due Date</span>
                <span class="meta-value<?= $isOverdue ? ' overdue' : '' ?>">
                    <?= formatDate($inv['due_date']) ?><?= $isOverdue ? ' ⚠' : '' ?>
                </span>
            </td>
            <td>
                <span class="meta-label">Amount Due</span>
                <span class="meta-value accent">
                    <?= formatCurrency((float)$inv['balance_due'], $inv['currency']) ?>
                </span>
            </td>
            <td>
                <span class="meta-label">Payment Terms</span>
                <span class="meta-value">Net <?= e($dueDays) ?></span>
            </td>
        </tr>
    </table>

    <!-- ════ BILL FROM / BILL TO ═══════════════════════ -->
    <table class="address-table">
        <tr>
            <td>
                <div class="section-label">From</div>
                <div class="addr-name"><?= e($bizName) ?></div>
                <div class="addr-detail">
                    <?php foreach ($bizAddrLines as $line): ?>
                        <?= e($line) ?><br>
                    <?php endforeach; ?>
                    <?php if ($bizEmail): ?>
                        <?= e($bizEmail) ?><br>
                    <?php endif; ?>
                    <?php if ($bizPhone): ?>
                        <?= e($bizPhone) ?><br>
                    <?php endif; ?>
                    <?php if ($bizWebsite): ?>
                        <?= e($bizWebsite) ?>
                    <?php endif; ?>
                </div>
            </td>
            <td>
                <div class="section-label">Bill To</div>
                <div class="addr-name"><?= e($inv['customer_name']) ?></div>
                <div class="addr-detail">
                    <?php if (!empty($inv['customer_company'])): ?>
                        <?= e($inv['customer_company']) ?><br>
                    <?php endif; ?>
                    <?= e($inv['customer_email']) ?>
                    <?php if (!empty($inv['customer_phone'])): ?>
                        <br><?= e($inv['customer_phone']) ?>
                    <?php endif; ?>
                    <?php foreach ($custAddrLines as $line): ?>
                        <?php if (trim($line)): ?>
                            <br><?= e(trim($line)) ?>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </td>
        </tr>
    </table>

    <div class="divider-light"></div>

    <!-- ════ LINE ITEMS ════════════════════════════════ -->
    <table class="items-table">
        <thead>
            <tr>
                <th style="width:4%;">#</th>
                <th style="width:36%;">Description</th>
                <th style="width:8%;">Unit</th>
                <th style="width:10%;">Qty</th>
                <th style="width:15%;" class="text-right">Unit Price</th>
                <th style="width:8%;" class="text-right">Discount</th>
                <th style="width:19%;" class="text-right">Amount</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($lineItems as $i => $item): ?>
        <tr class="<?= ($i % 2 === 1) ? 'row-even' : '' ?>">
            <td style="color:#9ca3af;"><?= $i + 1 ?></td>
            <td>
                <div class="item-name"><?= e($item['product_name'] ?? 'Item') ?></div>
                <?php if (!empty($item['description'])): ?>
                <div class="item-desc"><?= e($item['description']) ?></div>
                <?php endif; ?>
            </td>
            <td style="color:#6b7280;"><?= e($item['unit'] ?? 'pcs') ?></td>
            <td><?= number_format((float)($item['quantity'] ?? 0), 2) ?></td>
            <td class="text-right"><?= formatCurrency((float)($item['unit_price'] ?? 0), $inv['currency']) ?></td>
            <td class="text-right" style="color:#dc2626;">
                <?php $itemDiscount = (float)($item['discount'] ?? 0); ?>
                <?= $itemDiscount > 0 ? '-' . formatCurrency($itemDiscount, $inv['currency']) : '—' ?>
            </td>
            <td class="text-right" style="font-weight:600;">
                <?= formatCurrency((float)($item['total'] ?? 0), $inv['currency']) ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <!-- ════ TOTALS ════════════════════════════════════ -->
    <div class="clearfix">
        <table class="totals-table">
            <tr>
                <td class="t-label">Subtotal</td>
                <td class="t-amount"><?= formatCurrency((float)$inv['subtotal'], $inv['currency']) ?></td>
            </tr>
            <tr>
                <td class="t-label">Tax (<?= e(getSetting('default_tax_rate','10')) ?>%)</td>
                <td class="t-amount"><?= formatCurrency((float)$inv['tax_amount'], $inv['currency']) ?></td>
            </tr>
            <?php if ((float)($inv['discount'] ?? 0) > 0): ?>
            <tr>
                <td class="t-label">Discount</td>
                <td class="t-discount">-<?= formatCurrency((float)$inv['discount'], $inv['currency']) ?></td>
            </tr>
            <?php endif; ?>
            <tr class="grand-row">
                <td class="t-label">Total</td>
                <td class="t-amount"><?= formatCurrency((float)$inv['total'], $inv['currency']) ?></td>
            </tr>
            <?php
            $amountPaid = (float)$inv['total'] - (float)$inv['balance_due'];
            if ($amountPaid > 0):
            ?>
            <tr class="paid-row">
                <td class="t-label" style="color:#16a34a;">Amount Paid</td>
                <td class="t-amount" style="color:#16a34a;"><?= formatCurrency($amountPaid, $inv['currency']) ?></td>
            </tr>
            <tr class="balance-row">
                <td class="t-label">Balance Due</td>
                <td class="t-amount"><?= formatCurrency((float)$inv['balance_due'], $inv['currency']) ?></td>
            </tr>
            <?php endif; ?>
        </table>
    </div>


    <?php
// Safe fallbacks
$paymentUrl   = $paymentUrl   ?? '';
$paymentQrUrl = $paymentQrUrl ?? '';
$showPayBlock = !in_array($inv['status'], ['paid','cancelled']) && !empty($paymentUrl);
?>

<?php if ($showPayBlock): ?>
<table style="width:100%;margin-top:18px;background:#eff6ff;
              border:1.5px solid #bfdbfe;border-radius:6px;">
  <tr>
    <td style="padding:12px 14px;vertical-align:middle;">
      <div style="font-size:8pt;font-weight:700;color:#1d4ed8;
                  text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px;">
        PAY ONLINE
      </div>
      <div style="font-size:8.5pt;color:#1e40af;margin-bottom:6px;">
        Pay securely with Card, Mobile Money, or Bank Transfer.
      </div>
      <div style="font-size:7.5pt;color:#1d4ed8;word-break:break-all;">
        <?= htmlspecialchars($paymentUrl) ?>
      </div>
    </td>
    <?php if ($paymentQrUrl): ?>
    <td style="width:96px;text-align:right;padding:12px 14px;vertical-align:middle;">
      <img src="<?= htmlspecialchars($paymentQrUrl) ?>"
           width="90" height="90" alt="Scan to Pay">
      <div style="font-size:6.5pt;color:#94a3b8;text-align:center;margin-top:2px;">
        Scan to Pay
      </div>
    </td>
    <?php endif; ?>
  </tr>
</table>
<?php endif; ?>


    <!-- ════ NOTES ══════════════════════════════════════ -->
    <?php
    $notesText   = !empty($inv['notes'])          ? $inv['notes']          : getSetting('invoice_notes');
    $footerText  = !empty($inv['internal_notes'])  ? $inv['internal_notes'] : getSetting('invoice_footer');
    $hasNotes    = !empty($notesText);
    $hasFooterTxt= !empty($footerText);
    ?>
    <?php if ($hasNotes || $hasFooterTxt): ?>
    <div class="divider-light" style="margin-top:40px;"></div>
    <table class="notes-table">
        <tr>
            <?php if ($hasNotes): ?>
            <td>
                <div class="section-label">Notes</div>
                <div class="notes-box"><?= nl2br(e($notesText)) ?></div>
            </td>
            <?php endif; ?>
            <?php if ($hasFooterTxt): ?>
            <td>
                <div class="section-label">Payment Terms</div>
                <div class="notes-box"><?= nl2br(e($footerText)) ?></div>
            </td>
            <?php endif; ?>
        </tr>
    </table>
    <?php endif; ?>

    <!-- ════ FOOTER ════════════════════════════════════ -->
    <div class="pdf-footer">
        <?= e($invFooter) ?>
        &nbsp;&middot;&nbsp;
        Generated by <?= e($bizName) ?>
        &nbsp;&middot;&nbsp;
        <?= date('F d, Y') ?>
    </div>

</div>
</body>
</html>
