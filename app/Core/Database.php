<?php

declare(strict_types=1);

namespace App\Core;

use App\Helpers\Config;
use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private static ?PDO $connection = null;

    public static function connection(?string $databaseOverride = null): PDO
    {
        if (self::$connection !== null && $databaseOverride === null) {
            return self::$connection;
        }

        $host = (string) Config::get('database.host', '127.0.0.1');
        $port = (int) Config::get('database.port', 3306);
        $database = $databaseOverride ?? (string) Config::get('database.database', 'paytrack');
        $username = (string) Config::get('database.username', 'paytrack');
        $password = (string) Config::get('database.password', '');
        $charset = (string) Config::get('database.charset', 'utf8mb4');

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $database, $charset);

        try {
            $pdo = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+00:00'",
            ]);
        } catch (PDOException $e) {
            throw new RuntimeException('Database connection failed.', 0, $e);
        }

        if ($databaseOverride === null) {
            self::$connection = $pdo;
        }

        return $pdo;
    }

    public static function reset(): void
    {
        self::$connection = null;
    }
}
