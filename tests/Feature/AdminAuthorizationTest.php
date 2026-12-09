<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Logger;
use App\Helpers\RateLimiter;
use App\Models\AdminRepository;
use App\Models\BusinessRepository;
use App\Models\SubscriptionRepository;
use App\Models\UserRepository;
use App\Services\AdminService;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\EmailService;
use App\Services\EntitlementService;
use RuntimeException;
use Tests\Support\TestDatabase;
use Tests\Support\TestRunner;

final class AdminAuthorizationTest
{
    private function createAdminUser(\PDO $pdo, string $email): int
    {
        $stmt = $pdo->prepare(
            "INSERT INTO users (name, email, password_hash, role, is_active, email_verified_at)
             VALUES ('Platform Admin', :email, :hash, 'admin', 1, UTC_TIMESTAMP())"
        );
        $stmt->execute([
            'email' => $email,
            'hash' => password_hash('Adm1n!Passphrase#2026', PASSWORD_DEFAULT),
        ]);
        return (int) $pdo->lastInsertId();
    }

    public function testNormalUserDeniedAndAudited(): void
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
        $tenant = $auth->register('Normal User', 'user@example.com', 'Str0ng!Passphrase#2026', 'User BV');

        $adminService = new AdminService($pdo, new AuditService($pdo));
        $plans = (new SubscriptionRepository($pdo))->listAllPlans();

        TestRunner::assertThrows(
            RuntimeException::class,
            static fn () => $adminService->assignPlan(
                $tenant['user_id'],
                $tenant['business_id'],
                (int) $plans[0]['id'],
                '2026-01-01',
                '2026-12-31'
            )
        );

        $denials = (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'admin.access_denied'")->fetchColumn();
        TestRunner::assertTrue($denials >= 1, 'Admin access denial should be audited.');
    }

    public function testAdminPlanAssignmentSuspensionAndAudit(): void
    {
        $pdo = TestDatabase::connection();
        TestDatabase::clean($pdo);

        $adminId = $this->createAdminUser($pdo, 'admin@example.com');
        $logger = new Logger(dirname(__DIR__, 2) . '/storage/logs');
        $auth = new AuthService(
            $pdo,
            new UserRepository($pdo),
            new BusinessRepository($pdo),
            new EmailService($logger, static function (): void {}),
            new RateLimiter($pdo),
            new AuditService($pdo)
        );
        $tenant = $auth->register('Client', 'client@example.com', 'Str0ng!Passphrase#2026', 'Client Studio');

        $adminService = new AdminService($pdo, new AuditService($pdo));
        $adminRepo = new AdminRepository($pdo);
        $subRepo = new SubscriptionRepository($pdo);
        $plans = $subRepo->listAllPlans();

        $adminService->assignPlan(
            $adminId,
            $tenant['business_id'],
            (int) $plans[1]['id'], // Professional
            '2026-01-01',
            '2027-12-31',
            'Initial Professional assignment'
        );

        $found = $adminRepo->searchBusinesses('Client Studio');
        TestRunner::assertSame(1, count($found));
        TestRunner::assertSame('Professional', $found[0]['plan_name']);

        // Suspend and reactivate subscription
        $adminService->suspendSubscription($adminId, $tenant['business_id'], 'Non-payment');
        $entitlement = new EntitlementService($pdo);
        $sub = $subRepo->findLatestForBusiness($tenant['business_id']);
        TestRunner::assertSame(EntitlementService::STATE_SUSPENDED, $entitlement->evaluateState($sub, 'active'));

        $adminService->reactivateSubscription($adminId, $tenant['business_id']);
        $sub = $subRepo->findLatestForBusiness($tenant['business_id']);
        TestRunner::assertSame('active', $sub['status']);

        // Suspend and reactivate account
        $adminService->suspendAccount($adminId, $tenant['business_id'], 'Compliance review');
        $biz = $adminRepo->findBusinessProfile($tenant['business_id']);
        TestRunner::assertSame('suspended', $biz['account_status']);

        $adminService->reactivateAccount($adminId, $tenant['business_id']);
        $biz = $adminRepo->findBusinessProfile($tenant['business_id']);
        TestRunner::assertSame('active', $biz['account_status']);

        // Verify audit trail & subscription history recorded
        TestRunner::assertTrue(count($adminRepo->listSubscriptionHistory($tenant['business_id'])) >= 3);
        TestRunner::assertTrue(count($adminRepo->listAuditLogs($tenant['business_id'])) >= 5);
    }

    public function testLastAdminCannotBeDemotedAndDemotionTakesEffectImmediately(): void
    {
        $pdo = TestDatabase::connection();
        TestDatabase::clean($pdo);

        $admin1 = $this->createAdminUser($pdo, 'admin1@example.com');
        $adminService = new AdminService($pdo, new AuditService($pdo));

        // Only 1 admin -> cannot demote
        TestRunner::assertThrows(
            RuntimeException::class,
            static fn () => $adminService->setUserRole($admin1, $admin1, 'user')
        );

        // Add second admin, then demote second admin
        $admin2 = $this->createAdminUser($pdo, 'admin2@example.com');
        $adminService->setUserRole($admin1, $admin2, 'user');

        // Demoted admin is immediately denied
        TestRunner::assertThrows(
            RuntimeException::class,
            static fn () => $adminService->assertAdminActor($admin2)
        );
    }
}
