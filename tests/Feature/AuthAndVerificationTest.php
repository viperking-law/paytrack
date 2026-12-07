<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Logger;
use App\Helpers\RateLimiter;
use App\Helpers\Token;
use App\Models\BusinessRepository;
use App\Models\UserRepository;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\EmailService;
use InvalidArgumentException;
use RuntimeException;
use Tests\Support\TestDatabase;
use Tests\Support\TestRunner;

final class AuthAndVerificationTest
{
    /** @var list<array{to: string, subject: string, body: string, meta: array<string, mixed>}> */
    private array $sentEmails = [];

    private function makeAuthService(): AuthService
    {
        $this->sentEmails = [];
        $pdo = TestDatabase::connection();
        $logger = new Logger(dirname(__DIR__, 2) . '/storage/logs');
        $emailService = new EmailService($logger, function (string $to, string $name, string $subject, string $body, array $meta): void {
            $this->sentEmails[] = [
                'to' => $to,
                'subject' => $subject,
                'body' => $body,
                'meta' => $meta,
            ];
        });

        return new AuthService(
            $pdo,
            new UserRepository($pdo),
            new BusinessRepository($pdo),
            $emailService,
            new RateLimiter($pdo),
            new AuditService($pdo)
        );
    }

    public function testRegistrationValidationAndAtomicCreation(): void
    {
        $pdo = TestDatabase::connection();
        TestDatabase::clean($pdo);
        $auth = $this->makeAuthService();

        // Short password rejected
        TestRunner::assertThrows(
            InvalidArgumentException::class,
            static fn () => $auth->register('Alice', 'alice@example.com', 'short', 'Alice Studio')
        );

        // Password equal to email rejected
        TestRunner::assertThrows(
            InvalidArgumentException::class,
            static fn () => $auth->register('Alice', 'alice@example.com', 'alice@example.com', 'Alice Studio')
        );

        // Common password rejected
        TestRunner::assertThrows(
            InvalidArgumentException::class,
            static fn () => $auth->register('Alice', 'alice@example.com', 'password1234', 'Alice Studio')
        );

        // Valid registration creates user, business, owner member, settings, and sends verification email
        $res = $auth->register('Alice', 'alice@example.com', 'Str0ng!Passphrase#2026', 'Alice Studio');
        TestRunner::assertTrue($res['user_id'] > 0);
        TestRunner::assertTrue($res['business_id'] > 0);
        TestRunner::assertSame(1, count($this->sentEmails));

        $user = (new UserRepository($pdo))->findById($res['user_id']);
        TestRunner::assertSame('user', $user['role']);
        TestRunner::assertSame(null, $user['email_verified_at']);
    }

    public function testVerificationSingleUseAndResendInvalidatesOldTokens(): void
    {
        $pdo = TestDatabase::connection();
        TestDatabase::clean($pdo);
        $auth = $this->makeAuthService();

        $auth->register('Bob', 'bob@example.com', 'Str0ng!Passphrase#2026', 'Bob BV');
        $firstToken = (string) $this->sentEmails[0]['meta']['token'];

        // Clear short rate limit in DB to test resend invalidation immediately
        $pdo->exec('TRUNCATE TABLE rate_limits');
        $auth->resendVerification('bob@example.com');
        TestRunner::assertSame(2, count($this->sentEmails));
        $secondToken = (string) $this->sentEmails[1]['meta']['token'];

        // Resend within 60s is rate-limited
        TestRunner::assertThrows(
            RuntimeException::class,
            static fn () => $auth->resendVerification('bob@example.com')
        );

        // First token was invalidated by resend
        TestRunner::assertFalse($auth->verifyEmail($firstToken));

        // Second token succeeds once, then fails on replay
        TestRunner::assertTrue($auth->verifyEmail($secondToken));
        TestRunner::assertFalse($auth->verifyEmail($secondToken));

        $user = (new UserRepository($pdo))->findByEmail('bob@example.com');
        TestRunner::assertTrue($user['email_verified_at'] !== null);
    }

    public function testLoginLockoutAndPasswordResetInvalidatesSessions(): void
    {
        $pdo = TestDatabase::connection();
        TestDatabase::clean($pdo);
        $auth = $this->makeAuthService();

        $res = $auth->register('Carol', 'carol@example.com', 'Str0ng!Passphrase#2026', 'Carol Consulting');

        // 5 failed attempts lock standard user
        for ($i = 0; $i < 5; $i++) {
            TestRunner::assertThrows(
                RuntimeException::class,
                static fn () => $auth->login('carol@example.com', 'WrongPassword123!', '10.0.0.1')
            );
        }

        // 6th attempt even with right password is locked
        TestRunner::assertThrows(
            RuntimeException::class,
            static fn () => $auth->login('carol@example.com', 'Str0ng!Passphrase#2026', '10.0.0.1')
        );

        // Password reset unlocks and sets sessions_valid_after
        $auth->requestPasswordReset('carol@example.com');
        $resetToken = (string) $this->sentEmails[1]['meta']['token'];
        $auth->resetPassword($resetToken, 'N3w!Str0ngPassphrase#2026');

        $user = (new UserRepository($pdo))->findById($res['user_id']);
        TestRunner::assertTrue($user['sessions_valid_after'] !== null);

        // Reset token is single-use
        TestRunner::assertThrows(
            InvalidArgumentException::class,
            static fn () => $auth->resetPassword($resetToken, 'An0ther!Passphrase#2026')
        );

        // Login works with new password
        $pdo->exec('TRUNCATE TABLE rate_limits');
        $loginRes = $auth->login('carol@example.com', 'N3w!Str0ngPassphrase#2026', '10.0.0.2');
        TestRunner::assertSame($res['user_id'], (int) $loginRes['user']['id']);
    }

    public function testAdminLockoutAfterThreeFailures(): void
    {
        $pdo = TestDatabase::connection();
        TestDatabase::clean($pdo);
        $auth = $this->makeAuthService();

        $stmt = $pdo->prepare(
            'INSERT INTO users (name, email, password_hash, role, is_active, email_verified_at)
             VALUES (\'Admin\', \'admin@example.com\', :hash, \'admin\', 1, UTC_TIMESTAMP())'
        );
        $stmt->execute(['hash' => password_hash('Adm1n!Passphrase#2026', PASSWORD_DEFAULT)]);

        for ($i = 0; $i < 3; $i++) {
            TestRunner::assertThrows(
                RuntimeException::class,
                static fn () => $auth->login('admin@example.com', 'WrongPass!', '10.0.0.3')
            );
        }

        // Locked on 4th attempt even with valid password
        TestRunner::assertThrows(
            RuntimeException::class,
            static fn () => $auth->login('admin@example.com', 'Adm1n!Passphrase#2026', '10.0.0.3')
        );
    }
}
