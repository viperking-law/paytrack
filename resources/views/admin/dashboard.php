<?php

use App\Helpers\View;
?>
<h1 class="h4 mb-4">Platform Administration</h1>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card shadow-sm"><div class="card-body">
            <div class="text-muted small">Total Businesses</div>
            <div class="fs-3 fw-bold"><?= (int) ($stats['total_businesses'] ?? 0) ?></div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm"><div class="card-body">
            <div class="text-muted small">Active Subscriptions</div>
            <div class="fs-3 fw-bold"><?= (int) ($stats['active_subscriptions'] ?? 0) ?></div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm"><div class="card-body">
            <div class="text-muted small">Pending Renewals</div>
            <div class="fs-3 fw-bold"><?= (int) ($stats['pending_renewals'] ?? 0) ?></div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm"><div class="card-body">
            <div class="text-muted small">Suspended Accounts</div>
            <div class="fs-3 fw-bold"><?= (int) ($stats['suspended_accounts'] ?? 0) ?></div>
        </div></div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <h2 class="h5 mb-3">Pending Renewal Requests</h2>
        <?php if (empty($pendingRenewals)): ?>
            <p class="text-muted mb-0">No pending renewal requests.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr><th>Business</th><th>Requested Plan</th><th>Requester</th><th>Message</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($pendingRenewals as $req): ?>
                        <tr>
                            <td><?= View::e((string) $req['business_name']) ?></td>
                            <td><?= View::e((string) $req['requested_plan_name']) ?></td>
                            <td><?= View::e((string) $req['requested_by_email']) ?></td>
                            <td><?= View::e((string) ($req['message'] ?? '')) ?></td>
                            <td><a href="/admin/businesses/<?= (int) $req['business_id'] ?>" class="btn btn-sm btn-outline-primary">Manage</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
