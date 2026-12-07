<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\Database;
use App\Helpers\Config;
use App\Helpers\Env;

$basePath = dirname(__DIR__);
Env::load($basePath);
Config::init($basePath . '/config');

$targetDb = in_array('--test', $argv, true)
    ? (string) Config::get('database.test_database', 'paytrack_test')
    : null;

if ($targetDb !== null) {
    if (Config::get('app.env') === 'production') {
        fwrite(STDERR, "Refusing to run test migrations in production.\n");
        exit(1);
    }
    if (!str_ends_with($targetDb, '_test')) {
        fwrite(STDERR, "Test database name must end with _test. Got: {$targetDb}\n");
        exit(1);
    }
}

$pdo = Database::connection($targetDb);

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS schema_migrations (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        migration VARCHAR(255) NOT NULL,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_schema_migrations_name (migration)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$applied = $pdo->query('SELECT migration FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
$appliedSet = array_flip($applied);

$files = glob($basePath . '/database/migrations/*.sql') ?: [];
sort($files);

foreach ($files as $file) {
    $name = basename($file);
    if (isset($appliedSet[$name])) {
        echo "Skipping already applied: {$name}\n";
        continue;
    }

    $sql = file_get_contents($file);
    if ($sql === false) {
        fwrite(STDERR, "Failed to read migration: {$name}\n");
        exit(1);
    }

    echo "Applying {$name}...\n";
    $pdo->exec($sql);

    $stmt = $pdo->prepare('INSERT INTO schema_migrations (migration) VALUES (:migration)');
    $stmt->execute(['migration' => $name]);
}

echo "Migrations complete.\n";
