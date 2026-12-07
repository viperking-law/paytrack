<?php

declare(strict_types=1);

namespace App\Helpers;

final class Validator
{
    public static function email(string $value): bool
    {
        return filter_var(trim($value), FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function required(?string $value): bool
    {
        return $value !== null && trim($value) !== '';
    }

    public static function maxLength(string $value, int $max): bool
    {
        return mb_strlen($value, 'UTF-8') <= $max;
    }

    public static function minLength(string $value, int $min): bool
    {
        return mb_strlen($value, 'UTF-8') >= $min;
    }

    public static function isDecimalString(string $value): bool
    {
        return preg_match('/^-?\d+(\.\d+)?$/', trim($value)) === 1;
    }
}
