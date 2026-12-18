<?php

use App\Helpers\Csrf;
use App\Helpers\View;
?>
<h1 class="h4 mb-4">Payment Reminders</h1>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5 mb-3">Scheduled Reminder Rules (Professional &amp; Business)</h2>
                <form method="post" action="/reminders/schedule">
                    <?= Csrf::field() ?>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small">Stage Key</label>
                            <input type="text" name="stage_key" class="form-control form-control-sm" placeholder="e.g. overdue_7d" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Days After Due Date</label>
                            <input type="number" name="days_after_due" class="form-control form-control-sm" min="0" value="7" required>
                        </div>
                    </div>
                    <div class="form-check mb-3">
                        <input type="checkbox" class="form-check-input" name="is_active" value="1" id="schedActive" checked>
                        <label class="form-check-label small" for="schedActive">Active</label>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary">Save Schedule</button>
                </form>
                <?php if (!empty($schedules)): ?>
                    <ul class="list-group list-group-flush mt-3">
                        <?php foreach ($schedules as $s): ?>
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span><code><?= View::e((string) $s['stage_key']) ?></code> (+<?= (int) $s['days_after_due'] ?> days)</span>
                                <span class="badge <?= (int) $s['is_active'] === 1 ? 'bg-success' : 'bg-secondary' ?>"><?= (int) $s['is_active'] === 1 ? 'Active' : 'Inactive' ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5 mb-3">Custom Reminder Templates (Business)</h2>
                <form method="post" action="/reminders/template">
                    <?= Csrf::field() ?>
                    <div class="mb-2">
                        <label class="form-label small">Stage Key</label>
                        <input type="text" name="stage_key" class="form-control form-control-sm" placeholder="overdue_7d" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Subject</label>
                        <input type="text" name="subject_template" class="form-control form-control-sm" placeholder="Reminder: Invoice {invoice_number}" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Body</label>
                        <textarea name="body_template" class="form-control form-control-sm" rows="3" required></textarea>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary">Save Template</button>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <h2 class="h5 mb-3">Reminder History</h2>
        <?php if (empty($history)): ?>
            <p class="text-muted mb-0">No reminders sent yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Invoice</th><th>Stage</th><th>Type</th><th>Recipient</th><th>Status</th><th>Sent (UTC)</th></tr></thead>
                    <tbody>
                    <?php foreach ($history as $h): ?>
                        <tr>
                            <td><a href="/invoices/<?= (int) $h['invoice_id'] ?>"><?= View::e((string) $h['invoice_number']) ?></a></td>
                            <td><code><?= View::e((string) $h['stage_key']) ?></code></td>
                            <td><?= View::e((string) $h['trigger_type']) ?></td>
                            <td><?= View::e((string) $h['recipient_email']) ?></td>
                            <td><span class="badge bg-secondary"><?= View::e((string) $h['status']) ?></span></td>
                            <td><?= View::e((string) ($h['sent_at'] ?? '-')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
