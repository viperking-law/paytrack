<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

final class EntitlementService
{
    public const STATE_NONE = 'none';
    public const STATE_PENDING = 'pending';
    public const STATE_ACTIVE = 'active';
    public const STATE_ACTIVE_CANCELLING = 'active_cancelling';
    public const STATE_EXPIRED = 'expired';
    public const STATE_SUSPENDED = 'suspended';
    public const STATE_ACCOUNT_SUSPENDED = 'account_suspended';

    /** Features still permitted when a subscription is expired (never when suspended). */
    private const EXPIRED_ALLOWED_FEATURES = [
        'dashboard.view',
        'invoices.view',
        'invoices.pdf.download_existing',
        'customers.view',
        'customers.edit',
        'payments.view',
        'payments.record',
        'payments.void',
        'payments.edit_notes',
        'reminders.history.view',
        'reports.view_existing',
    ];

    /** Features permitted when subscription is suspended (strictly read-only). */
    private const SUSPENDED_ALLOWED_FEATURES = [
        'dashboard.view',
        'invoices.view',
        'customers.view',
        'payments.view',
        'reminders.history.view',
    ];

    public function __construct(private readonly ?PDO $pdo = null)
    {
    }

    /**
     * Compute effective subscription state from UTC timestamps, stored status, and business account status.
     *
     * @param array{status: string, starts_at: string, ends_at: string}|null $subscription
     */
    public function evaluateState(?array $subscription, string $accountStatus, ?DateTimeImmutable $nowUtc = null): string
    {
        if ($accountStatus === 'suspended') {
            return self::STATE_ACCOUNT_SUSPENDED;
        }

        if ($subscription === null) {
            return self::STATE_NONE;
        }

        if ($subscription['status'] === self::STATE_SUSPENDED) {
            return self::STATE_SUSPENDED;
        }

        $utc = new DateTimeZone('UTC');
        $now = ($nowUtc ?? new DateTimeImmutable('now', $utc))->setTimezone($utc);
        $startsAt = new DateTimeImmutable($subscription['starts_at'], $utc);
        $endsAt = new DateTimeImmutable($subscription['ends_at'], $utc);

        if ($now < $startsAt) {
            return self::STATE_PENDING;
        }

        if ($now >= $endsAt) {
            return self::STATE_EXPIRED;
        }

        if ($subscription['status'] === self::STATE_ACTIVE_CANCELLING) {
            return self::STATE_ACTIVE_CANCELLING;
        }

        return self::STATE_ACTIVE;
    }

    /**
     * Determine whether a feature is allowed for a given effective state and plan features list.
     * Never falls back to Starter on expiry.
     *
     * @param list<string> $planFeatures
     */
    public function isFeatureAllowed(string $effectiveState, array $planFeatures, string $feature): bool
    {
        return match ($effectiveState) {
            self::STATE_ACCOUNT_SUSPENDED => false,
            self::STATE_SUSPENDED => in_array($feature, self::SUSPENDED_ALLOWED_FEATURES, true),
            self::STATE_EXPIRED, self::STATE_NONE, self::STATE_PENDING => in_array($feature, self::EXPIRED_ALLOWED_FEATURES, true),
            self::STATE_ACTIVE, self::STATE_ACTIVE_CANCELLING => in_array($feature, $planFeatures, true)
                || in_array($feature, self::EXPIRED_ALLOWED_FEATURES, true),
            default => false,
        };
    }

    /**
     * Authoritative entitlement check backed by the database.
     */
    public function require(int $businessId, string $feature, ?DateTimeImmutable $nowUtc = null): void
    {
        if ($this->pdo === null) {
            throw new RuntimeException('PDO connection is required for database-backed entitlement checks.');
        }

        $bizStmt = $this->pdo->prepare('SELECT account_status FROM businesses WHERE id = :id LIMIT 1');
        $bizStmt->execute(['id' => $businessId]);
        $business = $bizStmt->fetch();

        if (!$business) {
            throw new RuntimeException('Business not found.');
        }

        $subStmt = $this->pdo->prepare(
            'SELECT s.status, s.starts_at, s.ends_at, p.code AS plan_code, p.features_json, p.active_invoice_limit
             FROM subscriptions s
             INNER JOIN plans p ON p.id = s.plan_id
             WHERE s.business_id = :business_id
             ORDER BY s.id DESC
             LIMIT 1'
        );
        $subStmt->execute(['business_id' => $businessId]);
        $sub = $subStmt->fetch();

        $state = $this->evaluateState($sub ?: null, (string) $business['account_status'], $nowUtc);
        $features = [];
        if ($sub && !empty($sub['features_json'])) {
            $decoded = json_decode((string) $sub['features_json'], true);
            if (is_array($decoded)) {
                $features = array_values(array_map('strval', $decoded));
            }
        }

        if (!$this->isFeatureAllowed($state, $features, $feature)) {
            throw new RuntimeException("Action '{$feature}' is not permitted in subscription state '{$state}'.");
        }
    }
}
