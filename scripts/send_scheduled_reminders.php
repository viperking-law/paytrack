<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden\n");
}

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\Database;
use App\Core\Logger;
use App\Helpers\Config;
use App\Helpers\Env;
use App\Models\InvoiceRepository;
use App\Models\ReminderRepository;
use App\Services\AuditService;
use App\Services\EmailService;
use App\Services\EntitlementService;
use App\Services\ReminderService;

$basePath = dirname(__DIR__);
Env::load($basePath);
Config::init($basePath . '/config');

$pdo = Database::connection();
$logger = new Logger($basePath . '/storage/logs');

$service = new ReminderService(
    $pdo,
    new EntitlementService($pdo),
    new InvoiceRepository($pdo),
    new ReminderRepository($pdo),
    new EmailService($logger),
    new AuditService($pdo)
);

$result = $service->processScheduledReminders();
echo sprintf(
    "Scheduled reminders processed: sent=%d, skipped_entitlement=%d, skipped_duplicate=%d\n",
    $result['sent'],
    $result['skipped_entitlement'],
    $result['skipped_duplicate']
);
