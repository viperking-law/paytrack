<?php

use App\Helpers\Csrf;
use App\Helpers\View;
use App\Services\InvoiceService;

$invId = (int) $invoice['id'];
$overdue = InvoiceService::isOverdue($invoice, (string) ($timezone ?? 'Europe/Amsterdam'));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h4 mb-0"><?= View::e((string) ($invoice['invoice_number'] ?: 'Draft #' . $invId)) ?></h1>
        <span class="badge bg-secondary"><?= View::e((string) $invoice['status']) ?></span>
        <?php if ($overdue): ?><span class="badge bg-danger">overdue</span><?php endif; ?>
    </div>
    <div class="d-flex gap-2">
        <?php if ($invoice['status'] === 'draft'): ?>
            <a href="/invoices/<?= $invId ?>/edit" class="btn btn-sm btn-outline-primary">Edit Draft</a>
            <form method="post" action="/invoices/<?= $invId ?>/issue" class="m-0">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-sm btn-success">Issue Invoice</button>
            </form>
        <?php else: ?>
            <a href="/invoices/<?= $invId ?>/pdf" target="_blank" class="btn btn-sm btn-outline-dark"><i class="bi bi-file-earmark-pdf me-1"></i>Download PDF</a>
            <?php if (in_array($invoice['status'], ['sent', 'partially_paid'], true)): ?>
                <form method="post" action="/invoices/<?= $invId ?>/email" class="m-0">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn btn-sm btn-outline-primary">Email Invoice</button>
                </form>
                <form method="post" action="/invoices/<?= $invId ?>/remind" class="m-0">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn btn-sm btn-outline-warning">Send Reminder</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
        <form method="post" action="/invoices/<?= $invId ?>/duplicate" class="m-0">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-sm btn-outline-secondary">Duplicate</button>
        </form>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <div class="row mb-3">
            <div class="col-md-6">
                <strong>Customer:</strong> <?= View::e((string) $invoice['customer_name']) ?><br>
                <strong>Supply Date:</strong> <?= View::e((string) $invoice['supply_date']) ?>
            </div>
            <div class="col-md-6 text-md-end">
                <strong>Issue Date:</strong> <?= View::e((string) ($invoice['issue_date'] ?? 'Not issued')) ?><br>
                <strong>Due Date:</strong> <?= View::e((string) ($invoice['due_date'] ?? '-')) ?>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-sm">
                <thead>
                <tr><th>Description</th><th class="text-end">Qty</th><th class="text-end">Unit Price</th><th class="text-end">VAT</th><th class="text-end">Total</th></tr>
                </thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td><?= View::e((string) $item['description']) ?></td>
                        <td class="text-end"><?= View::e((string) $item['quantity']) ?></td>
                        <td class="text-end">&euro;<?= View::e((string) $item['unit_price']) ?></td>
                        <td class="text-end"><?= View::e((string) $item['vat_rate_percent']) ?>%</td>
                        <td class="text-end">&euro;<?= View::e((string) $item['line_total']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                <tr><th colspan="4" class="text-end">Subtotal</th><th class="text-end">&euro;<?= View::e((string) $invoice['subtotal']) ?></th></tr>
                <tr><th colspan="4" class="text-end">VAT Total</th><th class="text-end">&euro;<?= View::e((string) $invoice['vat_total']) ?></th></tr>
                <tr><th colspan="4" class="text-end">Total</th><th class="text-end">&euro;<?= View::e((string) $invoice['total']) ?></th></tr>
                <tr><th colspan="4" class="text-end">Paid</th><th class="text-end">&euro;<?= View::e((string) $invoice['paid_total']) ?></th></tr>
                <tr><th colspan="4" class="text-end">Balance Due</th><th class="text-end">&euro;<?= View::e((string) $invoice['balance_due']) ?></th></tr>
                </tfoot>
            </table>
        </div>
        <?php if (!empty($invoice['printed_tax_statement'])): ?>
            <p class="small text-muted mb-0"><strong>Tax statement:</strong> <?= View::e((string) $invoice['printed_tax_statement']) ?></p>
        <?php endif; ?>
    </div>
</div>

<?php if (in_array($invoice['status'], ['sent', 'partially_paid'], true)): ?>
<div class="row g-4">
    <div class="col-md-6">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h6 mb-3">Record Payment</h2>
                <form method="post" action="/invoices/<?= $invId ?>/payments">
                    <?= Csrf::field() ?>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small">Amount (&euro;)</label>
                            <input type="text" name="amount" class="form-control form-control-sm" required value="<?= View::e((string) $invoice['balance_due']) ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Payment Date</label>
                            <input type="date" name="payment_date" class="form-control form-control-sm" required value="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Method</label>
                            <input type="text" name="method" class="form-control form-control-sm" value="bank_transfer">
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Reference</label>
                            <input type="text" name="transaction_ref" class="form-control form-control-sm">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary mt-3">Record Payment</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h6 mb-3">Cancel Invoice</h2>
                <form method="post" action="/invoices/<?= $invId ?>/cancel">
                    <?= Csrf::field() ?>
                    <input type="text" name="reason" class="form-control form-control-sm mb-2" placeholder="Cancellation reason" required>
                    <button type="submit" class="btn btn-sm btn-outline-danger">Cancel Invoice</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
