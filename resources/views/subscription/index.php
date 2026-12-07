<?php

use App\Helpers\Csrf;
use App\Helpers\View;
use App\Services\EntitlementService;

require __DIR__ . '/../partials/subscription_banner.php';
?>
<div class="row g-4">
    <div class="col-lg-6">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5 mb-3">Current Subscription</h2>
                <?php if (empty($subscription)): ?>
                    <p class="text-muted">No subscription has been assigned yet.</p>
                <?php else: ?>
                    <p class="mb-1"><strong>Plan:</strong> <?= View::e((string) $subscription['plan_name']) ?> (€<?= View::e((string) $subscription['price_monthly_eur']) ?>/month)</p>
                    <p class="mb-1"><strong>Effective state:</strong> <span class="badge bg-secondary"><?= View::e((string) $subscriptionState) ?></span></p>
                    <p class="mb-1"><strong>Starts (UTC):</strong> <?= View::e((string) $subscription['starts_at']) ?></p>
                    <p class="mb-3"><strong>Ends (UTC):</strong> <?= View::e((string) $subscription['ends_at']) ?></p>
                    <?php if ($subscriptionState === EntitlementService::STATE_ACTIVE): ?>
                        <form method="post" action="/subscription/cancel">
                            <?= Csrf::field() ?>
                            <button type="submit" class="btn btn-outline-danger btn-sm">Cancel at period end</button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6" id="request-renewal">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5 mb-3">Request Renewal or Plan Change</h2>
                <form method="post" action="/subscription/renewal-request">
                    <?= Csrf::field() ?>
                    <div class="mb-3">
                        <label for="requested_plan_id" class="form-label">Plan</label>
                        <select class="form-select" id="requested_plan_id" name="requested_plan_id" required>
                            <?php foreach ($plans as $plan): ?>
                                <option value="<?= (int) $plan['id'] ?>">
                                    <?= View::e((string) $plan['name']) ?> (€<?= View::e((string) $plan['price_monthly_eur']) ?>/mo)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="message" class="form-label">Notes for administrator (optional)</label>
                        <textarea class="form-control" id="message" name="message" rows="2"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Submit renewal request</button>
                </form>
            </div>
        </div>
    </div>
</div>
