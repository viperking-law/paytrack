<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

final class VatProfileRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForBusiness(int $businessId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM business_vat_profiles WHERE business_id = :business_id ORDER BY effective_from DESC, id DESC'
        );
        $stmt->execute(['business_id' => $businessId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForBusinessAndDate(int $businessId, string $supplyDate): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM business_vat_profiles
             WHERE business_id = :business_id
               AND effective_from <= :supply_date
               AND (effective_to IS NULL OR effective_to >= :supply_date_end)
             ORDER BY effective_from DESC
             LIMIT 1'
        );
        $stmt->execute([
            'business_id' => $businessId,
            'supply_date' => $supplyDate,
            'supply_date_end' => $supplyDate,
        ]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function hasOverlappingPeriod(int $businessId, string $effectiveFrom, ?string $effectiveTo): bool
    {
        $endBound = $effectiveTo ?? '9999-12-31';
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM business_vat_profiles
             WHERE business_id = :business_id
               AND effective_from <= :new_end
               AND COALESCE(effective_to, \'9999-12-31\') >= :new_start'
        );
        $stmt->execute([
            'business_id' => $businessId,
            'new_end' => $endBound,
            'new_start' => $effectiveFrom,
        ]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(int $businessId, array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO business_vat_profiles (
                business_id, profile_type, vat_number, effective_from, effective_to,
                kor_confirmed, kor_confirmed_at, kor_confirmation_version, exempt_statement
            ) VALUES (
                :business_id, :profile_type, :vat_number, :effective_from, :effective_to,
                :kor_confirmed, :kor_confirmed_at, :kor_confirmation_version, :exempt_statement
            )'
        );

        $stmt->execute([
            'business_id' => $businessId,
            'profile_type' => $data['profile_type'],
            'vat_number' => $data['vat_number'],
            'effective_from' => $data['effective_from'],
            'effective_to' => $data['effective_to'],
            'kor_confirmed' => $data['kor_confirmed'],
            'kor_confirmed_at' => $data['kor_confirmed_at'],
            'kor_confirmation_version' => $data['kor_confirmation_version'],
            'exempt_statement' => $data['exempt_statement'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }
}
