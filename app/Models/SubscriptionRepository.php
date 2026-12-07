<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

final class SubscriptionRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findLatestForBusiness(int $businessId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.*, p.code AS plan_code, p.name AS plan_name, p.price_monthly_eur, p.active_invoice_limit, p.features_json
             FROM subscriptions s
             INNER JOIN plans p ON p.id = s.plan_id
             WHERE s.business_id = :business_id
             ORDER BY s.id DESC
             LIMIT 1'
        );
        $stmt->execute(['business_id' => $businessId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAllPlans(): array
    {
        $stmt = $this->pdo->query('SELECT * FROM plans WHERE is_active = 1 ORDER BY price_monthly_eur ASC');
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listRenewalRequestsForBusiness(int $businessId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT rr.*, p.name AS requested_plan_name, p.code AS requested_plan_code
             FROM renewal_requests rr
             INNER JOIN plans p ON p.id = rr.requested_plan_id
             WHERE rr.business_id = :business_id
             ORDER BY rr.id DESC'
        );
        $stmt->execute(['business_id' => $businessId]);
        return $stmt->fetchAll();
    }

    public function createRenewalRequest(
        int $businessId,
        int $userId,
        ?int $currentPlanId,
        int $requestedPlanId,
        ?string $message
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO renewal_requests (business_id, requested_by_user_id, current_plan_id, requested_plan_id, status, message)
             VALUES (:business_id, :user_id, :current_plan_id, :requested_plan_id, \'pending\', :message)'
        );
        $stmt->execute([
            'business_id' => $businessId,
            'user_id' => $userId,
            'current_plan_id' => $currentPlanId,
            'requested_plan_id' => $requestedPlanId,
            'message' => $message,
        ]);

        return (int) $this->pdo->lastInsertId();
    }
}
