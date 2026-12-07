<?php

use App\Helpers\Csrf;
use App\Helpers\View;
?>
<div class="card shadow-sm">
    <div class="card-body">
        <h2 class="h5 mb-3">Your Profile</h2>
        <form method="post" action="/settings/profile">
            <?= Csrf::field() ?>
            <div class="mb-3">
                <label class="form-label">Email</label>
                <input type="email" class="form-control" value="<?= View::e((string) ($user['email'] ?? '')) ?>" disabled>
            </div>
            <div class="mb-3">
                <label for="name" class="form-label">Full name</label>
                <input type="text" class="form-control" id="name" name="name" required maxlength="120" value="<?= View::e((string) ($user['name'] ?? '')) ?>">
            </div>
            <button type="submit" class="btn btn-primary">Save profile</button>
        </form>
    </div>
</div>
