<?php

use App\Helpers\View;

$flashes = $flashes ?? [];
foreach ($flashes as $flash):
    $type = View::e((string) ($flash['type'] ?? 'info'));
    $msg = View::e((string) ($flash['message'] ?? ''));
?>
<div class="alert alert-<?= $type ?> alert-dismissible fade show" role="alert">
    <?= $msg ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endforeach; ?>
