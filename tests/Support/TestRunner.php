<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;
use Throwable;

final class TestRunner
{
    private int $passed = 0;
    private int $failed = 0;

    /**
     * @param list<object> $suites
     */
    public function run(array $suites): int
    {
        foreach ($suites as $suite) {
            $class = $suite::class;
            foreach (get_class_methods($suite) as $method) {
                if (!str_starts_with($method, 'test')) {
                    continue;
                }

                try {
                    $suite->$method();
                    $this->passed++;
                    echo "[PASS] {$class}::{$method}\n";
                } catch (Throwable $e) {
                    $this->failed++;
                    echo "[FAIL] {$class}::{$method}: {$e->getMessage()}\n";
                }
            }
        }

        echo "\nSummary: {$this->passed} passed, {$this->failed} failed.\n";
        return $this->failed === 0 ? 0 : 1;
    }

    public static function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            $prefix = $message !== '' ? $message . ' - ' : '';
            throw new RuntimeException(
                $prefix . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
            );
        }
    }

    public static function assertTrue(bool $condition, string $message = 'Expected true.'): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    public static function assertFalse(bool $condition, string $message = 'Expected false.'): void
    {
        if ($condition) {
            throw new RuntimeException($message);
        }
    }

    public static function assertThrows(string $exceptionClass, callable $fn, string $message = ''): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            if ($e instanceof $exceptionClass) {
                return;
            }
            throw new RuntimeException(
                ($message !== '' ? $message . ' - ' : '') . "Expected {$exceptionClass}, got " . $e::class
            );
        }

        throw new RuntimeException(($message !== '' ? $message . ' - ' : '') . "Expected {$exceptionClass} to be thrown.");
    }
}
