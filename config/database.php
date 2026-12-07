<?php

declare(strict_types=1);

use App\Helpers\Env;

return [
    'driver' => 'mysql',
    'host' => Env::get('DB_HOST', '127.0.0.1'),
    'port' => (int) Env::get('DB_PORT', '3306'),
    'database' => Env::get('DB_DATABASE', 'paytrack'),
    'test_database' => Env::get('TEST_DB_DATABASE', 'paytrack_test'),
    'username' => Env::get('DB_USERNAME', 'paytrack'),
    'password' => Env::get('DB_PASSWORD', ''),
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
];
