<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\BootstrapChecks;
use InvalidArgumentException;

final class MoneyService
{
    public const WORKING_SCALE = 4;
    public const MONEY_SCALE = 2;

    public function __construct()
    {
        BootstrapChecks::requireBcMath();
    }

    public function assertDecimalString(mixed $value): string
    {
        if (is_float($value)) {
            throw new InvalidArgumentException('Floats are strictly forbidden for monetary values. Pass a decimal string.');
        }

        if (is_int($value)) {
            throw new InvalidArgumentException('Integers are not accepted; pass a decimal string.');
        }

        if (!is_string($value)) {
            throw new InvalidArgumentException('Monetary value must be a decimal string.');
        }

        $trimmed = trim($value);
        if (preg_match('/^[+-]?\d+(\.\d+)?$/', $trimmed) !== 1) {
            throw new InvalidArgumentException("Invalid decimal string: '{$value}'.");
        }

        return ltrim($trimmed, '+');
    }

    public function add(string $a, string $b, int $scale = self::WORKING_SCALE): string
    {
        return bcadd($this->assertDecimalString($a), $this->assertDecimalString($b), $scale);
    }

    public function sub(string $a, string $b, int $scale = self::WORKING_SCALE): string
    {
        return bcsub($this->assertDecimalString($a), $this->assertDecimalString($b), $scale);
    }

    public function mul(string $a, string $b, int $scale = self::WORKING_SCALE): string
    {
        return bcmul($this->assertDecimalString($a), $this->assertDecimalString($b), $scale);
    }

    public function div(string $a, string $b, int $scale = self::WORKING_SCALE): string
    {
        $left = $this->assertDecimalString($a);
        $right = $this->assertDecimalString($b);

        if ($this->isZero($right)) {
            throw new InvalidArgumentException('Division by zero.');
        }

        return bcdiv($left, $right, $scale);
    }

    public function compare(string $a, string $b, int $scale = self::WORKING_SCALE): int
    {
        return bccomp($this->assertDecimalString($a), $this->assertDecimalString($b), $scale);
    }

    public function isZero(string $value, int $scale = self::WORKING_SCALE): bool
    {
        return $this->compare($value, '0', $scale) === 0;
    }

    public function isNegative(string $value, int $scale = self::WORKING_SCALE): bool
    {
        return $this->compare($value, '0', $scale) < 0;
    }

    public function min(string $a, string $b, int $scale = self::WORKING_SCALE): string
    {
        $left = $this->assertDecimalString($a);
        $right = $this->assertDecimalString($b);
        return $this->compare($left, $right, $scale) <= 0 ? $left : $right;
    }

    public function max(string $a, string $b, int $scale = self::WORKING_SCALE): string
    {
        $left = $this->assertDecimalString($a);
        $right = $this->assertDecimalString($b);
        return $this->compare($left, $right, $scale) >= 0 ? $left : $right;
    }

    /**
     * Round half away from zero to the given scale.
     */
    public function round(string $value, int $scale = self::MONEY_SCALE): string
    {
        $normalized = $this->assertDecimalString($value);
        if ($scale < 0) {
            throw new InvalidArgumentException('Rounding scale must be non-negative.');
        }

        $negative = str_starts_with($normalized, '-');
        $abs = $negative ? substr($normalized, 1) : $normalized;

        $parts = explode('.', $abs, 2);
        $intPart = ltrim($parts[0], '0');
        if ($intPart === '') {
            $intPart = '0';
        }
        $fracPart = $parts[1] ?? '';

        if (strlen($fracPart) <= $scale) {
            $padded = $intPart . ($scale > 0 ? '.' . str_pad($fracPart, $scale, '0') : '');
            return ($negative && !$this->isZero($padded, $scale)) ? '-' . $padded : $padded;
        }

        $kept = substr($fracPart, 0, $scale);
        $nextDigit = (int) $fracPart[$scale];
        $base = $intPart . ($scale > 0 ? '.' . $kept : '');

        if ($nextDigit >= 5) {
            $increment = $scale === 0 ? '1' : '0.' . str_repeat('0', $scale - 1) . '1';
            $rounded = bcadd($base, $increment, $scale);
        } else {
            $rounded = bcadd($base, '0', $scale);
        }

        if ($negative && !$this->isZero($rounded, $scale)) {
            return '-' . $rounded;
        }

        return $rounded;
    }

    public function roundMoney(string $value): string
    {
        return $this->round($value, self::MONEY_SCALE);
    }

    /**
     * Display-only formatting (never feed formatted strings back into calculations).
     */
    public function format(string $value, string $currencySymbol = '€'): string
    {
        $rounded = $this->roundMoney($value);
        $negative = str_starts_with($rounded, '-');
        $abs = $negative ? substr($rounded, 1) : $rounded;
        [$intPart, $fracPart] = explode('.', $abs, 2);
        $formattedInt = number_format((float) $intPart, 0, '.', ',');

        // For very large numbers beyond float precision, fall back to regex grouping
        if (strlen($intPart) > 14) {
            $formattedInt = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $intPart);
        }

        return ($negative ? '-' : '') . $currencySymbol . $formattedInt . '.' . $fracPart;
    }
}
