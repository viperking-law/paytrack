<?php

use App\Helpers\Csrf;
use App\Helpers\View;

$inv = $invoice ?? [];
$lineItems = !empty($items) ? $items : [[
    'description' => '',
    'quantity' => '1.000',
    'unit_price' => '0.0000',
    'discount_type' => '',
    'discount_value' => '',
    'vat_code' => 'NL_STANDARD_21',
]];
?>
<div class="card shadow-sm">
    <div class="card-body">
        <h2 class="h5 mb-3"><?= empty($inv) ? 'New Draft Invoice' : 'Edit Draft #' . (int) $inv['id'] ?></h2>
        <form method="post" action="<?= View::e((string) $action) ?>">
            <?= Csrf::field() ?>
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label">Customer</label>
                    <select class="form-select" name="customer_id" required>
                        <option value="">Select customer...</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= ((int) ($inv['customer_id'] ?? 0) === (int) $c['id']) ? 'selected' : '' ?>>
                                <?= View::e((string) $c['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Supply Date</label>
                    <input type="date" class="form-control" name="supply_date" required value="<?= View::e((string) ($inv['supply_date'] ?? date('Y-m-d'))) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Due Date (optional)</label>
                    <input type="date" class="form-control" name="due_date" value="<?= View::e((string) ($inv['due_date'] ?? '')) ?>">
                </div>
            </div>

            <h3 class="h6">Line Items</h3>
            <div id="invoice-lines">
                <?php foreach ($lineItems as $item): ?>
                    <div class="row g-2 mb-2 align-items-end line-row">
                        <div class="col-md-4">
                            <label class="form-label small">Description</label>
                            <input type="text" class="form-control form-control-sm" name="item_description[]" required value="<?= View::e((string) ($item['description'] ?? '')) ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Qty</label>
                            <input type="text" class="form-control form-control-sm" name="item_quantity[]" required value="<?= View::e((string) ($item['quantity'] ?? '1')) ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Unit Price</label>
                            <input type="text" class="form-control form-control-sm" name="item_unit_price[]" required value="<?= View::e((string) ($item['unit_price'] ?? '0.00')) ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">VAT Treatment</label>
                            <select class="form-select form-select-sm" name="item_vat_code[]">
                                <?php foreach ($vatRates as $code => $vr): ?>
                                    <option value="<?= View::e($code) ?>" <?= (($item['vat_code'] ?? '') === $code) ? 'selected' : '' ?>>
                                        <?= View::e((string) $vr['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Discount</label>
                            <div class="input-group input-group-sm">
                                <select class="form-select" name="item_discount_type[]">
                                    <option value="">None</option>
                                    <option value="percent" <?= (($item['discount_type'] ?? '') === 'percent') ? 'selected' : '' ?>>%</option>
                                    <option value="fixed" <?= (($item['discount_type'] ?? '') === 'fixed') ? 'selected' : '' ?>>&euro;</option>
                                </select>
                                <input type="text" class="form-control" name="item_discount_value[]" value="<?= View::e((string) ($item['discount_value'] ?? '')) ?>">
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="mb-3 mt-3">
                <label class="form-label">Notes</label>
                <textarea class="form-control" name="notes" rows="2"><?= View::e((string) ($inv['notes'] ?? '')) ?></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Save Draft</button>
            <a href="/invoices" class="btn btn-outline-secondary">Cancel</a>
        </form>
    </div>
</div>
