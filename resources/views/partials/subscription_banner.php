<?php

use App\Helpers\View;
use App\Services\EntitlementService;

$state = $subscriptionState ?? EntitlementService::STATE_NONE;
$supportEmail = (string) ($supportEmail ?? 'support@paytrack.local');
?>
<?php if ($state === EntitlementService::STATE_EXPIRED || $state === EntitlementService::STATE_NONE): ?>
<div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2" role="alert">
    <div>
        <strong><?= $state === EntitlementService::STATE_EXPIRED ? 'Subscription expired.' : 'No active subscription.' ?></strong>
        Existing records remain viewable, but creating or issuing new invoices and automated reminders are disabled.
    </div>
    <div class="d-flex gap-2">
        <a href="mailto:<?= View::e($supportEmail) ?>" class="btn btn-sm btn-outline-dark">Contact administrator</a>
        <a href="/subscription" class="btn btn-sm btn-outline-dark">View subscription details</a>
        <a href="/subscription#request-renewal" class="btn btn-sm btn-dark">Request renewal</a>
    </div>
</div>
<?php elseif ($state === EntitlementService::STATE_PENDING): ?>
<div class="alert alert-info" role="alert">
    <strong>Subscription pending.</strong> Your plan will become active on its scheduled start date. Issuing invoices is disabled until then.
</div>
<?php elseif ($state === EntitlementService::STATE_ACTIVE_CANCELLING): ?>
<div class="alert alert-info" role="alert">
    <strong>Cancellation scheduled.</strong> Your subscription remains active until <?= View::e((string) ($subscription['ends_at'] ?? '')) ?> UTC.
</div>
<?php elseif ($state === EntitlementService::STATE_SUSPENDED): ?>
<div class="alert alert-danger" role="alert">
    <strong>Subscription suspended.</strong> Records are read-only. Please <a href="mailto:<?= View::e($supportEmail) ?>">contact administrator</a>.
</div>
<?php endif; ?>
