<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

final class CustomerRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForBusiness(int $businessId, string $search = ''): array
    {
        $trimmed = trim($search);
        if ($trimmed === '') {
            $stmt = $this->pdo->prepare(
                'SELECT * FROM customers WHERE business_id = :business_id ORDER BY name ASC, id ASC'
            );
            $stmt->execute(['business_id' => $businessId]);
            return $stmt->fetchAll();
        }

        $like = '%' . $trimmed . '%';
        $stmt = $this->pdo->prepare(
            'SELECT * FROM customers
             WHERE business_id = :business_id AND (name LIKE :q1 OR legal_name LIKE :q2 OR email LIKE :q3)
             ORDER BY name ASC, id ASC'
        );
        $stmt->execute([
            'business_id' => $businessId,
            'q1' => $like,
            'q2' => $like,
            'q3' => $like,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForBusiness(int $businessId, int $customerId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM customers WHERE id = :id AND business_id = :business_id LIMIT 1'
        );
        $stmt->execute(['id' => $customerId, 'business_id' => $businessId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(int $businessId, array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO customers (
                business_id, name, legal_name, email, phone, vat_number,
                address_line1, address_line2, postal_code, city, country_code, notes, is_active
            ) VALUES (
                :business_id, :name, :legal_name, :email, :phone, :vat_number,
                :address_line1, :address_line2, :postal_code, :city, :country_code, :notes, 1
            )'
        );
        $stmt->execute([
            'business_id' => $businessId,
            'name' => $data['name'],
            'legal_name' => $data['legal_name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'vat_number' => $data['vat_number'] ?? null,
            'address_line1' => $data['address_line1'] ?? null,
            'address_line2' => $data['address_line2'] ?? null,
            'postal_code' => $data['postal_code'] ?? null,
            'city' => $data['city'] ?? null,
            'country_code' => $data['country_code'] ?? 'NL',
            'notes' => $data['notes'] ?? null,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $businessId, int $customerId, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE customers SET
                name = :name,
                legal_name = :legal_name,
                email = :email,
                phone = :phone,
                vat_number = :vat_number,
                address_line1 = :address_line1,
                address_line2 = :address_line2,
                postal_code = :postal_code,
                city = :city,
                country_code = :country_code,
                notes = :notes
             WHERE id = :id AND business_id = :business_id'
        );
        $stmt->execute([
            'name' => $data['name'],
            'legal_name' => $data['legal_name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'vat_number' => $data['vat_number'] ?? null,
            'address_line1' => $data['address_line1'] ?? null,
            'address_line2' => $data['address_line2'] ?? null,
            'postal_code' => $data['postal_code'] ?? null,
            'city' => $data['city'] ?? null,
            'country_code' => $data['country_code'] ?? 'NL',
            'notes' => $data['notes'] ?? null,
            'id' => $customerId,
            'business_id' => $businessId,
        ]);
    }
}
