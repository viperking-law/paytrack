<?php

use App\Helpers\Csrf;
?>
<div class="card shadow-sm">
    <div class="card-body p-4">
        <h2 class="h5 mb-3">Forgot password</h2>
        <form method="post" action="/forgot-password">
            <?= Csrf::field() ?>
            <div class="mb-3">
                <label for="email" class="form-label">Email address</label>
                <input type="email" class="form-control" id="email" name="email" required>
            </div>
            <button type="submit" class="btn btn-primary w-100">Send reset link</button>
        </form>
        <div class="mt-3 text-center small">
            <a href="/login">Back to sign in</a>
        </div>
    </div>
</div>
