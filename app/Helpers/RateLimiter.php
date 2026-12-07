<?php

declare(strict_types=1);

namespace App\Helpers;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class RateLimiter
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Check if a key is currently locked out.
     */
    public function isLocked(string $key): bool
    {
        $stmt = $this->pdo->prepare('SELECT locked_until FROM rate_limits WHERE rate_key = :key LIMIT 1');
        $stmt->execute(['key' => $key]);
        $row = $stmt->fetch();

        if (!$row || empty($row['locked_until'])) {
            return false;
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $lockedUntil = new DateTimeImmutable((string) $row['locked_until'], new DateTimeZone('UTC'));

        return $lockedUntil > $now;
    }

    /**
     * Record an attempt within a sliding/fixed window. Locks the key if maxAttempts is reached.
     */
    public function hit(string $key, int $maxAttempts, int $windowSeconds, int $lockSeconds): bool
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $nowStr = $now->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare('SELECT id, attempts, window_started_at, locked_until FROM rate_limits WHERE rate_key = :key LIMIT 1');
        $stmt->execute(['key' => $key]);
        $row = $stmt->fetch();

        if (!$row) {
            $lockedUntil = $maxAttempts <= 1 ? $now->modify("+{$lockSeconds} seconds")->format('Y-m-d H:i:s') : null;
            $insert = $this->pdo->prepare(
                'INSERT INTO rate_limits (rate_key, attempts, window_started_at, locked_until) VALUES (:key, 1, :now, :locked)'
            );
            $insert->execute([
                'key' => $key,
                'now' => $nowStr,
                'locked' => $lockedUntil,
            ]);
            return $lockedUntil === null;
        }

        if (!empty($row['locked_until'])) {
            $lockedUntil = new DateTimeImmutable((string) $row['locked_until'], new DateTimeZone('UTC'));
            if ($lockedUntil > $now) {
                return false;
            }
        }

        $windowStart = new DateTimeImmutable((string) $row['window_started_at'], new DateTimeZone('UTC'));
        $windowExpired = $windowStart->modify("+{$windowSeconds} seconds") <= $now;

        $attempts = $windowExpired ? 1 : ((int) $row['attempts']) + 1;
        $newWindowStart = $windowExpired ? $nowStr : (string) $row['window_started_at'];
        $newLockedUntil = $attempts >= $maxAttempts
            ? $now->modify("+{$lockSeconds} seconds")->format('Y-m-d H:i:s')
            : null;

        $update = $this->pdo->prepare(
            'UPDATE rate_limits SET attempts = :attempts, window_started_at = :window_start, locked_until = :locked WHERE id = :id'
        );
        $update->execute([
            'attempts' => $attempts,
            'window_start' => $newWindowStart,
            'locked' => $newLockedUntil,
            'id' => $row['id'],
        ]);

        return $newLockedUntil === null;
    }

    public function clear(string $key): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM rate_limits WHERE rate_key = :key');
        $stmt->execute(['key' => $key]);
    }
}
