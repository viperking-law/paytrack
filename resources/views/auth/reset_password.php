<?php

use App\Helpers\Csrf;
use App\Helpers\View;
?>
<div class="card shadow-sm">
    <div class="card-body p-4">
        <h2 class="h5 mb-3">Reset password</h2>
        <form method="post" action="/reset-password">
            <?= Csrf::field() ?>
            <input type="hidden" name="token" value="<?= View::e((string) ($token ?? '')) ?>">
            <div class="mb-3">
                <label for="password" class="form-label">New password (minimum 12 characters)</label>
                <input type="password" class="form-control" id="password" name="password" required minlength="12">
            </div>
            <button type="submit" class="btn btn-primary w-100">Reset password</button>
        </form>
    </div>
</div>
