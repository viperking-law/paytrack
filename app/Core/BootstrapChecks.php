<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class BootstrapChecks
{
    private const REQUIRED_EXTENSIONS = [
        'pdo',
        'pdo_mysql',
        'mbstring',
        'bcmath',
        'dom',
        'xml',
        'gd',
        'fileinfo',
        'openssl',
        'json',
        'session',
    ];

    public static function verifyRuntime(): void
    {
        if (version_compare(PHP_VERSION, '8.2.0', '<')) {
            throw new RuntimeException('PayTrack requires PHP 8.2.0 or newer. Current: ' . PHP_VERSION);
        }

        $missing = self::missingExtensions();
        if ($missing !== []) {
            throw new RuntimeException(
                'Missing required PHP extensions: ' . implode(', ', $missing)
            );
        }
    }

    public static function requireBcMath(): void
    {
        if (!extension_loaded('bcmath')) {
            throw new RuntimeException('The bcmath PHP extension is mandatory for financial operations.');
        }
    }

    /**
     * @return list<string>
     */
    public static function missingExtensions(): array
    {
        $missing = [];
        foreach (self::REQUIRED_EXTENSIONS as $ext) {
            if (!extension_loaded($ext)) {
                $missing[] = $ext;
            }
        }
        return $missing;
    }
}
