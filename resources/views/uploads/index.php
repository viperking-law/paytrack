<?php

use App\Helpers\Csrf;
use App\Helpers\View;
?>
<h1 class="h4 mb-3">Uploaded Documents (PDF, max 10 MB)</h1>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="post" action="/uploads" enctype="multipart/form-data" class="d-flex gap-2 align-items-center">
            <?= Csrf::field() ?>
            <input type="file" name="document" accept="application/pdf" class="form-control form-control-sm" required>
            <button type="submit" class="btn btn-sm btn-primary">Upload PDF</button>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Filename</th><th>Size</th><th>Uploaded (UTC)</th><th></th></tr></thead>
            <tbody>
            <?php if (empty($documents)): ?>
                <tr><td colspan="4" class="text-muted text-center py-4">No documents uploaded yet.</td></tr>
            <?php else: ?>
                <?php foreach ($documents as $d): ?>
                    <tr>
                        <td><?= View::e((string) $d['original_name']) ?></td>
                        <td><?= number_format(((int) $d['file_size']) / 1024, 1) ?> KB</td>
                        <td><?= View::e((string) $d['created_at']) ?></td>
                        <td class="text-end"><a href="/uploads/<?= (int) $d['id'] ?>" class="btn btn-sm btn-outline-primary">Download</a></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
