<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

final class BusinessRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $businessId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM businesses WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $businessId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findFirstForUser(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT b.*, bm.role AS member_role
             FROM businesses b
             INNER JOIN business_members bm ON bm.business_id = b.id
             WHERE bm.user_id = :user_id AND bm.is_active = 1
             ORDER BY bm.id ASC
             LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSettings(int $businessId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM business_settings WHERE business_id = :business_id LIMIT 1');
        $stmt->execute(['business_id' => $businessId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateBusinessDetails(int $businessId, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE businesses SET
                name = :name,
                legal_name = :legal_name,
                kvk_number = :kvk_number,
                vat_number = :vat_number,
                email = :email,
                phone = :phone,
                address_line1 = :address_line1,
                address_line2 = :address_line2,
                postal_code = :postal_code,
                city = :city,
                timezone = :timezone,
                iban = :iban
             WHERE id = :business_id'
        );

        $stmt->execute([
            'name' => $data['name'],
            'legal_name' => $data['legal_name'] ?? null,
            'kvk_number' => $data['kvk_number'] ?? null,
            'vat_number' => $data['vat_number'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'address_line1' => $data['address_line1'] ?? null,
            'address_line2' => $data['address_line2'] ?? null,
            'postal_code' => $data['postal_code'] ?? null,
            'city' => $data['city'] ?? null,
            'timezone' => $data['timezone'] ?? 'Europe/Amsterdam',
            'iban' => $data['iban'] ?? null,
            'business_id' => $businessId,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateSettings(int $businessId, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE business_settings SET
                invoice_prefix = :invoice_prefix,
                default_payment_terms_days = :default_payment_terms_days,
                default_footer_note = :default_footer_note
             WHERE business_id = :business_id'
        );

        $stmt->execute([
            'invoice_prefix' => $data['invoice_prefix'],
            'default_payment_terms_days' => (int) $data['default_payment_terms_days'],
            'default_footer_note' => $data['default_footer_note'] ?? null,
            'business_id' => $businessId,
        ]);
    }
}
