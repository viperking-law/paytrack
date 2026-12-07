<?php

use App\Helpers\Csrf;
?>
<div class="card shadow-sm">
    <div class="card-body p-4">
        <h2 class="h5 mb-3">Create your PayTrack account</h2>
        <form method="post" action="/register">
            <?= Csrf::field() ?>
            <div class="mb-3">
                <label for="name" class="form-label">Full name</label>
                <input type="text" class="form-control" id="name" name="name" required maxlength="120">
            </div>
            <div class="mb-3">
                <label for="business_name" class="form-label">Business name</label>
                <input type="text" class="form-control" id="business_name" name="business_name" required maxlength="160">
            </div>
            <div class="mb-3">
                <label for="email" class="form-label">Email address</label>
                <input type="email" class="form-control" id="email" name="email" required maxlength="255">
            </div>
            <div class="mb-3">
                <label for="password" class="form-label">Password (minimum 12 characters)</label>
                <input type="password" class="form-control" id="password" name="password" required minlength="12">
            </div>
            <button type="submit" class="btn btn-primary w-100">Register</button>
        </form>
        <div class="mt-3 text-center small">
            Already have an account? <a href="/login">Sign in</a>
        </div>
    </div>
</div>
