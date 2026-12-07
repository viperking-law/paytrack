<?php

use App\Helpers\Csrf;

$isVerified = $isVerified ?? false;
?>
<div class="card shadow-sm">
    <div class="card-body p-4">
        <h2 class="h5 mb-3">Email verification</h2>
        <?php if ($isVerified): ?>
            <p class="text-success mb-3">Your email address is verified.</p>
            <a href="/dashboard" class="btn btn-primary">Go to Dashboard</a>
        <?php else: ?>
            <p class="text-muted">
                Please verify your email address before creating or issuing invoices, sending reminders, or uploading documents.
            </p>
            <form method="post" action="/verify-email/resend" class="mt-3">
                <?= Csrf::field() ?>
                <div class="mb-3">
                    <label for="email" class="form-label">Resend verification link</label>
                    <input type="email" class="form-control" id="email" name="email" required placeholder="you@example.com">
                </div>
                <button type="submit" class="btn btn-outline-primary">Resend verification email</button>
            </form>
        <?php endif; ?>
    </div>
</div>
