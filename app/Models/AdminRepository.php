<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Repository for platform administration.
 * Intentionally excludes invoice line items, customer lists, and payment details.
 */
final class AdminRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array{total_businesses: int, active_subscriptions: int, pending_renewals: int, suspended_accounts: int}
     */
    public function getDashboardStats(): array
    {
        $totalBusinesses = (int) $this->pdo->query('SELECT COUNT(*) FROM businesses')->fetchColumn();
        $activeSubs = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM subscriptions WHERE status IN ('active', 'active_cancelling') AND ends_at > UTC_TIMESTAMP()"
        )->fetchColumn();
        $pendingRenewals = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM renewal_requests WHERE status = 'pending'"
        )->fetchColumn();
        $suspendedAccounts = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM businesses WHERE account_status = 'suspended'"
        )->fetchColumn();

        return [
            'total_businesses' => $totalBusinesses,
            'active_subscriptions' => $activeSubs,
            'pending_renewals' => $pendingRenewals,
            'suspended_accounts' => $suspendedAccounts,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function searchBusinesses(string $query = '', int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));
        $trimmed = trim($query);

        if ($trimmed === '') {
            $stmt = $this->pdo->prepare(
                'SELECT b.id, b.name, b.legal_name, b.email, b.kvk_number, b.vat_number, b.account_status, b.created_at,
                        (SELECT p.name FROM subscriptions s INNER JOIN plans p ON p.id = s.plan_id WHERE s.business_id = b.id ORDER BY s.id DESC LIMIT 1) AS plan_name,
                        (SELECT s.status FROM subscriptions s WHERE s.business_id = b.id ORDER BY s.id DESC LIMIT 1) AS subscription_status,
                        (SELECT s.ends_at FROM subscriptions s WHERE s.business_id = b.id ORDER BY s.id DESC LIMIT 1) AS subscription_ends_at
                 FROM businesses b
                 ORDER BY b.id DESC
                 LIMIT :lim'
            );
            $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        }

        $like = '%' . $trimmed . '%';
        $stmt = $this->pdo->prepare(
            'SELECT b.id, b.name, b.legal_name, b.email, b.kvk_number, b.vat_number, b.account_status, b.created_at,
                    (SELECT p.name FROM subscriptions s INNER JOIN plans p ON p.id = s.plan_id WHERE s.business_id = b.id ORDER BY s.id DESC LIMIT 1) AS plan_name,
                    (SELECT s.status FROM subscriptions s WHERE s.business_id = b.id ORDER BY s.id DESC LIMIT 1) AS subscription_status,
                    (SELECT s.ends_at FROM subscriptions s WHERE s.business_id = b.id ORDER BY s.id DESC LIMIT 1) AS subscription_ends_at
             FROM businesses b
             WHERE b.name LIKE :q1 OR b.legal_name LIKE :q2 OR b.email LIKE :q3 OR b.kvk_number LIKE :q4 OR b.vat_number LIKE :q5
             ORDER BY b.id DESC
             LIMIT :lim'
        );
        $stmt->bindValue('q1', $like);
        $stmt->bindValue('q2', $like);
        $stmt->bindValue('q3', $like);
        $stmt->bindValue('q4', $like);
        $stmt->bindValue('q5', $like);
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findBusinessProfile(int $businessId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, legal_name, kvk_number, vat_number, email, phone, address_line1, address_line2,
                    postal_code, city, country_code, timezone, currency, account_status, suspended_at, suspension_reason, created_at
             FROM businesses WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $businessId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listBusinessMembers(int $businessId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.name, u.email, u.role AS user_role, u.is_active, bm.role AS member_role
             FROM business_members bm
             INNER JOIN users u ON u.id = bm.user_id
             WHERE bm.business_id = :business_id
             ORDER BY bm.id ASC'
        );
        $stmt->execute(['business_id' => $businessId]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listSubscriptionHistory(int $businessId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT sh.*, p.name AS plan_name, p.code AS plan_code
             FROM subscription_history sh
             INNER JOIN plans p ON p.id = sh.plan_id
             WHERE sh.business_id = :business_id
             ORDER BY sh.id DESC'
        );
        $stmt->execute(['business_id' => $businessId]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listPendingRenewalRequests(): array
    {
        $stmt = $this->pdo->query(
            "SELECT rr.*, b.name AS business_name, p.name AS requested_plan_name, u.email AS requested_by_email
             FROM renewal_requests rr
             INNER JOIN businesses b ON b.id = rr.business_id
             INNER JOIN plans p ON p.id = rr.requested_plan_id
             INNER JOIN users u ON u.id = rr.requested_by_user_id
             WHERE rr.status = 'pending'
             ORDER BY rr.id ASC"
        );
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAuditLogs(?int $businessId = null, int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        if ($businessId !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT a.*, u.email AS actor_email
                 FROM audit_logs a
                 LEFT JOIN users u ON u.id = a.actor_user_id
                 WHERE a.business_id = :business_id
                 ORDER BY a.id DESC
                 LIMIT :lim'
            );
            $stmt->bindValue('business_id', $businessId, PDO::PARAM_INT);
            $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        }

        $stmt = $this->pdo->prepare(
            'SELECT a.*, u.email AS actor_email
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.actor_user_id
             ORDER BY a.id DESC
             LIMIT :lim'
        );
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
