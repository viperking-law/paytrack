<?php

use App\Helpers\Csrf;
use App\Helpers\View;

$c = $customer ?? [];
?>
<div class="card shadow-sm">
    <div class="card-body">
        <h2 class="h5 mb-3"><?= empty($c) ? 'New Customer' : 'Edit Customer' ?></h2>
        <form method="post" action="<?= View::e((string) $action) ?>">
            <?= Csrf::field() ?>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Name</label>
                    <input type="text" class="form-control" name="name" required value="<?= View::e((string) ($c['name'] ?? '')) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Legal Name</label>
                    <input type="text" class="form-control" name="legal_name" value="<?= View::e((string) ($c['legal_name'] ?? '')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Email</label>
                    <input type="email" class="form-control" name="email" value="<?= View::e((string) ($c['email'] ?? '')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Phone</label>
                    <input type="text" class="form-control" name="phone" value="<?= View::e((string) ($c['phone'] ?? '')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">VAT Number</label>
                    <input type="text" class="form-control" name="vat_number" value="<?= View::e((string) ($c['vat_number'] ?? '')) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Address line 1</label>
                    <input type="text" class="form-control" name="address_line1" value="<?= View::e((string) ($c['address_line1'] ?? '')) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Postal code</label>
                    <input type="text" class="form-control" name="postal_code" value="<?= View::e((string) ($c['postal_code'] ?? '')) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">City</label>
                    <input type="text" class="form-control" name="city" value="<?= View::e((string) ($c['city'] ?? '')) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Notes</label>
                    <textarea class="form-control" name="notes" rows="2"><?= View::e((string) ($c['notes'] ?? '')) ?></textarea>
                </div>
            </div>
            <div class="mt-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Save Customer</button>
                <a href="/customers" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>
