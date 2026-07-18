<?php
/**
 * InvoiceFlow - Guest Invoice PDF Template
 * File: InvoiceFlow/includes/guest_pdf_template.php
 * Expects: $inv (guest_invoices row + customer_* + business_* fields), $items (guest_invoice_items rows)
 * Ported from invoices/pdf_template.php so guest and account PDFs read as
 * one design system. Differences: no PAY ONLINE block (guest invoices never
 * have an online payment link), business info comes from the guest session
 * instead of account settings, and the watermark stays since guest invoices
 * are unpaid/unsubscribed.
 *
 * IMPORTANT: No Bootstrap, no external CSS. Dompdf uses inline <style> only.
 * All layout uses tables — most reliable in Dompdf. No flexbox/grid.
 */
$isOverdue = ($inv['status'] === 'sent' && strtotime($inv['due_date']) < time());
// See includes/functions.php's getStatusColor() for the single source of
// truth shared across web + PDF, account + guest.
$sc = getStatusColor($inv['status']);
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
   Mirrored in invoices/pdf_template.php and, in px, in the web views. */
body {
    font-family: 'Inter', 'DejaVu Sans', Helvetica, Arial, sans-serif;
    font-size: 9.5pt;
    font-weight: 400;
    color: #1f2937;
    background: #ffffff;
    line-height: 1.5;
}

.page { padding: 40px 48px; }

/* ── Watermark — centered, large, behind everything ──── */
.watermark {
    position: fixed;
    top: 50%; left: 50%;
    transform: translate(-50%, -50%) rotate(-30deg);
    font-size: 110px;
    font-weight: 800;
    color: #3730A3;
    opacity: 0.07;
    white-space: nowrap;
}

/* ── Header ─────────────────────────────────────────── */
.header-table { width: 100%; border-collapse: collapse; margin-bottom: 24px; }
.header-table td { vertical-align: top; padding: 0; }

.brand-name { font-size: 20pt; font-weight: 500; line-height: 1.3; color: #3730A3; letter-spacing: -0.3px; }
.brand-sub { font-size: 8pt; font-weight: 400; color: #9ca3af; margin-top: 3px; text-transform: uppercase; letter-spacing: 0.08em; }
.inv-title { font-size: 20pt; font-weight: 500; line-height: 1.3; color: #1f2937; text-align: right; letter-spacing: -0.5px; }
.inv-number { font-size: 8pt; font-weight: 400; color: #6b7280; text-align: right; margin-top: 4px; font-variant-numeric: tabular-nums; }
.status-badge {
    display: inline-block; padding: 3px 12px; border-radius: 30px;
    font-size: 8pt; font-weight: 500; text-transform: uppercase; letter-spacing: 0.1em;
}

/* ── Gradient divider ───────────────────────────────── */
.divider-gradient { height: 3px; background: #3730A3; margin: 18px 0; border: none; }
.divider-light { height: 1px; background: #e5e7eb; margin: 18px 0; border: none; }

/* ── Meta strip (dates) ─────────────────────────────── */
.meta-table { width: 100%; border-collapse: collapse; margin-bottom: 24px; background: #f9fafb; border-radius: 6px; font-variant-numeric: tabular-nums; }
.meta-table td { padding: 10px 16px; border-right: 1px solid #e5e7eb; vertical-align: top; }
.meta-table td:last-child { border-right: none; }
.meta-label { font-size: 8pt; font-weight: 400; text-transform: uppercase; letter-spacing: 0.12em; color: #9ca3af; display: block; margin-bottom: 4px; }
.meta-value { font-size: 9.5pt; font-weight: 400; color: #111827; }
.meta-value.overdue { color: #dc2626; }
.meta-value.accent  { color: #3730A3; font-size: 14pt; font-weight: 500; }

/* ── Bill From / Bill To ────────────────────────────── */
.address-table { width: 100%; border-collapse: collapse; margin-bottom: 24px; }
.address-table td { width: 50%; vertical-align: top; padding: 0; padding-right: 20px; }
.address-table td:last-child { padding-right: 0; padding-left: 20px; border-left: 1px solid #e5e7eb; }
.section-label { font-size: 8pt; font-weight: 400; text-transform: uppercase; letter-spacing: 0.12em; color: #9ca3af; margin-bottom: 8px; }
.addr-name { font-size: 9.5pt; font-weight: 600; color: #111827; margin-bottom: 4px; }
.addr-detail { font-size: 9.5pt; font-weight: 400; color: #4b5563; line-height: 1.5; }

/* ── Line items table ───────────────────────────────── */
.items-table { width: 100%; border-collapse: collapse; margin-bottom: 2px; font-variant-numeric: tabular-nums; }
.items-table thead tr { background: #3730A3; }
.items-table thead th {
    color: #ffffff; font-size: 8pt; font-weight: 400; text-transform: uppercase;
    letter-spacing: 0.08em; padding: 9px 10px; text-align: left;
}
.items-table thead th.text-right { text-align: right; }
.items-table tbody tr { border-bottom: 1px solid #f3f4f6; }
.items-table tbody tr.row-even { background: #f9fafb; }
.items-table tbody td { padding: 9px 10px; font-size: 9.5pt; font-weight: 400; line-height: 1.3; color: #374151; vertical-align: top; }
.items-table tbody td.text-right { text-align: right; }
.item-name { font-size: 9.5pt; font-weight: 500; color: #111827; }

/* ── Totals ─────────────────────────────────────────── */
.totals-table { float: right; width: 260px; border-collapse: collapse; margin-top: 12px; font-variant-numeric: tabular-nums; }
.totals-table td { padding: 5px 10px; font-size: 9.5pt; font-weight: 400; line-height: 1.3; vertical-align: middle; }
.t-label  { color: #6b7280; text-align: left; }
.t-amount { text-align: right; font-weight: 400; color: #111827; }
.grand-row td { border-top: 2px solid #e5e7eb; padding-top: 10px; padding-bottom: 10px; font-size: 14pt; font-weight: 500; }
.grand-row .t-label  { color: #111827; }
.grand-row .t-amount { color: #3730A3; font-size: 14pt; }
.clearfix::after { content: ""; display: table; clear: both; }

/* ── Notes ──────────────────────────────────────────── */
.notes-table { width: 100%; border-collapse: collapse; margin-top: 28px; }
.notes-table td { width: 100%; vertical-align: top; }
.notes-box { background: #f9fafb; border-radius: 5px; padding: 10px 12px; font-size: 9.5pt; font-weight: 400; color: #4b5563; line-height: 1.5; }

/* ── Footer ─────────────────────────────────────────── */
.pdf-footer { margin-top: 32px; padding-top: 12px; border-top: 1px solid #e5e7eb; text-align: center; font-size: 7.5pt; font-weight: 400; color: #9ca3af; line-height: 1.5; }
.pdf-footer b { color: #3730A3; }

</style>
</head>
<body>

<div class="watermark">InvoiceFlow</div>

<div class="page">

    <!-- ════ HEADER ════════════════════════════════════ -->
    <table class="header-table">
        <tr>
            <td style="width:55%;">
                <?php if (!empty($inv['business_logo_html'])): ?>
                    <?= $inv['business_logo_html'] ?>
                    <div class="brand-sub"><?= e($inv['business_name'] ?: 'Guest Business') ?></div>
                <?php else: ?>
                    <div class="brand-name"><?= e($inv['business_name'] ?: 'Guest Business') ?></div>
                    <div class="brand-sub">Guest Invoice</div>
                <?php endif; ?>
            </td>
            <td style="width:45%; text-align:right;">
                <div class="inv-title">INVOICE</div>
                <div class="inv-number"># <?= e($inv['invoice_number']) ?></div>
                <div style="margin-top:8px;">
                    <span class="status-badge" style="background:<?= $sc['bg'] ?>;color:<?= $sc['text'] ?>;">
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
                <span class="meta-value"><?= date('M d, Y', strtotime($inv['issue_date'])) ?></span>
            </td>
            <td>
                <span class="meta-label">Due Date</span>
                <span class="meta-value<?= $isOverdue ? ' overdue' : '' ?>">
                    <?= date('M d, Y', strtotime($inv['due_date'])) ?><?= $isOverdue ? ' ⚠' : '' ?>
                </span>
            </td>
            <td>
                <span class="meta-label">Total Due</span>
                <span class="meta-value accent"><?= formatCurrency((float)$inv['total'], $inv['currency']) ?></span>
            </td>
        </tr>
    </table>

    <!-- ════ BILL FROM / BILL TO ═══════════════════════ -->
    <table class="address-table">
        <tr>
            <td>
                <div class="section-label">From</div>
                <div class="addr-name"><?= e($inv['business_name'] ?: 'Guest Business') ?></div>
                <div class="addr-detail">
                    <?php if (!empty($inv['business_address'])): ?><?= e($inv['business_address']) ?><br><?php endif; ?>
                    <?php if (!empty($inv['business_email'])): ?><?= e($inv['business_email']) ?><br><?php endif; ?>
                    <?php if (!empty($inv['business_phone'])): ?><?= e($inv['business_phone']) ?><?php endif; ?>
                </div>
            </td>
            <td>
                <div class="section-label">Bill To</div>
                <div class="addr-name"><?= e($inv['customer_name']) ?></div>
                <div class="addr-detail">
                    <?php if (!empty($inv['customer_email'])): ?><?= e($inv['customer_email']) ?><br><?php endif; ?>
                    <?php if (!empty($inv['customer_phone'])): ?><?= e($inv['customer_phone']) ?><br><?php endif; ?>
                    <?php if (!empty($inv['customer_address'])): ?><?= e($inv['customer_address']) ?><?php endif; ?>
                </div>
            </td>
        </tr>
    </table>

    <div class="divider-light"></div>

    <!-- ════ LINE ITEMS ════════════════════════════════ -->
    <table class="items-table">
        <thead>
            <tr>
                <th style="width:5%;">#</th>
                <th style="width:37%;">Description</th>
                <th style="width:12%;">Unit</th>
                <th style="width:12%;">Qty</th>
                <th style="width:17%;" class="text-right">Unit Price</th>
                <th style="width:17%;" class="text-right">Amount</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($items as $i => $it): ?>
        <tr class="<?= ($i % 2 === 1) ? 'row-even' : '' ?>">
            <td style="color:#9ca3af;"><?= $i + 1 ?></td>
            <td><div class="item-name"><?= e($it['description']) ?></div></td>
            <td style="color:#6b7280;"><?= e($it['unit'] ?? 'pcs') ?></td>
            <td><?= number_format((float)($it['quantity'] ?? 0), 2) ?></td>
            <td class="text-right"><?= formatCurrency((float)($it['unit_price'] ?? 0), $inv['currency']) ?></td>
            <td class="text-right" style="font-weight:600;"><?= formatCurrency((float)($it['total'] ?? 0), $inv['currency']) ?></td>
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
                <td class="t-label">Tax (<?= number_format((float)$inv['tax_rate'], 2) ?>%)</td>
                <td class="t-amount"><?= formatCurrency((float)$inv['tax_amount'], $inv['currency']) ?></td>
            </tr>
            <tr class="grand-row">
                <td class="t-label">Total</td>
                <td class="t-amount"><?= formatCurrency((float)$inv['total'], $inv['currency']) ?></td>
            </tr>
        </table>
    </div>

    <!-- ════ NOTES ══════════════════════════════════════ -->
    <?php if (!empty($inv['notes'])): ?>
    <div class="divider-light" style="margin-top:40px;"></div>
    <table class="notes-table">
        <tr>
            <td>
                <div class="section-label">Notes</div>
                <div class="notes-box"><?= nl2br(e($inv['notes'])) ?></div>
            </td>
        </tr>
    </table>
    <?php endif; ?>

    <!-- ════ FOOTER ════════════════════════════════════ -->
    <div class="pdf-footer">
        Created with <b>InvoiceFlow</b> — a free guest invoice, not affiliated with a paid subscription
        &nbsp;&middot;&nbsp;
        <?= date('F d, Y') ?>
    </div>

</div>
</body>
</html>
