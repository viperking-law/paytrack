<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden\n");
}

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\Database;
use App\Helpers\Config;
use App\Helpers\Env;

$basePath = dirname(__DIR__);
Env::load($basePath);
Config::init($basePath . '/config');

$pdo = Database::connection();

$stmt = $pdo->prepare(
    "UPDATE subscriptions
     SET status = 'expired'
     WHERE status IN ('active', 'active_cancelling', 'pending')
       AND ends_at <= UTC_TIMESTAMP()"
);
$stmt->execute();

echo "Expired subscriptions synced: " . $stmt->rowCount() . "\n";
