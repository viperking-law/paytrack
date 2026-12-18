<?php

use App\Helpers\View;
use App\Services\InvoiceService;
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0">Invoices</h1>
    <a href="/invoices/new" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1"></i>New Draft Invoice</a>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Number</th>
                <th>Customer</th>
                <th>Supply Date</th>
                <th>Due Date</th>
                <th>Status</th>
                <th class="text-end">Total</th>
                <th class="text-end">Balance Due</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php if (empty($invoices)): ?>
                <tr><td colspan="8" class="text-muted text-center py-4">No invoices yet.</td></tr>
            <?php else: ?>
                <?php foreach ($invoices as $inv): ?>
                    <?php $overdue = InvoiceService::isOverdue($inv, (string) ($timezone ?? 'Europe/Amsterdam')); ?>
                    <tr>
                        <td><?= View::e((string) ($inv['invoice_number'] ?: 'Draft #' . $inv['id'])) ?></td>
                        <td><?= View::e((string) $inv['customer_name']) ?></td>
                        <td><?= View::e((string) $inv['supply_date']) ?></td>
                        <td><?= View::e((string) ($inv['due_date'] ?? '-')) ?></td>
                        <td>
                            <span class="badge bg-secondary"><?= View::e((string) $inv['status']) ?></span>
                            <?php if ($overdue): ?><span class="badge bg-danger">overdue</span><?php endif; ?>
                        </td>
                        <td class="text-end">&euro;<?= View::e((string) $inv['total']) ?></td>
                        <td class="text-end">&euro;<?= View::e((string) $inv['balance_due']) ?></td>
                        <td class="text-end"><a href="/invoices/<?= (int) $inv['id'] ?>" class="btn btn-sm btn-outline-primary">View</a></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
