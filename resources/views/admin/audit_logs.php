<?php

use App\Helpers\View;
?>
<h1 class="h4 mb-3">Platform Audit Logs</h1>
<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
            <tr>
                <th>Time (UTC)</th>
                <th>Business ID</th>
                <th>Actor</th>
                <th>Role</th>
                <th>Action</th>
                <th>Entity</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($auditLogs as $log): ?>
                <tr>
                    <td class="small"><?= View::e((string) $log['created_at']) ?></td>
                    <td><?= $log['business_id'] !== null ? (int) $log['business_id'] : '-' ?></td>
                    <td class="small"><?= View::e((string) ($log['actor_email'] ?? 'system')) ?></td>
                    <td><span class="badge bg-secondary"><?= View::e((string) ($log['actor_role'] ?? '-')) ?></span></td>
                    <td><code><?= View::e((string) $log['action']) ?></code></td>
                    <td class="small"><?= View::e((string) $log['entity_type']) ?> #<?= $log['entity_id'] !== null ? (int) $log['entity_id'] : '-' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
