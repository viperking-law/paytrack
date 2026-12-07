<?php

declare(strict_types=1);

namespace App\Helpers;

final class Config
{
    /** @var array<string, array<string, mixed>> */
    private static array $cache = [];
    private static string $configPath = '';

    public static function init(string $configPath): void
    {
        self::$configPath = rtrim($configPath, '/');
        self::$cache = [];
    }

    /**
     * Retrieve a config value using dot notation (e.g., "app.name", "plans.starter").
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $file = array_shift($segments);

        if ($file === null || $file === '') {
            return $default;
        }

        if (!isset(self::$cache[$file])) {
            $path = self::$configPath . '/' . $file . '.php';
            if (!is_file($path)) {
                return $default;
            }
            $loaded = require $path;
            self::$cache[$file] = is_array($loaded) ? $loaded : [];
        }

        $value = self::$cache[$file];
        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }
}
