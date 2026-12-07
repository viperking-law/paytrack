<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\EntitlementService;
use DateTimeImmutable;
use DateTimeZone;
use Tests\Support\TestRunner;

final class EntitlementServiceTest
{
    public function testExpiryBoundaryAndTimezoneMidnight(): void
    {
        $service = new EntitlementService();
        $sub = [
            'status' => 'active',
            'starts_at' => '2026-01-01 00:00:00',
            'ends_at' => '2026-02-01 00:00:00',
        ];

        // 2026-02-01 00:30:00 Europe/Amsterdam (+01:00) == 2026-01-31 23:30:00 UTC -> still active
        $amsBeforeUtcMidnight = new DateTimeImmutable('2026-02-01 00:30:00', new DateTimeZone('Europe/Amsterdam'));
        TestRunner::assertSame(
            EntitlementService::STATE_ACTIVE,
            $service->evaluateState($sub, 'active', $amsBeforeUtcMidnight)
        );

        // Exactly at ends_at in UTC -> expired
        $atEndsAt = new DateTimeImmutable('2026-02-01 00:00:00', new DateTimeZone('UTC'));
        TestRunner::assertSame(
            EntitlementService::STATE_EXPIRED,
            $service->evaluateState($sub, 'active', $atEndsAt)
        );
    }

    public function testCancelledWithinTermVsExpiredAndNoStarterFallback(): void
    {
        $service = new EntitlementService();
        $sub = [
            'status' => 'active_cancelling',
            'starts_at' => '2026-01-01 00:00:00',
            'ends_at' => '2026-02-01 00:00:00',
        ];

        $midTerm = new DateTimeImmutable('2026-01-15 12:00:00', new DateTimeZone('UTC'));
        $state = $service->evaluateState($sub, 'active', $midTerm);
        TestRunner::assertSame(EntitlementService::STATE_ACTIVE_CANCELLING, $state);
        TestRunner::assertTrue($service->isFeatureAllowed($state, ['invoices.issue', 'reports.view'], 'reports.view'));

        $afterTerm = new DateTimeImmutable('2026-02-01 00:00:01', new DateTimeZone('UTC'));
        $expiredState = $service->evaluateState($sub, 'active', $afterTerm);
        TestRunner::assertSame(EntitlementService::STATE_EXPIRED, $expiredState);
        // Never falls back to Starter: issuing is blocked, viewing & payments on existing invoices allowed
        TestRunner::assertFalse($service->isFeatureAllowed($expiredState, ['invoices.issue'], 'invoices.issue'));
        TestRunner::assertTrue($service->isFeatureAllowed($expiredState, [], 'payments.record'));
    }

    public function testSuspendedOverridesDatesAndAccountSuspendedBlocksAll(): void
    {
        $service = new EntitlementService();
        $sub = [
            'status' => 'suspended',
            'starts_at' => '2026-01-01 00:00:00',
            'ends_at' => '2026-12-31 23:59:59',
        ];

        $now = new DateTimeImmutable('2026-06-01 00:00:00', new DateTimeZone('UTC'));
        $subSuspended = $service->evaluateState($sub, 'active', $now);
        TestRunner::assertSame(EntitlementService::STATE_SUSPENDED, $subSuspended);
        TestRunner::assertFalse($service->isFeatureAllowed($subSuspended, ['payments.record'], 'payments.record'));
        TestRunner::assertTrue($service->isFeatureAllowed($subSuspended, [], 'invoices.view'));

        $acctSuspended = $service->evaluateState(['status' => 'active', 'starts_at' => '2026-01-01 00:00:00', 'ends_at' => '2026-12-31 23:59:59'], 'suspended', $now);
        TestRunner::assertSame(EntitlementService::STATE_ACCOUNT_SUSPENDED, $acctSuspended);
        TestRunner::assertFalse($service->isFeatureAllowed($acctSuspended, ['invoices.view'], 'invoices.view'));
    }
}
