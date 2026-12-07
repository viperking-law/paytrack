<?php

declare(strict_types=1);

namespace App\Helpers;

final class Token
{
    /**
     * Generate a cryptographically secure random token (64 hex chars = 32 bytes).
     */
    public static function generate(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    /**
     * Hash a token with SHA-256 for database storage.
     */
    public static function hash(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    /**
     * Constant-time comparison between a plaintext token and stored SHA-256 hash.
     */
    public static function matches(string $plainToken, string $storedHash): bool
    {
        return hash_equals($storedHash, self::hash($plainToken));
    }
}
