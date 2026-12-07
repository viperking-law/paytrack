<?php

use App\Helpers\Csrf;
use App\Helpers\View;
?>
<div class="card shadow-sm">
    <div class="card-body">
        <h2 class="h5 mb-3">Business Settings</h2>
        <form method="post" action="/settings/business">
            <?= Csrf::field() ?>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="name" class="form-label">Business name</label>
                    <input type="text" class="form-control" id="name" name="name" required value="<?= View::e((string) ($business['name'] ?? '')) ?>">
                </div>
                <div class="col-md-6">
                    <label for="legal_name" class="form-label">Legal name</label>
                    <input type="text" class="form-control" id="legal_name" name="legal_name" value="<?= View::e((string) ($business['legal_name'] ?? '')) ?>">
                </div>
                <div class="col-md-4">
                    <label for="kvk_number" class="form-label">KvK number</label>
                    <input type="text" class="form-control" id="kvk_number" name="kvk_number" value="<?= View::e((string) ($business['kvk_number'] ?? '')) ?>">
                </div>
                <div class="col-md-4">
                    <label for="vat_number" class="form-label">VAT (BTW) number</label>
                    <input type="text" class="form-control" id="vat_number" name="vat_number" value="<?= View::e((string) ($business['vat_number'] ?? '')) ?>">
                </div>
                <div class="col-md-4">
                    <label for="iban" class="form-label">IBAN</label>
                    <input type="text" class="form-control" id="iban" name="iban" value="<?= View::e((string) ($business['iban'] ?? '')) ?>">
                </div>
                <div class="col-md-6">
                    <label for="email" class="form-label">Business email</label>
                    <input type="email" class="form-control" id="email" name="email" value="<?= View::e((string) ($business['email'] ?? '')) ?>">
                </div>
                <div class="col-md-6">
                    <label for="phone" class="form-label">Phone</label>
                    <input type="text" class="form-control" id="phone" name="phone" value="<?= View::e((string) ($business['phone'] ?? '')) ?>">
                </div>
                <div class="col-md-6">
                    <label for="address_line1" class="form-label">Address line 1</label>
                    <input type="text" class="form-control" id="address_line1" name="address_line1" value="<?= View::e((string) ($business['address_line1'] ?? '')) ?>">
                </div>
                <div class="col-md-3">
                    <label for="postal_code" class="form-label">Postal code</label>
                    <input type="text" class="form-control" id="postal_code" name="postal_code" value="<?= View::e((string) ($business['postal_code'] ?? '')) ?>">
                </div>
                <div class="col-md-3">
                    <label for="city" class="form-label">City</label>
                    <input type="text" class="form-control" id="city" name="city" value="<?= View::e((string) ($business['city'] ?? '')) ?>">
                </div>
                <div class="col-md-4">
                    <label for="timezone" class="form-label">Timezone</label>
                    <input type="text" class="form-control" id="timezone" name="timezone" value="<?= View::e((string) ($business['timezone'] ?? 'Europe/Amsterdam')) ?>">
                </div>
                <div class="col-md-4">
                    <label for="invoice_prefix" class="form-label">Invoice prefix</label>
                    <input type="text" class="form-control" id="invoice_prefix" name="invoice_prefix" maxlength="16" value="<?= View::e((string) ($settings['invoice_prefix'] ?? 'INV')) ?>">
                </div>
                <div class="col-md-4">
                    <label for="default_payment_terms_days" class="form-label">Payment terms (days)</label>
                    <input type="number" class="form-control" id="default_payment_terms_days" name="default_payment_terms_days" min="0" max="365" value="<?= View::e((string) ($settings['default_payment_terms_days'] ?? '14')) ?>">
                </div>
                <div class="col-12">
                    <label for="default_footer_note" class="form-label">Default invoice footer note</label>
                    <textarea class="form-control" id="default_footer_note" name="default_footer_note" rows="2"><?= View::e((string) ($settings['default_footer_note'] ?? '')) ?></textarea>
                </div>
            </div>
            <button type="submit" class="btn btn-primary mt-3">Save business settings</button>
        </form>
    </div>
</div>
