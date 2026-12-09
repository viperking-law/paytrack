<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

final class AdminService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly AuditService $audit
    ) {
    }

    public function assertAdminActor(int $actorUserId): void
    {
        $stmt = $this->pdo->prepare('SELECT role, is_active FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $actorUserId]);
        $actor = $stmt->fetch();

        if (!$actor || (int) $actor['is_active'] !== 1 || $actor['role'] !== 'admin') {
            $this->audit->record(null, $actorUserId, $actor['role'] ?? 'unknown', 'admin.access_denied', 'admin_service');
            throw new RuntimeException('Administrator privileges required.');
        }
    }

    public function assignPlan(
        int $actorUserId,
        int $businessId,
        int $planId,
        string $startsAtInput,
        string $endsAtInput,
        ?string $notes = null
    ): int {
        $this->assertAdminActor($actorUserId);

        $startsAt = $this->parseUtcDateTime($startsAtInput, '00:00:00');
        $endsAt = $this->parseUtcDateTime($endsAtInput, '23:59:59');
        if ($endsAt <= $startsAt) {
            throw new InvalidArgumentException('Subscription end date must be after start date.');
        }

        $planStmt = $this->pdo->prepare('SELECT id, code FROM plans WHERE id = :id AND is_active = 1 LIMIT 1');
        $planStmt->execute(['id' => $planId]);
        $plan = $planStmt->fetch();
        if (!$plan) {
            throw new InvalidArgumentException('Selected plan not found.');
        }

        $bizStmt = $this->pdo->prepare('SELECT id FROM businesses WHERE id = :id LIMIT 1');
        $bizStmt->execute(['id' => $businessId]);
        if (!$bizStmt->fetch()) {
            throw new InvalidArgumentException('Business not found.');
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $status = $startsAt > $now ? 'pending' : ($endsAt <= $now ? 'expired' : 'active');
        $startsStr = $startsAt->format('Y-m-d H:i:s');
        $endsStr = $endsAt->format('Y-m-d H:i:s');

        $this->pdo->beginTransaction();
        try {
            $ins = $this->pdo->prepare(
                'INSERT INTO subscriptions (business_id, plan_id, status, starts_at, ends_at, assigned_by_user_id, notes)
                 VALUES (:business_id, :plan_id, :status, :starts_at, :ends_at, :assigned_by, :notes)'
            );
            $ins->execute([
                'business_id' => $businessId,
                'plan_id' => $planId,
                'status' => $status,
                'starts_at' => $startsStr,
                'ends_at' => $endsStr,
                'assigned_by' => $actorUserId,
                'notes' => $notes,
            ]);
            $subscriptionId = (int) $this->pdo->lastInsertId();

            $hist = $this->pdo->prepare(
                'INSERT INTO subscription_history (
                    business_id, subscription_id, plan_id, action, previous_status, new_status,
                    starts_at, ends_at, actor_user_id, actor_role, notes
                ) VALUES (
                    :business_id, :subscription_id, :plan_id, \'admin_assigned_plan\', NULL, :new_status,
                    :starts_at, :ends_at, :actor_id, \'admin\', :notes
                )'
            );
            $hist->execute([
                'business_id' => $businessId,
                'subscription_id' => $subscriptionId,
                'plan_id' => $planId,
                'new_status' => $status,
                'starts_at' => $startsStr,
                'ends_at' => $endsStr,
                'actor_id' => $actorUserId,
                'notes' => $notes,
            ]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->audit->record(
            $businessId,
            $actorUserId,
            'admin',
            'admin.subscription_assigned',
            'subscription',
            $subscriptionId,
            null,
            ['plan_code' => $plan['code'], 'status' => $status, 'starts_at' => $startsStr, 'ends_at' => $endsStr]
        );

        return $subscriptionId;
    }

    public function updateSubscriptionDates(
        int $actorUserId,
        int $businessId,
        string $startsAtInput,
        string $endsAtInput,
        ?string $notes = null
    ): void {
        $this->assertAdminActor($actorUserId);

        $startsAt = $this->parseUtcDateTime($startsAtInput, '00:00:00');
        $endsAt = $this->parseUtcDateTime($endsAtInput, '23:59:59');
        if ($endsAt <= $startsAt) {
            throw new InvalidArgumentException('End date must be after start date.');
        }

        $startsStr = $startsAt->format('Y-m-d H:i:s');
        $endsStr = $endsAt->format('Y-m-d H:i:s');
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT * FROM subscriptions WHERE business_id = :business_id ORDER BY id DESC LIMIT 1 FOR UPDATE'
            );
            $stmt->execute(['business_id' => $businessId]);
            $sub = $stmt->fetch();
            if (!$sub) {
                throw new RuntimeException('No subscription found for this business.');
            }

            $prevStatus = (string) $sub['status'];
            $newStatus = $prevStatus;
            if ($prevStatus !== 'suspended') {
                if ($startsAt > $now) {
                    $newStatus = 'pending';
                } elseif ($endsAt <= $now) {
                    $newStatus = 'expired';
                } elseif ($prevStatus === 'pending' || $prevStatus === 'expired') {
                    $newStatus = 'active';
                }
            }

            $upd = $this->pdo->prepare(
                'UPDATE subscriptions SET starts_at = :starts_at, ends_at = :ends_at, status = :status WHERE id = :id'
            );
            $upd->execute([
                'starts_at' => $startsStr,
                'ends_at' => $endsStr,
                'status' => $newStatus,
                'id' => $sub['id'],
            ]);

            $hist = $this->pdo->prepare(
                'INSERT INTO subscription_history (
                    business_id, subscription_id, plan_id, action, previous_status, new_status,
                    starts_at, ends_at, actor_user_id, actor_role, notes
                ) VALUES (
                    :business_id, :subscription_id, :plan_id, \'admin_updated_dates\', :prev_status, :new_status,
                    :starts_at, :ends_at, :actor_id, \'admin\', :notes
                )'
            );
            $hist->execute([
                'business_id' => $businessId,
                'subscription_id' => $sub['id'],
                'plan_id' => $sub['plan_id'],
                'prev_status' => $prevStatus,
                'new_status' => $newStatus,
                'starts_at' => $startsStr,
                'ends_at' => $endsStr,
                'actor_id' => $actorUserId,
                'notes' => $notes,
            ]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->audit->record(
            $businessId,
            $actorUserId,
            'admin',
            'admin.subscription_dates_updated',
            'subscription',
            (int) $sub['id'],
            ['starts_at' => $sub['starts_at'], 'ends_at' => $sub['ends_at'], 'status' => $sub['status']],
            ['starts_at' => $startsStr, 'ends_at' => $endsStr, 'status' => $newStatus]
        );
    }

    public function suspendSubscription(int $actorUserId, int $businessId, string $reason): void
    {
        $this->assertAdminActor($actorUserId);
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('Suspension reason is required.');
        }

        $nowStr = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT * FROM subscriptions WHERE business_id = :business_id ORDER BY id DESC LIMIT 1 FOR UPDATE'
            );
            $stmt->execute(['business_id' => $businessId]);
            $sub = $stmt->fetch();
            if (!$sub) {
                throw new RuntimeException('No subscription found for this business.');
            }

            $prevStatus = (string) $sub['status'];
            $upd = $this->pdo->prepare(
                'UPDATE subscriptions SET status = \'suspended\', suspended_at = :now, suspension_reason = :reason WHERE id = :id'
            );
            $upd->execute(['now' => $nowStr, 'reason' => $reason, 'id' => $sub['id']]);

            $hist = $this->pdo->prepare(
                'INSERT INTO subscription_history (
                    business_id, subscription_id, plan_id, action, previous_status, new_status,
                    starts_at, ends_at, actor_user_id, actor_role, notes
                ) VALUES (
                    :business_id, :subscription_id, :plan_id, \'admin_suspended_subscription\', :prev_status, \'suspended\',
                    :starts_at, :ends_at, :actor_id, \'admin\', :notes
                )'
            );
            $hist->execute([
                'business_id' => $businessId,
                'subscription_id' => $sub['id'],
                'plan_id' => $sub['plan_id'],
                'prev_status' => $prevStatus,
                'starts_at' => $sub['starts_at'],
                'ends_at' => $sub['ends_at'],
                'actor_id' => $actorUserId,
                'notes' => $reason,
            ]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->audit->record(
            $businessId,
            $actorUserId,
            'admin',
            'admin.subscription_suspended',
            'subscription',
            (int) $sub['id'],
            ['status' => $prevStatus],
            ['status' => 'suspended', 'reason' => $reason]
        );
    }

    public function reactivateSubscription(int $actorUserId, int $businessId): void
    {
        $this->assertAdminActor($actorUserId);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT * FROM subscriptions WHERE business_id = :business_id ORDER BY id DESC LIMIT 1 FOR UPDATE'
            );
            $stmt->execute(['business_id' => $businessId]);
            $sub = $stmt->fetch();
            if (!$sub || $sub['status'] !== 'suspended') {
                throw new RuntimeException('Subscription is not suspended.');
            }

            $startsAt = new DateTimeImmutable((string) $sub['starts_at'], new DateTimeZone('UTC'));
            $endsAt = new DateTimeImmutable((string) $sub['ends_at'], new DateTimeZone('UTC'));
            $newStatus = $startsAt > $now ? 'pending' : ($endsAt <= $now ? 'expired' : 'active');

            $upd = $this->pdo->prepare(
                'UPDATE subscriptions SET status = :status, suspended_at = NULL, suspension_reason = NULL WHERE id = :id'
            );
            $upd->execute(['status' => $newStatus, 'id' => $sub['id']]);

            $hist = $this->pdo->prepare(
                'INSERT INTO subscription_history (
                    business_id, subscription_id, plan_id, action, previous_status, new_status,
                    starts_at, ends_at, actor_user_id, actor_role, notes
                ) VALUES (
                    :business_id, :subscription_id, :plan_id, \'admin_reactivated_subscription\', \'suspended\', :new_status,
                    :starts_at, :ends_at, :actor_id, \'admin\', \'Reactivated by administrator\'
                )'
            );
            $hist->execute([
                'business_id' => $businessId,
                'subscription_id' => $sub['id'],
                'plan_id' => $sub['plan_id'],
                'new_status' => $newStatus,
                'starts_at' => $sub['starts_at'],
                'ends_at' => $sub['ends_at'],
                'actor_id' => $actorUserId,
            ]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->audit->record(
            $businessId,
            $actorUserId,
            'admin',
            'admin.subscription_reactivated',
            'subscription',
            (int) $sub['id'],
            ['status' => 'suspended'],
            ['status' => $newStatus]
        );
    }

    public function suspendAccount(int $actorUserId, int $businessId, string $reason): void
    {
        $this->assertAdminActor($actorUserId);
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('Account suspension reason is required.');
        }

        $nowStr = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'UPDATE businesses SET account_status = \'suspended\', suspended_at = :now, suspension_reason = :reason WHERE id = :id'
        );
        $stmt->execute(['now' => $nowStr, 'reason' => $reason, 'id' => $businessId]);

        $this->audit->record(
            $businessId,
            $actorUserId,
            'admin',
            'admin.account_suspended',
            'business',
            $businessId,
            ['account_status' => 'active'],
            ['account_status' => 'suspended', 'reason' => $reason]
        );
    }

    public function reactivateAccount(int $actorUserId, int $businessId): void
    {
        $this->assertAdminActor($actorUserId);

        $stmt = $this->pdo->prepare(
            'UPDATE businesses SET account_status = \'active\', suspended_at = NULL, suspension_reason = NULL WHERE id = :id'
        );
        $stmt->execute(['id' => $businessId]);

        $this->audit->record(
            $businessId,
            $actorUserId,
            'admin',
            'admin.account_reactivated',
            'business',
            $businessId,
            ['account_status' => 'suspended'],
            ['account_status' => 'active']
        );
    }

    public function setUserRole(int $actorUserId, int $targetUserId, string $newRole): void
    {
        $this->assertAdminActor($actorUserId);
        if (!in_array($newRole, ['user', 'admin'], true)) {
            throw new InvalidArgumentException('Role must be user or admin.');
        }

        $nowStr = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT id, role, is_active FROM users WHERE id = :id LIMIT 1 FOR UPDATE');
            $stmt->execute(['id' => $targetUserId]);
            $target = $stmt->fetch();
            if (!$target) {
                throw new InvalidArgumentException('Target user not found.');
            }

            $oldRole = (string) $target['role'];
            if ($oldRole === 'admin' && $newRole === 'user') {
                $countStmt = $this->pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1");
                if ((int) $countStmt->fetchColumn() <= 1) {
                    throw new RuntimeException('The last active administrator cannot be demoted.');
                }
            }

            $upd = $this->pdo->prepare('UPDATE users SET role = :role, sessions_valid_after = :now WHERE id = :id');
            $upd->execute(['role' => $newRole, 'now' => $nowStr, 'id' => $targetUserId]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->audit->record(
            null,
            $actorUserId,
            'admin',
            'admin.user_role_changed',
            'user',
            $targetUserId,
            ['role' => $oldRole],
            ['role' => $newRole]
        );
    }

    private function parseUtcDateTime(string $input, string $defaultTime): DateTimeImmutable
    {
        $trimmed = trim($input);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1) {
            $trimmed .= ' ' . $defaultTime;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $trimmed) !== 1) {
            throw new InvalidArgumentException("Invalid UTC date/time format: '{$input}'.");
        }

        return new DateTimeImmutable($trimmed, new DateTimeZone('UTC'));
    }
}
