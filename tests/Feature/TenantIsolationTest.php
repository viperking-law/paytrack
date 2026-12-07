<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Logger;
use App\Helpers\RateLimiter;
use App\Models\BusinessRepository;
use App\Models\SubscriptionRepository;
use App\Models\UserRepository;
use App\Models\VatProfileRepository;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\EmailService;
use App\Services\SubscriptionService;
use App\Services\VatProfileService;
use Tests\Support\TestDatabase;
use Tests\Support\TestRunner;

final class TenantIsolationTest
{
    public function testTwoTenantsCannotAccessEachOthersData(): void
    {
        $pdo = TestDatabase::connection();
        TestDatabase::clean($pdo);

        $logger = new Logger(dirname(__DIR__, 2) . '/storage/logs');
        $auth = new AuthService(
            $pdo,
            new UserRepository($pdo),
            new BusinessRepository($pdo),
            new EmailService($logger, static function (): void {}),
            new RateLimiter($pdo),
            new AuditService($pdo)
        );

        $tenantA = $auth->register('Tenant A', 'a@example.com', 'Str0ng!Passphrase#2026', 'Alpha BV');
        $tenantB = $auth->register('Tenant B', 'b@example.com', 'Str0ng!Passphrase#2026', 'Beta BV');

        $bizRepo = new BusinessRepository($pdo);
        $vatRepo = new VatProfileRepository($pdo);
        $subRepo = new SubscriptionRepository($pdo);
        $audit = new AuditService($pdo);

        // Tenant A creates a VAT profile and a renewal request
        $vatService = new VatProfileService($pdo, $vatRepo, $audit);
        $vatService->createProfile($tenantA['business_id'], $tenantA['user_id'], 'user', [
            'profile_type' => 'kor',
            'effective_from' => '2026-01-01',
            'kor_confirmed' => true,
        ]);

        $plans = $subRepo->listAllPlans();
        $subService = new SubscriptionService($pdo, $subRepo, $audit);
        $subService->requestRenewal($tenantA['business_id'], $tenantA['user_id'], 'user', (int) $plans[0]['id'], 'Please activate Starter');

        // Verify Tenant A's data exists under Tenant A
        TestRunner::assertSame(1, count($vatRepo->listForBusiness($tenantA['business_id'])));
        TestRunner::assertSame(1, count($subRepo->listRenewalRequestsForBusiness($tenantA['business_id'])));

        // Verify Tenant B sees zero records from Tenant A
        TestRunner::assertSame(0, count($vatRepo->listForBusiness($tenantB['business_id'])));
        TestRunner::assertSame(0, count($subRepo->listRenewalRequestsForBusiness($tenantB['business_id'])));

        // Verify findFirstForUser scopes strictly to each user's own business
        $bizForA = $bizRepo->findFirstForUser($tenantA['user_id']);
        $bizForB = $bizRepo->findFirstForUser($tenantB['user_id']);
        TestRunner::assertSame($tenantA['business_id'], (int) $bizForA['id']);
        TestRunner::assertSame($tenantB['business_id'], (int) $bizForB['id']);

        // Verify Tenant B is not a member of Tenant A's business
        $memberCheck = $pdo->prepare(
            'SELECT COUNT(*) FROM business_members WHERE business_id = :biz AND user_id = :user'
        );
        $memberCheck->execute(['biz' => $tenantA['business_id'], 'user' => $tenantB['user_id']]);
        TestRunner::assertSame(0, (int) $memberCheck->fetchColumn());
    }
}
