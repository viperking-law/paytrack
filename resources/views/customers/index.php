<?php

use App\Helpers\View;
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0">Customers</h1>
    <div class="d-flex gap-2">
        <form method="get" action="/customers" class="d-flex gap-2">
            <input type="search" name="q" class="form-control form-control-sm" placeholder="Search customers..." value="<?= View::e((string) ($search ?? '')) ?>">
            <button type="submit" class="btn btn-sm btn-outline-secondary">Search</button>
        </form>
        <a href="/customers/new" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1"></i>New Customer</a>
    </div>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Name</th>
                <th>Email</th>
                <th>VAT #</th>
                <th>City</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php if (empty($customers)): ?>
                <tr><td colspan="5" class="text-muted text-center py-4">No customers yet.</td></tr>
            <?php else: ?>
                <?php foreach ($customers as $c): ?>
                    <tr>
                        <td><?= View::e((string) $c['name']) ?></td>
                        <td><?= View::e((string) ($c['email'] ?? '-')) ?></td>
                        <td><?= View::e((string) ($c['vat_number'] ?? '-')) ?></td>
                        <td><?= View::e((string) ($c['city'] ?? '-')) ?></td>
                        <td class="text-end"><a href="/customers/<?= (int) $c['id'] ?>/edit" class="btn btn-sm btn-outline-primary">Edit</a></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
