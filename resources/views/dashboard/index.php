<?php

use App\Helpers\View;

$isVerified = $isVerified ?? false;
require __DIR__ . '/../partials/subscription_banner.php';
?>

<?php if (!$isVerified): ?>
<div class="alert alert-warning d-flex justify-content-between align-items-center">
    <div>
        <strong>Email not verified.</strong> Core financial operations are disabled until you verify your email address.
    </div>
    <a href="/verify-email" class="btn btn-sm btn-warning">Verify email</a>
</div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <h2 class="h5 card-title">Business Overview</h2>
                <p class="mb-1"><strong>Name:</strong> <?= View::e((string) ($business['name'] ?? '')) ?></p>
                <p class="mb-1"><strong>Jurisdiction:</strong> <?= View::e((string) ($business['country_code'] ?? 'NL')) ?></p>
                <p class="mb-3"><strong>Timezone:</strong> <?= View::e((string) ($business['timezone'] ?? 'Europe/Amsterdam')) ?></p>
                <div class="d-flex gap-2">
                    <a href="/settings/business" class="btn btn-outline-primary btn-sm">Business settings</a>
                    <a href="/settings/vat" class="btn btn-outline-primary btn-sm">VAT profile</a>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <h2 class="h5 card-title">Subscription</h2>
                <p class="mb-1"><strong>Plan:</strong> <?= View::e((string) ($subscription['plan_name'] ?? 'None assigned')) ?></p>
                <p class="mb-3"><strong>Status:</strong> <span class="badge bg-secondary"><?= View::e((string) ($subscriptionState ?? 'none')) ?></span></p>
                <a href="/subscription" class="btn btn-outline-primary btn-sm">Manage subscription</a>
            </div>
        </div>
    </div>
</div>
