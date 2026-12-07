<?php

declare(strict_types=1);

namespace App\Helpers;

final class Redactor
{
    private const SENSITIVE_KEYS = [
        'password',
        'password_hash',
        'password_confirmation',
        'current_password',
        'new_password',
        'token',
        'token_hash',
        'csrf_token',
        '_csrf',
        'secret',
        'api_key',
        'smtp_password',
        'mail_password',
        'db_password',
        'authorization',
        'cookie',
        'session_id',
        'iban_secret',
        'payment_credential',
    ];

    /**
     * Recursively redact sensitive keys before logging or auditing.
     *
     * @param array<mixed> $data
     * @return array<mixed>
     */
    public static function redact(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            $normalizedKey = is_string($key) ? strtolower($key) : '';
            if ($normalizedKey !== '' && self::isSensitiveKey($normalizedKey)) {
                $clean[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = self::redact($value);
                continue;
            }

            $clean[$key] = $value;
        }

        return $clean;
    }

    private static function isSensitiveKey(string $key): bool
    {
        foreach (self::SENSITIVE_KEYS as $sensitive) {
            if ($key === $sensitive || str_contains($key, $sensitive)) {
                return true;
            }
        }

        return false;
    }
}
