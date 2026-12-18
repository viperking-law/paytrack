<?php

use App\Helpers\View;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: "DejaVu Sans", sans-serif; font-size: 12px; color: #222; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { border-bottom: 1px solid #ddd; padding: 8px; text-align: left; }
        td.num { text-align: right; }
    </style>
</head>
<body>
<h1><?= View::e((string) ($business['name'] ?? 'PayTrack')) ?> — Financial Report</h1>
<p>Range: <?= View::e((string) $summary['range']) ?> (<?= View::e((string) $summary['start_date']) ?> to <?= View::e((string) $summary['end_date']) ?>)</p>
<table>
    <tr><th>Metric</th><th style="text-align:right;">Value</th></tr>
    <tr><td>Invoiced Count</td><td class="num"><?= (int) $summary['invoiced_count'] ?></td></tr>
    <tr><td>Invoiced Subtotal (excl. VAT)</td><td class="num">&euro;<?= View::e((string) $summary['invoiced_subtotal']) ?></td></tr>
    <tr><td>Invoiced VAT</td><td class="num">&euro;<?= View::e((string) $summary['invoiced_vat']) ?></td></tr>
    <tr><td><strong>Invoiced Total</strong></td><td class="num"><strong>&euro;<?= View::e((string) $summary['invoiced_total']) ?></strong></td></tr>
    <tr><td>Payments Received Count</td><td class="num"><?= (int) $summary['received_count'] ?></td></tr>
    <tr><td><strong>Received Total</strong></td><td class="num"><strong>&euro;<?= View::e((string) $summary['received_total']) ?></strong></td></tr>
    <tr><td>Current Open Receivables</td><td class="num">&euro;<?= View::e((string) $summary['outstanding_total']) ?></td></tr>
</table>
</body>
</html>
