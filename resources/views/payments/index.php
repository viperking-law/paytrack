<?php

use App\Helpers\View;
?>
<h1 class="h4 mb-3">Payments</h1>
<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Date</th>
                <th>Invoice</th>
                <th>Customer</th>
                <th>Method</th>
                <th>Reference</th>
                <th>Status</th>
                <th class="text-end">Amount</th>
            </tr>
            </thead>
            <tbody>
            <?php if (empty($payments)): ?>
                <tr><td colspan="7" class="text-muted text-center py-4">No payments recorded yet.</td></tr>
            <?php else: ?>
                <?php foreach ($payments as $p): ?>
                    <tr>
                        <td><?= View::e((string) $p['payment_date']) ?></td>
                        <td><a href="/invoices/<?= (int) $p['invoice_id'] ?>"><?= View::e((string) $p['invoice_number']) ?></a></td>
                        <td><?= View::e((string) $p['customer_name']) ?></td>
                        <td><?= View::e((string) $p['method']) ?></td>
                        <td><?= View::e((string) ($p['transaction_ref'] ?? '-')) ?></td>
                        <td><span class="badge <?= $p['status'] === 'recorded' ? 'bg-success' : 'bg-secondary' ?>"><?= View::e((string) $p['status']) ?></span></td>
                        <td class="text-end">&euro;<?= View::e((string) $p['amount']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
