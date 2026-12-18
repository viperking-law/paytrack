<?php

use App\Helpers\View;

$s = $summary;
$qBase = 'range=' . urlencode((string) $s['range']) . '&start_date=' . urlencode((string) $s['start_date']) . '&end_date=' . urlencode((string) $s['end_date']);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0">Financial Reports</h1>
    <div class="d-flex gap-2">
        <a href="/reports/export/csv?<?= $qBase ?>" class="btn btn-sm btn-outline-secondary">Export CSV</a>
        <a href="/reports/export/pdf?<?= $qBase ?>" target="_blank" class="btn btn-sm btn-outline-dark">Export PDF</a>
    </div>
</div>

<form method="get" action="/reports" class="card shadow-sm mb-4">
    <div class="card-body row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small">Date Range</label>
            <select name="range" class="form-select form-select-sm">
                <option value="this_week" <?= $s['range'] === 'this_week' ? 'selected' : '' ?>>This Week</option>
                <option value="this_month" <?= $s['range'] === 'this_month' ? 'selected' : '' ?>>This Month</option>
                <option value="last_month" <?= $s['range'] === 'last_month' ? 'selected' : '' ?>>Last Month</option>
                <option value="this_year" <?= $s['range'] === 'this_year' ? 'selected' : '' ?>>This Year</option>
                <option value="custom" <?= $s['range'] === 'custom' ? 'selected' : '' ?>>Custom</option>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small">Custom Start</label>
            <input type="date" name="start_date" class="form-control form-control-sm" value="<?= View::e((string) $s['start_date']) ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label small">Custom End</label>
            <input type="date" name="end_date" class="form-control form-control-sm" value="<?= View::e((string) $s['end_date']) ?>">
        </div>
        <div class="col-md-3">
            <button type="submit" class="btn btn-sm btn-primary w-100">Apply</button>
        </div>
    </div>
</form>

<div class="row g-3">
    <div class="col-md-4">
        <div class="card shadow-sm"><div class="card-body">
            <div class="text-muted small">Invoiced (<?= (int) $s['invoiced_count'] ?> invoices)</div>
            <div class="fs-4 fw-bold">&euro;<?= View::e((string) $s['invoiced_total']) ?></div>
            <div class="small text-muted">Excl. VAT: &euro;<?= View::e((string) $s['invoiced_subtotal']) ?> | VAT: &euro;<?= View::e((string) $s['invoiced_vat']) ?></div>
        </div></div>
    </div>
    <div class="col-md-4">
        <div class="card shadow-sm"><div class="card-body">
            <div class="text-muted small">Received (<?= (int) $s['received_count'] ?> payments)</div>
            <div class="fs-4 fw-bold text-success">&euro;<?= View::e((string) $s['received_total']) ?></div>
            <div class="small text-muted">Cash received in period</div>
        </div></div>
    </div>
    <div class="col-md-4">
        <div class="card shadow-sm"><div class="card-body">
            <div class="text-muted small">Current Open Receivables</div>
            <div class="fs-4 fw-bold text-warning">&euro;<?= View::e((string) $s['outstanding_total']) ?></div>
            <div class="small text-muted">Across all unpaid issued invoices</div>
        </div></div>
    </div>
</div>
