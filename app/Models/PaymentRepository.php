<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

final class PaymentRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForInvoice(int $businessId, int $invoiceId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM payments
             WHERE business_id = :business_id AND invoice_id = :invoice_id
             ORDER BY payment_date ASC, id ASC'
        );
        $stmt->execute(['business_id' => $businessId, 'invoice_id' => $invoiceId]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForBusiness(int $businessId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, i.invoice_number, c.name AS customer_name
             FROM payments p
             INNER JOIN invoices i ON i.id = p.invoice_id AND i.business_id = p.business_id
             INNER JOIN customers c ON c.id = i.customer_id AND c.business_id = p.business_id
             WHERE p.business_id = :business_id
             ORDER BY p.payment_date DESC, p.id DESC'
        );
        $stmt->execute(['business_id' => $businessId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForBusiness(int $businessId, int $paymentId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM payments WHERE id = :id AND business_id = :business_id LIMIT 1'
        );
        $stmt->execute(['id' => $paymentId, 'business_id' => $businessId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
