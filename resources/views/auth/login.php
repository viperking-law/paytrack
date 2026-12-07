<?php

use App\Helpers\Csrf;
?>
<div class="card shadow-sm">
    <div class="card-body p-4">
        <h2 class="h5 mb-3">Sign in</h2>
        <form method="post" action="/login">
            <?= Csrf::field() ?>
            <div class="mb-3">
                <label for="email" class="form-label">Email address</label>
                <input type="email" class="form-control" id="email" name="email" required autocomplete="email">
            </div>
            <div class="mb-3">
                <label for="password" class="form-label">Password</label>
                <input type="password" class="form-control" id="password" name="password" required autocomplete="current-password">
            </div>
            <button type="submit" class="btn btn-primary w-100">Sign in</button>
        </form>
        <div class="d-flex justify-content-between mt-3 small">
            <a href="/forgot-password">Forgot password?</a>
            <a href="/register">Create account</a>
        </div>
    </div>
</div>
