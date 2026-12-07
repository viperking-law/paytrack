<?php

use App\Helpers\Csrf;
use App\Helpers\View;
?>
<div class="row g-4">
    <div class="col-lg-6">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5 mb-3">Add VAT Profile</h2>
                <form method="post" action="/settings/vat">
                    <?= Csrf::field() ?>
                    <div class="mb-3">
                        <label for="profile_type" class="form-label">Profile type</label>
                        <select class="form-select" id="profile_type" name="profile_type" required>
                            <option value="standard">Standard (21%, 9%, 0% — requires VAT number)</option>
                            <option value="kor">KOR — Small Business Scheme (0% exempt)</option>
                            <option value="exempt">Exempt (General VAT exemption)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="vat_number" class="form-label">VAT number (required for Standard)</label>
                        <input type="text" class="form-control" id="vat_number" name="vat_number" placeholder="NL123456789B01">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label for="effective_from" class="form-label">Effective from</label>
                            <input type="date" class="form-control" id="effective_from" name="effective_from" required>
                        </div>
                        <div class="col-6">
                            <label for="effective_to" class="form-label">Effective to (optional)</label>
                            <input type="date" class="form-control" id="effective_to" name="effective_to">
                        </div>
                    </div>
                    <div class="mb-3 form-check">
                        <input type="checkbox" class="form-check-input" id="kor_confirmed" name="kor_confirmed" value="1">
                        <label class="form-check-label small" for="kor_confirmed">
                            <?= View::e((string) ($korStatement ?? '')) ?>
                        </label>
                    </div>
                    <div class="mb-3">
                        <label for="exempt_statement" class="form-label">Exempt statement (for Exempt profile)</label>
                        <textarea class="form-control" id="exempt_statement" name="exempt_statement" rows="2"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Add VAT profile</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5 mb-3">Configured VAT Profiles</h2>
                <?php if (empty($profiles)): ?>
                    <p class="text-muted mb-0">No VAT profiles configured yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead>
                            <tr>
                                <th>Type</th>
                                <th>Effective</th>
                                <th>VAT # / KOR</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($profiles as $p): ?>
                                <tr>
                                    <td><span class="badge bg-primary"><?= View::e((string) $p['profile_type']) ?></span></td>
                                    <td><?= View::e((string) $p['effective_from']) ?> &rarr; <?= View::e((string) ($p['effective_to'] ?? 'Ongoing')) ?></td>
                                    <td>
                                        <?php if ($p['profile_type'] === 'kor'): ?>
                                            KOR confirmed (<?= View::e((string) $p['kor_confirmation_version']) ?>)
                                        <?php else: ?>
                                            <?= View::e((string) ($p['vat_number'] ?? '-')) ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
