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
use Database\Seeders\DevelopmentSeeder;

$basePath = dirname(__DIR__);
Env::load($basePath);
Config::init($basePath . '/config');

$pdo = Database::connection();
(new DevelopmentSeeder($pdo))->run();

echo "Development seeding complete.\n";
