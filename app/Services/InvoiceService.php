<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BusinessRepository;
use App\Models\CustomerRepository;
use App\Models\InvoiceRepository;
use App\Models\VatProfileRepository;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

final class InvoiceService
{
    public const STARTER_LIMIT_MESSAGE =
        'You have reached the 10 active invoice limit on your Starter plan. Complete or cancel an outstanding invoice, or upgrade your subscription to continue.';

    public const STATEMENT_KOR = 'Vrijgesteld van btw in het kader van de kleineondernemersregeling (KOR).';
    public const STATEMENT_REVERSE_CHARGE = 'Btw verlegd (Reverse charge).';

    public function __construct(
        private readonly PDO $pdo,
        private readonly MoneyService $money,
        private readonly TaxService $tax,
        private readonly EntitlementService $entitlement,
        private readonly InvoiceRepository $invoices,
        private readonly CustomerRepository $customers,
        private readonly BusinessRepository $businesses,
        private readonly VatProfileRepository $vatProfiles,
        private readonly AuditService $audit
    ) {
    }

    /**
     * @param array{customer_id: int, supply_date: string, due_date?: string|null, notes?: string|null, footer_note?: string|null} $data
     * @param list<array{description: string, quantity: string, unit_price: string, discount_type?: string|null, discount_value?: string|null, vat_code: string}> $items
     */
    public function createDraft(int $businessId, int $userId, array $data, array $items): int
    {
        $this->assertUserVerified($userId);
        $this->entitlement->require($businessId, 'invoices.create');

        $customerId = (int) ($data['customer_id'] ?? 0);
        if ($this->customers->findForBusiness($businessId, $customerId) === null) {
            throw new InvalidArgumentException('Customer not found for this business.');
        }

        $supplyDate = trim((string) ($data['supply_date'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $supplyDate) !== 1) {
            throw new InvalidArgumentException('Supply date must be YYYY-MM-DD.');
        }

        $profile = $this->vatProfiles->findForBusinessAndDate($businessId, $supplyDate);
        if ($profile === null) {
            throw new RuntimeException('No active VAT profile covers the selected supply date. Configure a VAT profile first.');
        }

        $prepared = $this->prepareCalculatedItems($items, (string) $profile['profile_type']);
        $settings = $this->businesses->getSettings($businessId);
        $footerNote = $data['footer_note'] ?? ($settings['default_footer_note'] ?? null);

        $this->pdo->beginTransaction();
        try {
            $ins = $this->pdo->prepare(
                'INSERT INTO invoices (
                    business_id, customer_id, status, supply_date, due_date, currency,
                    subtotal, discount_total, taxable_total, vat_total, total, paid_total, balance_due,
                    notes, footer_note, created_by_user_id
                ) VALUES (
                    :business_id, :customer_id, \'draft\', :supply_date, :due_date, \'EUR\',
                    :subtotal, :discount_total, :taxable_total, :vat_total, :total, 0.00, :balance_due,
                    :notes, :footer_note, :created_by
                )'
            );
            $ins->execute([
                'business_id' => $businessId,
                'customer_id' => $customerId,
                'supply_date' => $supplyDate,
                'due_date' => !empty($data['due_date']) ? $data['due_date'] : null,
                'subtotal' => $prepared['totals']['subtotal'],
                'discount_total' => $prepared['totals']['discount_total'],
                'taxable_total' => $prepared['totals']['taxable_total'],
                'vat_total' => $prepared['totals']['vat_total'],
                'total' => $prepared['totals']['total'],
                'balance_due' => $prepared['totals']['total'],
                'notes' => $data['notes'] ?? null,
                'footer_note' => $footerNote,
                'created_by' => $userId,
            ]);
            $invoiceId = (int) $this->pdo->lastInsertId();

            $this->insertItems($businessId, $invoiceId, $prepared['items']);
            $this->pdo->commit();
            return $invoiceId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Update a draft invoice. Issued/cancelled/paid invoices are strictly immutable.
     *
     * @param array{customer_id: int, supply_date: string, due_date?: string|null, notes?: string|null, footer_note?: string|null} $data
     * @param list<array{description: string, quantity: string, unit_price: string, discount_type?: string|null, discount_value?: string|null, vat_code: string}> $items
     */
    public function updateDraft(int $businessId, int $invoiceId, int $userId, array $data, array $items): void
    {
        $this->assertUserVerified($userId);
        $this->entitlement->require($businessId, 'invoices.create');

        $customerId = (int) ($data['customer_id'] ?? 0);
        if ($this->customers->findForBusiness($businessId, $customerId) === null) {
            throw new InvalidArgumentException('Customer not found for this business.');
        }

        $supplyDate = trim((string) ($data['supply_date'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $supplyDate) !== 1) {
            throw new InvalidArgumentException('Supply date must be YYYY-MM-DD.');
        }

        $profile = $this->vatProfiles->findForBusinessAndDate($businessId, $supplyDate);
        if ($profile === null) {
            throw new RuntimeException('No active VAT profile covers the selected supply date.');
        }

        $prepared = $this->prepareCalculatedItems($items, (string) $profile['profile_type']);

        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->prepare(
                'SELECT id, status FROM invoices WHERE id = :id AND business_id = :business_id LIMIT 1 FOR UPDATE'
            );
            $lock->execute(['id' => $invoiceId, 'business_id' => $businessId]);
            $invoice = $lock->fetch();
            if (!$invoice) {
                throw new RuntimeException('Invoice not found.');
            }
            if ($invoice['status'] !== 'draft') {
                throw new RuntimeException('Issued invoices are immutable and cannot be edited.');
            }

            $upd = $this->pdo->prepare(
                'UPDATE invoices SET
                    customer_id = :customer_id,
                    supply_date = :supply_date,
                    due_date = :due_date,
                    subtotal = :subtotal,
                    discount_total = :discount_total,
                    taxable_total = :taxable_total,
                    vat_total = :vat_total,
                    total = :total,
                    balance_due = :balance_due,
                    notes = :notes,
                    footer_note = :footer_note
                 WHERE id = :id AND business_id = :business_id'
            );
            $upd->execute([
                'customer_id' => $customerId,
                'supply_date' => $supplyDate,
                'due_date' => !empty($data['due_date']) ? $data['due_date'] : null,
                'subtotal' => $prepared['totals']['subtotal'],
                'discount_total' => $prepared['totals']['discount_total'],
                'taxable_total' => $prepared['totals']['taxable_total'],
                'vat_total' => $prepared['totals']['vat_total'],
                'total' => $prepared['totals']['total'],
                'balance_due' => $prepared['totals']['total'],
                'notes' => $data['notes'] ?? null,
                'footer_note' => $data['footer_note'] ?? null,
                'id' => $invoiceId,
                'business_id' => $businessId,
            ]);

            $del = $this->pdo->prepare('DELETE FROM invoice_items WHERE invoice_id = :invoice_id AND business_id = :business_id');
            $del->execute(['invoice_id' => $invoiceId, 'business_id' => $businessId]);
            $this->insertItems($businessId, $invoiceId, $prepared['items']);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Issue a draft invoice atomically: locks subscription row (Starter limit),
     * locks invoice_sequences (gapless number), snapshots seller/customer/VAT/tax summaries.
     *
     * @return array{invoice_number: string, status: string}
     */
    public function issue(
        int $businessId,
        int $invoiceId,
        int $actorUserId,
        string $actorRole,
        ?string $issueDateInput = null,
        ?string $dueDateInput = null
    ): array {
        $this->assertUserVerified($actorUserId);
        $this->entitlement->require($businessId, 'invoices.issue');

        $business = $this->businesses->findById($businessId);
        $settings = $this->businesses->getSettings($businessId);
        if (!$business) {
            throw new RuntimeException('Business not found.');
        }

        $tz = new DateTimeZone((string) ($business['timezone'] ?? 'Europe/Amsterdam'));
        $nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $issueDate = $issueDateInput && preg_match('/^\d{4}-\d{2}-\d{2}$/', $issueDateInput) === 1
            ? $issueDateInput
            : $nowUtc->setTimezone($tz)->format('Y-m-d');

        $defaultTerms = (int) ($settings['default_payment_terms_days'] ?? 14);

        $this->pdo->beginTransaction();
        try {
            // Lock latest subscription row to enforce Starter active invoice limit concurrently
            $subStmt = $this->pdo->prepare(
                'SELECT s.id, p.code AS plan_code, p.active_invoice_limit
                 FROM subscriptions s
                 INNER JOIN plans p ON p.id = s.plan_id
                 WHERE s.business_id = :business_id
                 ORDER BY s.id DESC
                 LIMIT 1
                 FOR UPDATE'
            );
            $subStmt->execute(['business_id' => $businessId]);
            $sub = $subStmt->fetch();
            if ($sub && $sub['active_invoice_limit'] !== null) {
                $limit = (int) $sub['active_invoice_limit'];
                $activeCount = $this->invoices->countActiveForBusiness($businessId);
                if ($activeCount >= $limit) {
                    throw new RuntimeException(self::STARTER_LIMIT_MESSAGE);
                }
            }

            $invStmt = $this->pdo->prepare(
                'SELECT * FROM invoices WHERE id = :id AND business_id = :business_id LIMIT 1 FOR UPDATE'
            );
            $invStmt->execute(['id' => $invoiceId, 'business_id' => $businessId]);
            $invoice = $invStmt->fetch();
            if (!$invoice) {
                throw new RuntimeException('Invoice not found.');
            }
            if ($invoice['status'] !== 'draft') {
                throw new RuntimeException('Only draft invoices can be issued.');
            }

            $items = $this->invoices->getItems($businessId, $invoiceId);
            if ($items === []) {
                throw new RuntimeException('Cannot issue an invoice without line items.');
            }

            $customer = $this->customers->findForBusiness($businessId, (int) $invoice['customer_id']);
            if (!$customer) {
                throw new RuntimeException('Customer not found.');
            }

            $supplyDate = (string) $invoice['supply_date'];
            $profile = $this->vatProfiles->findForBusinessAndDate($businessId, $supplyDate);
            if ($profile === null) {
                throw new RuntimeException('No active VAT profile covers supply date ' . $supplyDate . '.');
            }

            $profileType = (string) $profile['profile_type'];
            if ($profileType === 'standard' && empty($profile['vat_number']) && empty($business['vat_number'])) {
                throw new RuntimeException('Standard VAT profile requires a business VAT number before issuing.');
            }

            // Recompute from authoritative vat_rates catalogue
            $prepared = $this->prepareCalculatedItems($items, $profileType);

            $hasReverseCharge = false;
            foreach ($prepared['items'] as $calcItem) {
                if ($calcItem['treatment_type'] === 'reverse_charge') {
                    $hasReverseCharge = true;
                    break;
                }
            }
            if ($hasReverseCharge && empty($customer['vat_number'])) {
                throw new RuntimeException('Customer VAT number is required for reverse-charge (btw verlegd) invoices.');
            }

            $dueDate = $dueDateInput && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDateInput) === 1
                ? $dueDateInput
                : ($invoice['due_date'] ?: (new DateTimeImmutable($issueDate, $tz))->modify("+{$defaultTerms} days")->format('Y-m-d'));

            // Gapless sequence per business per fiscal year
            $fiscalYear = (int) substr($issueDate, 0, 4);
            $seqInsert = $this->pdo->prepare(
                "INSERT INTO invoice_sequences (business_id, fiscal_year, sequence_type, last_number)
                 VALUES (:business_id, :fiscal_year, 'invoice', 0)
                 ON DUPLICATE KEY UPDATE id = id"
            );
            $seqInsert->execute(['business_id' => $businessId, 'fiscal_year' => $fiscalYear]);

            $seqLock = $this->pdo->prepare(
                "SELECT id, last_number FROM invoice_sequences
                 WHERE business_id = :business_id AND fiscal_year = :fiscal_year AND sequence_type = 'invoice'
                 LIMIT 1
                 FOR UPDATE"
            );
            $seqLock->execute(['business_id' => $businessId, 'fiscal_year' => $fiscalYear]);
            $seqRow = $seqLock->fetch();
            $nextNumber = ((int) $seqRow['last_number']) + 1;

            $seqUpd = $this->pdo->prepare('UPDATE invoice_sequences SET last_number = :num WHERE id = :id');
            $seqUpd->execute(['num' => $nextNumber, 'id' => $seqRow['id']]);

            $prefix = (string) ($settings['invoice_prefix'] ?? 'INV');
            $invoiceNumber = sprintf('%s-%d-%04d', $prefix, $fiscalYear, $nextNumber);

            $printedStatement = $this->buildPrintedTaxStatement($profile, $hasReverseCharge);
            $sellerSnapshot = [
                'name' => $business['name'],
                'legal_name' => $business['legal_name'],
                'kvk_number' => $business['kvk_number'],
                'vat_number' => $profile['vat_number'] ?: $business['vat_number'],
                'email' => $business['email'],
                'phone' => $business['phone'],
                'address_line1' => $business['address_line1'],
                'address_line2' => $business['address_line2'],
                'postal_code' => $business['postal_code'],
                'city' => $business['city'],
                'country_code' => $business['country_code'],
                'iban' => $business['iban'],
            ];
            $customerSnapshot = [
                'name' => $customer['name'],
                'legal_name' => $customer['legal_name'],
                'email' => $customer['email'],
                'vat_number' => $customer['vat_number'],
                'address_line1' => $customer['address_line1'],
                'address_line2' => $customer['address_line2'],
                'postal_code' => $customer['postal_code'],
                'city' => $customer['city'],
                'country_code' => $customer['country_code'],
            ];

            // Persist tax summaries
            $delSum = $this->pdo->prepare('DELETE FROM invoice_tax_summaries WHERE invoice_id = :id AND business_id = :biz');
            $delSum->execute(['id' => $invoiceId, 'biz' => $businessId]);

            $insSum = $this->pdo->prepare(
                'INSERT INTO invoice_tax_summaries (business_id, invoice_id, vat_code, treatment_type, rate_percent, taxable_amount, vat_amount)
                 VALUES (:business_id, :invoice_id, :vat_code, :treatment_type, :rate_percent, :taxable_amount, :vat_amount)'
            );
            foreach ($prepared['totals']['tax_summaries'] as $sum) {
                $insSum->execute([
                    'business_id' => $businessId,
                    'invoice_id' => $invoiceId,
                    'vat_code' => $sum['vat_code'],
                    'treatment_type' => $sum['treatment_type'],
                    'rate_percent' => $sum['rate_percent'],
                    'taxable_amount' => $sum['taxable_amount'],
                    'vat_amount' => $sum['vat_amount'],
                ]);
            }

            $updInv = $this->pdo->prepare(
                "UPDATE invoices SET
                    invoice_number = :invoice_number,
                    fiscal_year = :fiscal_year,
                    status = 'sent',
                    issue_date = :issue_date,
                    due_date = :due_date,
                    subtotal = :subtotal,
                    discount_total = :discount_total,
                    taxable_total = :taxable_total,
                    vat_total = :vat_total,
                    total = :total,
                    paid_total = 0.00,
                    balance_due = :balance_due,
                    vat_profile_type = :vat_profile_type,
                    kor_confirmation_version = :kor_version,
                    printed_tax_statement = :statement,
                    seller_snapshot_json = :seller_json,
                    customer_snapshot_json = :customer_json,
                    issued_at = :issued_at
                 WHERE id = :id AND business_id = :business_id"
            );
            $updInv->execute([
                'invoice_number' => $invoiceNumber,
                'fiscal_year' => $fiscalYear,
                'issue_date' => $issueDate,
                'due_date' => $dueDate,
                'subtotal' => $prepared['totals']['subtotal'],
                'discount_total' => $prepared['totals']['discount_total'],
                'taxable_total' => $prepared['totals']['taxable_total'],
                'vat_total' => $prepared['totals']['vat_total'],
                'total' => $prepared['totals']['total'],
                'balance_due' => $prepared['totals']['total'],
                'vat_profile_type' => $profileType,
                'kor_version' => $profile['kor_confirmation_version'],
                'statement' => $printedStatement,
                'seller_json' => json_encode($sellerSnapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'customer_json' => json_encode($customerSnapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'issued_at' => $nowUtc->format('Y-m-d H:i:s'),
                'id' => $invoiceId,
                'business_id' => $businessId,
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
            $actorRole,
            'invoice.issued',
            'invoice',
            $invoiceId,
            ['status' => 'draft'],
            ['status' => 'sent', 'invoice_number' => $invoiceNumber, 'total' => $prepared['totals']['total']]
        );

        return ['invoice_number' => $invoiceNumber, 'status' => 'sent'];
    }

    public function duplicate(int $businessId, int $sourceInvoiceId, int $userId): int
    {
        $source = $this->invoices->findForBusiness($businessId, $sourceInvoiceId);
        if (!$source) {
            throw new RuntimeException('Source invoice not found.');
        }

        $items = $this->invoices->getItems($businessId, $sourceInvoiceId);
        $clonedItems = [];
        foreach ($items as $item) {
            $clonedItems[] = [
                'description' => (string) $item['description'],
                'quantity' => (string) $item['quantity'],
                'unit_price' => (string) $item['unit_price'],
                'discount_type' => $item['discount_type'],
                'discount_value' => $item['discount_value'],
                'vat_code' => (string) $item['vat_code'],
            ];
        }

        return $this->createDraft($businessId, $userId, [
            'customer_id' => (int) $source['customer_id'],
            'supply_date' => (string) $source['supply_date'],
            'due_date' => null,
            'notes' => $source['notes'],
            'footer_note' => $source['footer_note'],
        ], $clonedItems);
    }

    public function cancel(int $businessId, int $invoiceId, int $actorUserId, string $actorRole, string $reason): void
    {
        $this->assertUserVerified($actorUserId);
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('Cancellation reason is required.');
        }

        $nowStr = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT id, status, paid_total, invoice_number FROM invoices WHERE id = :id AND business_id = :business_id LIMIT 1 FOR UPDATE'
            );
            $stmt->execute(['id' => $invoiceId, 'business_id' => $businessId]);
            $invoice = $stmt->fetch();
            if (!$invoice) {
                throw new RuntimeException('Invoice not found.');
            }

            if (!in_array($invoice['status'], ['sent', 'partially_paid'], true)) {
                throw new RuntimeException('Only issued unpaid invoices can be cancelled.');
            }
            if (!$this->money->isZero((string) $invoice['paid_total'], MoneyService::MONEY_SCALE)) {
                throw new RuntimeException('Void all recorded payments before cancelling this invoice.');
            }

            $upd = $this->pdo->prepare(
                "UPDATE invoices SET status = 'cancelled', cancelled_at = :now, cancellation_reason = :reason, balance_due = 0.00
                 WHERE id = :id AND business_id = :business_id"
            );
            $upd->execute([
                'now' => $nowStr,
                'reason' => $reason,
                'id' => $invoiceId,
                'business_id' => $businessId,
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
            $actorRole,
            'invoice.cancelled',
            'invoice',
            $invoiceId,
            ['status' => $invoice['status']],
            ['status' => 'cancelled', 'reason' => $reason]
        );
    }

    public static function isOverdue(array $invoice, string $businessTimezone = 'Europe/Amsterdam'): bool
    {
        if (!in_array($invoice['status'] ?? '', ['sent', 'partially_paid'], true)) {
            return false;
        }
        if (empty($invoice['due_date'])) {
            return false;
        }
        $today = (new DateTimeImmutable('now', new DateTimeZone($businessTimezone)))->format('Y-m-d');
        return (string) $invoice['due_date'] < $today && bccomp((string) ($invoice['balance_due'] ?? '0.00'), '0.00', 2) > 0;
    }

    private function assertUserVerified(int $userId): void
    {
        $stmt = $this->pdo->prepare('SELECT email_verified_at FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        if (!$row || empty($row['email_verified_at'])) {
            throw new RuntimeException('Email verification is required for invoice operations.');
        }
    }

    /**
     * @param list<array<string, mixed>> $rawItems
     * @return array{items: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    private function prepareCalculatedItems(array $rawItems, string $profileType): array
    {
        if ($rawItems === []) {
            throw new InvalidArgumentException('At least one invoice line item is required.');
        }

        $vatRates = $this->invoices->getVatRatesByCode();
        $taxLines = [];
        $meta = [];

        foreach ($rawItems as $item) {
            $desc = trim((string) ($item['description'] ?? ''));
            if ($desc === '') {
                throw new InvalidArgumentException('Line item description is required.');
            }
            $vatCode = (string) ($item['vat_code'] ?? '');
            if (!isset($vatRates[$vatCode])) {
                throw new InvalidArgumentException("Unknown VAT code: '{$vatCode}'.");
            }

            $rateRow = $vatRates[$vatCode];
            $taxLines[] = [
                'quantity' => (string) ($item['quantity'] ?? '0'),
                'unit_price' => (string) ($item['unit_price'] ?? '0'),
                'discount_type' => $item['discount_type'] ?? null,
                'discount_value' => $item['discount_value'] ?? null,
                'vat_code' => $vatCode,
                'vat_rate_percent' => (string) $rateRow['rate'],
                'treatment_type' => (string) $rateRow['treatment_type'],
            ];
            $meta[] = [
                'description' => $desc,
                'quantity' => (string) ($item['quantity'] ?? '0'),
                'unit_price' => (string) ($item['unit_price'] ?? '0'),
                'discount_type' => !empty($item['discount_type']) ? (string) $item['discount_type'] : null,
                'discount_value' => isset($item['discount_value']) && $item['discount_value'] !== '' ? (string) $item['discount_value'] : null,
            ];
        }

        $totals = $this->tax->calculateInvoice($taxLines, $profileType);
        $mergedItems = [];
        foreach ($totals['lines'] as $idx => $calc) {
            $mergedItems[] = array_merge($meta[$idx], $calc);
        }

        return [
            'items' => $mergedItems,
            'totals' => $totals,
        ];
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function insertItems(int $businessId, int $invoiceId, array $items): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO invoice_items (
                business_id, invoice_id, sort_order, description, quantity, unit_price,
                discount_type, discount_value, vat_code, treatment_type, vat_rate_percent,
                line_subtotal, line_discount, taxable_amount, line_vat, line_total
            ) VALUES (
                :business_id, :invoice_id, :sort_order, :description, :quantity, :unit_price,
                :discount_type, :discount_value, :vat_code, :treatment_type, :vat_rate_percent,
                :line_subtotal, :line_discount, :taxable_amount, :line_vat, :line_total
            )'
        );

        foreach ($items as $idx => $item) {
            $stmt->execute([
                'business_id' => $businessId,
                'invoice_id' => $invoiceId,
                'sort_order' => $idx + 1,
                'description' => $item['description'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'discount_type' => $item['discount_type'],
                'discount_value' => $item['discount_value'],
                'vat_code' => $item['vat_code'],
                'treatment_type' => $item['treatment_type'],
                'vat_rate_percent' => $item['vat_rate_percent'],
                'line_subtotal' => $item['line_subtotal'],
                'line_discount' => $item['line_discount'],
                'taxable_amount' => $item['taxable_amount'],
                'line_vat' => $item['line_vat'],
                'line_total' => $item['line_total'],
            ]);
        }
    }

    /**
     * @param array<string, mixed> $profile
     */
    private function buildPrintedTaxStatement(array $profile, bool $hasReverseCharge): ?string
    {
        $parts = [];
        if ($profile['profile_type'] === 'kor') {
            $parts[] = self::STATEMENT_KOR;
        } elseif ($profile['profile_type'] === 'exempt') {
            $parts[] = (string) ($profile['exempt_statement'] ?: 'Vrijgesteld van btw.');
        }

        if ($hasReverseCharge) {
            $parts[] = self::STATEMENT_REVERSE_CHARGE;
        }

        return $parts !== [] ? implode(' ', $parts) : null;
    }
}
