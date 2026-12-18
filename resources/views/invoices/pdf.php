<?php

use App\Helpers\View;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: "DejaVu Sans", sans-serif; font-size: 12px; color: #222; }
        .header { width: 100%; margin-bottom: 24px; }
        .header td { vertical-align: top; }
        h1 { margin: 0 0 8px 0; font-size: 22px; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 16px; }
        table.items th, table.items td { border-bottom: 1px solid #ddd; padding: 6px; text-align: left; }
        table.items th.num, table.items td.num { text-align: right; }
        .totals { width: 45%; margin-left: auto; margin-top: 16px; border-collapse: collapse; }
        .totals td { padding: 4px 6px; }
        .totals td.num { text-align: right; }
        .statement { margin-top: 20px; font-size: 11px; color: #444; }
    </style>
</head>
<body>
<table class="header">
    <tr>
        <td style="width: 55%;">
            <h1><?= View::e((string) ($seller['legal_name'] ?: ($seller['name'] ?? ''))) ?></h1>
            <?php if (!empty($seller['address_line1'])): ?><?= View::e((string) $seller['address_line1']) ?><br><?php endif; ?>
            <?php if (!empty($seller['postal_code']) || !empty($seller['city'])): ?><?= View::e(trim((string) ($seller['postal_code'] ?? '') . ' ' . ($seller['city'] ?? ''))) ?><br><?php endif; ?>
            <?php if (!empty($seller['kvk_number'])): ?>KvK: <?= View::e((string) $seller['kvk_number']) ?><br><?php endif; ?>
            <?php if (!empty($seller['vat_number'])): ?>VAT: <?= View::e((string) $seller['vat_number']) ?><br><?php endif; ?>
            <?php if (!empty($seller['iban'])): ?>IBAN: <?= View::e((string) $seller['iban']) ?><?php endif; ?>
        </td>
        <td style="width: 45%; text-align: right;">
            <strong>INVOICE <?= View::e((string) $invoice['invoice_number']) ?></strong><br>
            Issue date: <?= View::e((string) $invoice['issue_date']) ?><br>
            Supply date: <?= View::e((string) $invoice['supply_date']) ?><br>
            Due date: <?= View::e((string) $invoice['due_date']) ?><br><br>
            <strong>Bill To:</strong><br>
            <?= View::e((string) ($customer['legal_name'] ?: ($customer['name'] ?? ''))) ?><br>
            <?php if (!empty($customer['address_line1'])): ?><?= View::e((string) $customer['address_line1']) ?><br><?php endif; ?>
            <?php if (!empty($customer['postal_code']) || !empty($customer['city'])): ?><?= View::e(trim((string) ($customer['postal_code'] ?? '') . ' ' . ($customer['city'] ?? ''))) ?><br><?php endif; ?>
            <?php if (!empty($customer['vat_number'])): ?>VAT: <?= View::e((string) $customer['vat_number']) ?><?php endif; ?>
        </td>
    </tr>
</table>

<table class="items">
    <thead>
    <tr>
        <th>Description</th>
        <th class="num">Qty</th>
        <th class="num">Unit Price</th>
        <th class="num">Taxable</th>
        <th class="num">VAT</th>
        <th class="num">Total</th>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($items as $item): ?>
        <tr>
            <td><?= View::e((string) $item['description']) ?></td>
            <td class="num"><?= View::e((string) $item['quantity']) ?></td>
            <td class="num">&euro;<?= View::e((string) $item['unit_price']) ?></td>
            <td class="num">&euro;<?= View::e((string) $item['taxable_amount']) ?></td>
            <td class="num">&euro;<?= View::e((string) $item['line_vat']) ?> (<?= View::e((string) $item['vat_rate_percent']) ?>%)</td>
            <td class="num">&euro;<?= View::e((string) $item['line_total']) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<table class="totals">
    <tr><td>Subtotal</td><td class="num">&euro;<?= View::e((string) $invoice['subtotal']) ?></td></tr>
    <tr><td>VAT Total</td><td class="num">&euro;<?= View::e((string) $invoice['vat_total']) ?></td></tr>
    <tr><td><strong>Total</strong></td><td class="num"><strong>&euro;<?= View::e((string) $invoice['total']) ?></strong></td></tr>
    <tr><td>Paid</td><td class="num">&euro;<?= View::e((string) $invoice['paid_total']) ?></td></tr>
    <tr><td><strong>Balance Due</strong></td><td class="num"><strong>&euro;<?= View::e((string) $invoice['balance_due']) ?></strong></td></tr>
</table>

<?php if (!empty($invoice['printed_tax_statement'])): ?>
    <div class="statement"><?= View::e((string) $invoice['printed_tax_statement']) ?></div>
<?php endif; ?>
<?php if (!empty($invoice['footer_note'])): ?>
    <div class="statement"><?= View::e((string) $invoice['footer_note']) ?></div>
<?php endif; ?>
</body>
</html>
