<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SubscriptionRepository;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

final class SubscriptionService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly SubscriptionRepository $subscriptions,
        private readonly AuditService $audit
    ) {
    }

    public function requestRenewal(
        int $businessId,
        int $userId,
        string $actorRole,
        int $requestedPlanId,
        ?string $message = null
    ): int {
        $planStmt = $this->pdo->prepare('SELECT id, code FROM plans WHERE id = :id AND is_active = 1 LIMIT 1');
        $planStmt->execute(['id' => $requestedPlanId]);
        $plan = $planStmt->fetch();

        if (!$plan) {
            throw new InvalidArgumentException('Selected plan does not exist.');
        }

        $current = $this->subscriptions->findLatestForBusiness($businessId);
        $currentPlanId = $current ? (int) $current['plan_id'] : null;

        $id = $this->subscriptions->createRenewalRequest(
            $businessId,
            $userId,
            $currentPlanId,
            $requestedPlanId,
            $message !== null ? trim($message) : null
        );

        $this->audit->record(
            $businessId,
            $userId,
            $actorRole,
            'subscription.renewal_requested',
            'renewal_request',
            $id,
            null,
            ['requested_plan_code' => $plan['code']]
        );

        return $id;
    }

    public function cancelAtPeriodEnd(int $businessId, int $userId, string $actorRole): void
    {
        $nowStr = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT * FROM subscriptions WHERE business_id = :business_id ORDER BY id DESC LIMIT 1 FOR UPDATE'
            );
            $stmt->execute(['business_id' => $businessId]);
            $sub = $stmt->fetch();

            if (!$sub || $sub['status'] !== 'active') {
                $this->pdo->rollBack();
                throw new RuntimeException('Only an active subscription can be cancelled at period end.');
            }

            $upd = $this->pdo->prepare(
                'UPDATE subscriptions SET status = \'active_cancelling\', cancelled_at = :now WHERE id = :id'
            );
            $upd->execute(['now' => $nowStr, 'id' => $sub['id']]);

            $hist = $this->pdo->prepare(
                'INSERT INTO subscription_history (
                    business_id, subscription_id, plan_id, action, previous_status, new_status,
                    starts_at, ends_at, actor_user_id, actor_role, notes
                ) VALUES (
                    :business_id, :subscription_id, :plan_id, \'user_cancelled_at_period_end\', \'active\', \'active_cancelling\',
                    :starts_at, :ends_at, :actor_user_id, :actor_role, \'User cancelled subscription at period end\'
                )'
            );
            $hist->execute([
                'business_id' => $businessId,
                'subscription_id' => $sub['id'],
                'plan_id' => $sub['plan_id'],
                'starts_at' => $sub['starts_at'],
                'ends_at' => $sub['ends_at'],
                'actor_user_id' => $userId,
                'actor_role' => $actorRole,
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
            $userId,
            $actorRole,
            'subscription.cancelled_at_period_end',
            'subscription',
            (int) $sub['id'],
            ['status' => 'active'],
            ['status' => 'active_cancelling']
        );
    }
}
