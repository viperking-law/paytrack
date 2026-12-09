<?php

use App\Helpers\View;
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0">Businesses</h1>
    <form method="get" action="/admin/businesses" class="d-flex gap-2">
        <input type="search" name="q" class="form-control form-control-sm" placeholder="Search name, email, KvK, VAT..." value="<?= View::e((string) ($query ?? '')) ?>">
        <button type="submit" class="btn btn-sm btn-primary">Search</button>
    </form>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>ID</th>
                <th>Business</th>
                <th>Email</th>
                <th>Plan</th>
                <th>Sub Status</th>
                <th>Account</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($businesses as $b): ?>
                <tr>
                    <td><?= (int) $b['id'] ?></td>
                    <td><?= View::e((string) $b['name']) ?></td>
                    <td><?= View::e((string) ($b['email'] ?? '')) ?></td>
                    <td><?= View::e((string) ($b['plan_name'] ?? 'None')) ?></td>
                    <td><span class="badge bg-secondary"><?= View::e((string) ($b['subscription_status'] ?? 'none')) ?></span></td>
                    <td><span class="badge <?= $b['account_status'] === 'active' ? 'bg-success' : 'bg-danger' ?>"><?= View::e((string) $b['account_status']) ?></span></td>
                    <td><a href="/admin/businesses/<?= (int) $b['id'] ?>" class="btn btn-sm btn-outline-primary">View</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
