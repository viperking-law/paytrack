<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\RateLimiter;
use App\Helpers\Token;
use App\Helpers\Validator;
use App\Models\BusinessRepository;
use App\Models\UserRepository;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

final class AuthService
{
    private const COMMON_PASSWORDS = [
        'password1234',
        '123456789012',
        'qwerty123456',
        'letmein12345',
        'admin1234567',
        'welcome12345',
        'paytrack1234',
        'password12345',
    ];

    public function __construct(
        private readonly PDO $pdo,
        private readonly UserRepository $users,
        private readonly BusinessRepository $businesses,
        private readonly EmailService $emailService,
        private readonly RateLimiter $rateLimiter,
        private readonly AuditService $audit
    ) {
    }

    /**
     * Register a new user, create their business + owner membership + settings in one transaction.
     *
     * @return array{user_id: int, business_id: int}
     */
    public function register(string $name, string $email, string $password, string $businessName): array
    {
        $name = trim($name);
        $emailNormalized = mb_strtolower(trim($email), 'UTF-8');
        $businessName = trim($businessName);

        if (!Validator::required($name) || !Validator::maxLength($name, 120)) {
            throw new InvalidArgumentException('Name is required and must be at most 120 characters.');
        }
        if (!Validator::email($emailNormalized) || !Validator::maxLength($emailNormalized, 255)) {
            throw new InvalidArgumentException('A valid email address is required.');
        }
        if (!Validator::required($businessName) || !Validator::maxLength($businessName, 160)) {
            throw new InvalidArgumentException('Business name is required and must be at most 160 characters.');
        }

        $this->validatePassword($password, $emailNormalized);

        if ($this->users->findByEmail($emailNormalized) !== null) {
            throw new InvalidArgumentException('An account with this email address already exists.');
        }

        $plainToken = Token::generate(32);
        $tokenHash = Token::hash($plainToken);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $expiresAt = $now->modify('+24 hours')->format('Y-m-d H:i:s');

        $this->pdo->beginTransaction();
        try {
            $userStmt = $this->pdo->prepare(
                'INSERT INTO users (name, email, password_hash, role, is_active, email_verified_at)
                 VALUES (:name, :email, :password_hash, \'user\', 1, NULL)'
            );
            $userStmt->execute([
                'name' => $name,
                'email' => $emailNormalized,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $userId = (int) $this->pdo->lastInsertId();

            $bizStmt = $this->pdo->prepare(
                'INSERT INTO businesses (name, email, country_code, timezone, currency, account_status)
                 VALUES (:name, :email, \'NL\', \'Europe/Amsterdam\', \'EUR\', \'active\')'
            );
            $bizStmt->execute([
                'name' => $businessName,
                'email' => $emailNormalized,
            ]);
            $businessId = (int) $this->pdo->lastInsertId();

            $memberStmt = $this->pdo->prepare(
                'INSERT INTO business_members (business_id, user_id, role, is_active)
                 VALUES (:business_id, :user_id, \'owner\', 1)'
            );
            $memberStmt->execute([
                'business_id' => $businessId,
                'user_id' => $userId,
            ]);

            $settingsStmt = $this->pdo->prepare(
                'INSERT INTO business_settings (business_id, invoice_prefix, default_payment_terms_days)
                 VALUES (:business_id, \'INV\', 14)'
            );
            $settingsStmt->execute(['business_id' => $businessId]);

            $tokenStmt = $this->pdo->prepare(
                'INSERT INTO email_verification_tokens (user_id, token_hash, expires_at)
                 VALUES (:user_id, :token_hash, :expires_at)'
            );
            $tokenStmt->execute([
                'user_id' => $userId,
                'token_hash' => $tokenHash,
                'expires_at' => $expiresAt,
            ]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        $this->emailService->sendVerificationEmail($emailNormalized, $name, $plainToken);

        return [
            'user_id' => $userId,
            'business_id' => $businessId,
        ];
    }

    public function verifyEmail(string $plainToken): bool
    {
        if (trim($plainToken) === '') {
            return false;
        }

        $tokenHash = Token::hash($plainToken);
        $nowStr = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT id, user_id, expires_at, used_at
                 FROM email_verification_tokens
                 WHERE token_hash = :hash
                 LIMIT 1
                 FOR UPDATE'
            );
            $stmt->execute(['hash' => $tokenHash]);
            $tokenRow = $stmt->fetch();

            if (!$tokenRow || $tokenRow['used_at'] !== null || (string) $tokenRow['expires_at'] <= $nowStr) {
                $this->pdo->rollBack();
                return false;
            }

            $markUsed = $this->pdo->prepare('UPDATE email_verification_tokens SET used_at = :now WHERE id = :id');
            $markUsed->execute(['now' => $nowStr, 'id' => $tokenRow['id']]);

            $verifyUser = $this->pdo->prepare(
                'UPDATE users SET email_verified_at = COALESCE(email_verified_at, :now) WHERE id = :user_id'
            );
            $verifyUser->execute(['now' => $nowStr, 'user_id' => $tokenRow['user_id']]);

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Resend verification email. Always returns silently with no enumeration;
     * enforces 1 per 60s and 5 per hour rate limits.
     */
    public function resendVerification(string $email): void
    {
        $emailNormalized = mb_strtolower(trim($email), 'UTF-8');
        if ($emailNormalized === '') {
            return;
        }

        $shortKey = 'resend_60s:' . hash('sha256', $emailNormalized);
        $hourKey = 'resend_1h:' . hash('sha256', $emailNormalized);

        if ($this->rateLimiter->isLocked($shortKey) || $this->rateLimiter->isLocked($hourKey)) {
            throw new RuntimeException('Too many verification resend requests. Please wait before trying again.');
        }

        $this->rateLimiter->hit($shortKey, 1, 60, 60);
        $this->rateLimiter->hit($hourKey, 5, 3600, 3600);

        $user = $this->users->findByEmail($emailNormalized);
        if ($user === null || $user['email_verified_at'] !== null) {
            return;
        }

        $plainToken = Token::generate(32);
        $tokenHash = Token::hash($plainToken);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $nowStr = $now->format('Y-m-d H:i:s');
        $expiresAt = $now->modify('+24 hours')->format('Y-m-d H:i:s');

        $this->pdo->beginTransaction();
        try {
            $invalidate = $this->pdo->prepare(
                'UPDATE email_verification_tokens SET used_at = :now WHERE user_id = :user_id AND used_at IS NULL'
            );
            $invalidate->execute(['now' => $nowStr, 'user_id' => $user['id']]);

            $insert = $this->pdo->prepare(
                'INSERT INTO email_verification_tokens (user_id, token_hash, expires_at)
                 VALUES (:user_id, :token_hash, :expires_at)'
            );
            $insert->execute([
                'user_id' => $user['id'],
                'token_hash' => $tokenHash,
                'expires_at' => $expiresAt,
            ]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        $this->emailService->sendVerificationEmail($emailNormalized, (string) $user['name'], $plainToken);
    }

    /**
     * Authenticate user with IP + email rate limiting and role-specific lockout thresholds.
     *
     * @return array<string, mixed>
     */
    public function login(string $email, string $password, string $ipAddress): array
    {
        $emailNormalized = mb_strtolower(trim($email), 'UTF-8');
        $ipKey = 'login_ip:' . $ipAddress;
        $emailKey = 'login_email:' . hash('sha256', $emailNormalized);

        if ($this->rateLimiter->isLocked($ipKey) || $this->rateLimiter->isLocked($emailKey)) {
            throw new RuntimeException('Too many failed login attempts. Please try again later.');
        }

        $user = $this->users->findByEmail($emailNormalized);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $nowStr = $now->format('Y-m-d H:i:s');

        if ($user !== null && !empty($user['locked_until'])) {
            $lockedUntil = new DateTimeImmutable((string) $user['locked_until'], new DateTimeZone('UTC'));
            if ($lockedUntil > $now) {
                throw new RuntimeException('Account temporarily locked due to failed login attempts. Please try again later.');
            }
        }

        if ($user === null || (int) $user['is_active'] !== 1 || !password_verify($password, (string) $user['password_hash'])) {
            // IP rate limit: 10 attempts / 15m -> 15m lock
            $this->rateLimiter->hit($ipKey, 10, 900, 900);

            if ($user !== null) {
                $isAdmin = $user['role'] === 'admin';
                $maxFailures = $isAdmin ? 3 : 5;
                $lockMinutes = $isAdmin ? 30 : 15;

                $failures = ((int) $user['failed_login_attempts']) + 1;
                $lockedUntilStr = $failures >= $maxFailures
                    ? $now->modify("+{$lockMinutes} minutes")->format('Y-m-d H:i:s')
                    : null;

                $upd = $this->pdo->prepare(
                    'UPDATE users SET failed_login_attempts = :failures, locked_until = :locked WHERE id = :id'
                );
                $upd->execute([
                    'failures' => $failures,
                    'locked' => $lockedUntilStr,
                    'id' => $user['id'],
                ]);

                $this->rateLimiter->hit($emailKey, $maxFailures, $lockMinutes * 60, $lockMinutes * 60);
            } else {
                $this->rateLimiter->hit($emailKey, 5, 900, 900);
            }

            throw new RuntimeException('Invalid email or password.');
        }

        // Reset lockouts on success
        $reset = $this->pdo->prepare(
            'UPDATE users SET failed_login_attempts = 0, locked_until = NULL, last_login_at = :now WHERE id = :id'
        );
        $reset->execute(['now' => $nowStr, 'id' => $user['id']]);
        $this->rateLimiter->clear($ipKey);
        $this->rateLimiter->clear($emailKey);

        $business = $this->businesses->findFirstForUser((int) $user['id']);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['user_name'] = (string) $user['name'];
            $_SESSION['user_role'] = (string) $user['role'];
            $_SESSION['email_verified_at'] = $user['email_verified_at'];
            $_SESSION['business_id'] = $business ? (int) $business['id'] : null;
            $_SESSION['_authenticated_at'] = time();
            $_SESSION['_created_at'] = time();
            $_SESSION['_last_activity_at'] = time();
        }

        return [
            'user' => $user,
            'business' => $business,
        ];
    }

    public function requestPasswordReset(string $email): void
    {
        $emailNormalized = mb_strtolower(trim($email), 'UTF-8');
        if ($emailNormalized === '') {
            return;
        }

        $key = 'pw_reset:' . hash('sha256', $emailNormalized);
        if ($this->rateLimiter->isLocked($key)) {
            return;
        }
        $this->rateLimiter->hit($key, 5, 3600, 3600);

        $user = $this->users->findByEmail($emailNormalized);
        if ($user === null || (int) $user['is_active'] !== 1) {
            return;
        }

        $plainToken = Token::generate(32);
        $tokenHash = Token::hash($plainToken);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $expiresAt = $now->modify('+60 minutes')->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare(
            'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at)
             VALUES (:user_id, :token_hash, :expires_at)'
        );
        $stmt->execute([
            'user_id' => $user['id'],
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
        ]);

        $this->emailService->sendPasswordResetEmail($emailNormalized, (string) $user['name'], $plainToken);
    }

    public function resetPassword(string $plainToken, string $newPassword): void
    {
        if (trim($plainToken) === '') {
            throw new InvalidArgumentException('Invalid or expired password reset token.');
        }

        $tokenHash = Token::hash($plainToken);
        $nowStr = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT prt.id, prt.user_id, prt.expires_at, prt.used_at, u.email, u.role
                 FROM password_reset_tokens prt
                 INNER JOIN users u ON u.id = prt.user_id
                 WHERE prt.token_hash = :hash
                 LIMIT 1
                 FOR UPDATE'
            );
            $stmt->execute(['hash' => $tokenHash]);
            $row = $stmt->fetch();

            if (!$row || $row['used_at'] !== null || (string) $row['expires_at'] <= $nowStr) {
                $this->pdo->rollBack();
                throw new InvalidArgumentException('Invalid or expired password reset token.');
            }

            $this->validatePassword($newPassword, (string) $row['email']);

            // Invalidate all open reset tokens for this user
            $invalidateAll = $this->pdo->prepare(
                'UPDATE password_reset_tokens SET used_at = :now WHERE user_id = :user_id AND used_at IS NULL'
            );
            $invalidateAll->execute(['now' => $nowStr, 'user_id' => $row['user_id']]);

            // Update password and invalidate all existing sessions
            $updUser = $this->pdo->prepare(
                'UPDATE users SET password_hash = :hash, sessions_valid_after = :now, failed_login_attempts = 0, locked_until = NULL WHERE id = :id'
            );
            $updUser->execute([
                'hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                'now' => $nowStr,
                'id' => $row['user_id'],
            ]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->audit->record(null, (int) $row['user_id'], (string) $row['role'], 'auth.password_reset', 'user', (int) $row['user_id']);
    }

    public function validatePassword(string $password, string $email): void
    {
        if (mb_strlen($password, 'UTF-8') < 12) {
            throw new InvalidArgumentException('Password must be at least 12 characters long.');
        }

        if (mb_strtolower($password, 'UTF-8') === mb_strtolower(trim($email), 'UTF-8')) {
            throw new InvalidArgumentException('Password cannot be the same as your email address.');
        }

        if (in_array(mb_strtolower($password, 'UTF-8'), self::COMMON_PASSWORDS, true)) {
            throw new InvalidArgumentException('Password is too common. Please choose a stronger password.');
        }
    }
}
