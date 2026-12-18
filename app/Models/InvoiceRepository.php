<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

final class InvoiceRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForBusiness(int $businessId, ?string $status = null): array
    {
        if ($status !== null && $status !== '') {
            $stmt = $this->pdo->prepare(
                'SELECT i.*, c.name AS customer_name
                 FROM invoices i
                 INNER JOIN customers c ON c.id = i.customer_id AND c.business_id = i.business_id
                 WHERE i.business_id = :business_id AND i.status = :status
                 ORDER BY i.id DESC'
            );
            $stmt->execute(['business_id' => $businessId, 'status' => $status]);
            return $stmt->fetchAll();
        }

        $stmt = $this->pdo->prepare(
            'SELECT i.*, c.name AS customer_name
             FROM invoices i
             INNER JOIN customers c ON c.id = i.customer_id AND c.business_id = i.business_id
             WHERE i.business_id = :business_id
             ORDER BY i.id DESC'
        );
        $stmt->execute(['business_id' => $businessId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForBusiness(int $businessId, int $invoiceId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT i.*, c.name AS customer_name, c.email AS customer_email
             FROM invoices i
             INNER JOIN customers c ON c.id = i.customer_id AND c.business_id = i.business_id
             WHERE i.id = :id AND i.business_id = :business_id
             LIMIT 1'
        );
        $stmt->execute(['id' => $invoiceId, 'business_id' => $businessId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getItems(int $businessId, int $invoiceId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM invoice_items
             WHERE business_id = :business_id AND invoice_id = :invoice_id
             ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute(['business_id' => $businessId, 'invoice_id' => $invoiceId]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getTaxSummaries(int $businessId, int $invoiceId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM invoice_tax_summaries
             WHERE business_id = :business_id AND invoice_id = :invoice_id
             ORDER BY id ASC'
        );
        $stmt->execute(['business_id' => $businessId, 'invoice_id' => $invoiceId]);
        return $stmt->fetchAll();
    }

    /**
     * Count active invoices for Starter plan limit: sent + partially_paid (overdue is a derived subset of these).
     */
    public function countActiveForBusiness(int $businessId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM invoices
             WHERE business_id = :business_id AND status IN ('sent', 'partially_paid')"
        );
        $stmt->execute(['business_id' => $businessId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getVatRatesByCode(): array
    {
        $rows = $this->pdo->query('SELECT * FROM vat_rates WHERE is_active = 1')->fetchAll();
        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['code']] = $row;
        }
        return $map;
    }
}
