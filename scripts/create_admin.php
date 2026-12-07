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
use App\Helpers\Validator;
use App\Services\AuditService;

$basePath = dirname(__DIR__);
Env::load($basePath);
Config::init($basePath . '/config');

$options = getopt('', ['name:', 'email:', 'password:']);
$name = trim((string) ($options['name'] ?? ''));
$email = mb_strtolower(trim((string) ($options['email'] ?? '')), 'UTF-8');
$password = (string) ($options['password'] ?? '');

if ($name === '' || !Validator::email($email) || mb_strlen($password, 'UTF-8') < 12) {
    fwrite(STDERR, "Usage: php scripts/create_admin.php --name=\"Admin Name\" --email=\"admin@example.com\" --password=\"<min-12-chars>\"\n");
    exit(1);
}

$pdo = Database::connection();

$existing = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
$existing->execute(['email' => $email]);
if ($existing->fetch()) {
    fwrite(STDERR, "A user with email {$email} already exists.\n");
    exit(1);
}

$stmt = $pdo->prepare(
    'INSERT INTO users (name, email, password_hash, role, is_active, email_verified_at)
     VALUES (:name, :email, :password_hash, \'admin\', 1, UTC_TIMESTAMP())'
);
$stmt->execute([
    'name' => $name,
    'email' => $email,
    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
]);

$adminId = (int) $pdo->lastInsertId();
(new AuditService($pdo))->record(null, $adminId, 'admin', 'admin.created_cli', 'user', $adminId, null, ['email' => $email], 'cli', 'php-cli');

echo "Admin created successfully (ID: {$adminId}).\n";
