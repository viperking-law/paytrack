<?php

use App\Helpers\Csrf;
use App\Helpers\View;

$bizId = (int) $business['id'];
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0"><?= View::e((string) $business['name']) ?></h1>
    <a href="/admin/businesses" class="btn btn-sm btn-outline-secondary">Back to businesses</a>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h2 class="h5 mb-3">Business Profile</h2>
                <p class="mb-1"><strong>Legal Name:</strong> <?= View::e((string) ($business['legal_name'] ?? '-')) ?></p>
                <p class="mb-1"><strong>KvK:</strong> <?= View::e((string) ($business['kvk_number'] ?? '-')) ?> | <strong>VAT:</strong> <?= View::e((string) ($business['vat_number'] ?? '-')) ?></p>
                <p class="mb-3"><strong>Account Status:</strong> <span class="badge <?= $business['account_status'] === 'active' ? 'bg-success' : 'bg-danger' ?>"><?= View::e((string) $business['account_status']) ?></span></p>

                <?php if ($business['account_status'] === 'active'): ?>
                    <form method="post" action="/admin/businesses/<?= $bizId ?>/account-suspend" class="d-flex gap-2">
                        <?= Csrf::field() ?>
                        <input type="text" name="reason" class="form-control form-control-sm" placeholder="Suspension reason" required>
                        <button type="submit" class="btn btn-sm btn-danger">Suspend Account</button>
                    </form>
                <?php else: ?>
                    <form method="post" action="/admin/businesses/<?= $bizId ?>/account-reactivate">
                        <?= Csrf::field() ?>
                        <button type="submit" class="btn btn-sm btn-success">Reactivate Account</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5 mb-3">Assign / Change Plan</h2>
                <form method="post" action="/admin/businesses/<?= $bizId ?>/assign-plan">
                    <?= Csrf::field() ?>
                    <div class="mb-2">
                        <label class="form-label">Plan</label>
                        <select name="plan_id" class="form-select form-select-sm" required>
                            <?php foreach ($plans as $p): ?>
                                <option value="<?= (int) $p['id'] ?>"><?= View::e((string) $p['name']) ?> (€<?= View::e((string) $p['price_monthly_eur']) ?>/mo)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label">Starts (UTC date)</label>
                            <input type="date" name="starts_at" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Ends (UTC date)</label>
                            <input type="date" name="ends_at" class="form-control form-control-sm" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary">Assign Plan</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h2 class="h5 mb-3">Current Subscription</h2>
                <?php if (empty($subscription)): ?>
                    <p class="text-muted">No subscription assigned.</p>
                <?php else: ?>
                    <p class="mb-1"><strong>Plan:</strong> <?= View::e((string) $subscription['plan_name']) ?></p>
                    <p class="mb-1"><strong>Effective State:</strong> <span class="badge bg-secondary"><?= View::e((string) $effectiveState) ?></span></p>
                    <p class="mb-3"><strong>Term (UTC):</strong> <?= View::e((string) $subscription['starts_at']) ?> &rarr; <?= View::e((string) $subscription['ends_at']) ?></p>

                    <form method="post" action="/admin/businesses/<?= $bizId ?>/update-dates" class="row g-2 mb-3">
                        <?= Csrf::field() ?>
                        <div class="col-5"><input type="date" name="starts_at" class="form-control form-control-sm" required></div>
                        <div class="col-5"><input type="date" name="ends_at" class="form-control form-control-sm" required></div>
                        <div class="col-2"><button type="submit" class="btn btn-sm btn-outline-primary w-100">Save</button></div>
                    </form>

                    <?php if ($subscription['status'] !== 'suspended'): ?>
                        <form method="post" action="/admin/businesses/<?= $bizId ?>/subscription-suspend" class="d-flex gap-2">
                            <?= Csrf::field() ?>
                            <input type="text" name="reason" class="form-control form-control-sm" placeholder="Reason" required>
                            <button type="submit" class="btn btn-sm btn-outline-danger">Suspend Sub</button>
                        </form>
                    <?php else: ?>
                        <form method="post" action="/admin/businesses/<?= $bizId ?>/subscription-reactivate">
                            <?= Csrf::field() ?>
                            <button type="submit" class="btn btn-sm btn-outline-success">Reactivate Sub</button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5 mb-3">Recent Audit Logs</h2>
                <?php if (empty($auditLogs)): ?>
                    <p class="text-muted mb-0">No audit entries for this business.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Time (UTC)</th><th>Action</th><th>Actor</th></tr></thead>
                            <tbody>
                            <?php foreach ($auditLogs as $log): ?>
                                <tr>
                                    <td class="small"><?= View::e((string) $log['created_at']) ?></td>
                                    <td class="small"><code><?= View::e((string) $log['action']) ?></code></td>
                                    <td class="small"><?= View::e((string) ($log['actor_email'] ?? 'system')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
