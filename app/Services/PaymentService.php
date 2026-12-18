<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

final class PaymentService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly MoneyService $money,
        private readonly EntitlementService $entitlement,
        private readonly AuditService $audit
    ) {
    }

    public function recordPayment(
        int $businessId,
        int $invoiceId,
        int $actorUserId,
        string $actorRole,
        mixed $amount,
        string $paymentDate,
        string $method = 'bank_transfer',
        ?string $transactionRef = null,
        ?string $notes = null
    ): int {
        $this->assertUserVerified($actorUserId);
        $this->entitlement->require($businessId, 'payments.record');

        $amountStr = $this->money->roundMoney($this->money->assertDecimalString($amount));
        if ($this->money->compare($amountStr, '0.00', MoneyService::MONEY_SCALE) <= 0) {
            throw new InvalidArgumentException('Payment amount must be greater than zero.');
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($paymentDate)) !== 1) {
            throw new InvalidArgumentException('Payment date must be YYYY-MM-DD.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT id, status, total, paid_total, balance_due FROM invoices WHERE id = :id AND business_id = :business_id LIMIT 1 FOR UPDATE'
            );
            $stmt->execute(['id' => $invoiceId, 'business_id' => $businessId]);
            $invoice = $stmt->fetch();

            if (!$invoice) {
                throw new RuntimeException('Invoice not found.');
            }
            if (!in_array($invoice['status'], ['sent', 'partially_paid'], true)) {
                throw new RuntimeException('Payments can only be recorded on sent or partially paid invoices.');
            }

            if ($this->money->compare($amountStr, (string) $invoice['balance_due'], MoneyService::MONEY_SCALE) > 0) {
                throw new InvalidArgumentException('Payment amount exceeds the remaining balance due.');
            }

            $ins = $this->pdo->prepare(
                "INSERT INTO payments (
                    business_id, invoice_id, amount, payment_date, method, transaction_ref, notes, status, recorded_by_user_id
                ) VALUES (
                    :business_id, :invoice_id, :amount, :payment_date, :method, :transaction_ref, :notes, 'recorded', :recorded_by
                )"
            );
            $ins->execute([
                'business_id' => $businessId,
                'invoice_id' => $invoiceId,
                'amount' => $amountStr,
                'payment_date' => trim($paymentDate),
                'method' => trim($method) ?: 'bank_transfer',
                'transaction_ref' => $transactionRef !== null ? trim($transactionRef) : null,
                'notes' => $notes !== null ? trim($notes) : null,
                'recorded_by' => $actorUserId,
            ]);
            $paymentId = (int) $this->pdo->lastInsertId();

            $newState = $this->recomputeInvoiceBalance($businessId, $invoiceId, (string) $invoice['total']);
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
            'payment.recorded',
            'payment',
            $paymentId,
            ['balance_due' => $invoice['balance_due'], 'status' => $invoice['status']],
            ['amount' => $amountStr, 'balance_due' => $newState['balance_due'], 'invoice_status' => $newState['status']]
        );

        return $paymentId;
    }

    public function voidPayment(
        int $businessId,
        int $paymentId,
        int $actorUserId,
        string $actorRole,
        string $reason
    ): void {
        $this->assertUserVerified($actorUserId);
        $this->entitlement->require($businessId, 'payments.void');

        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('Void reason is required.');
        }

        $nowStr = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        $this->pdo->beginTransaction();
        try {
            $payStmt = $this->pdo->prepare(
                'SELECT * FROM payments WHERE id = :id AND business_id = :business_id LIMIT 1 FOR UPDATE'
            );
            $payStmt->execute(['id' => $paymentId, 'business_id' => $businessId]);
            $payment = $payStmt->fetch();
            if (!$payment) {
                throw new RuntimeException('Payment not found.');
            }
            if ($payment['status'] === 'voided') {
                throw new RuntimeException('Payment is already voided.');
            }

            $invStmt = $this->pdo->prepare(
                'SELECT id, total, status FROM invoices WHERE id = :id AND business_id = :business_id LIMIT 1 FOR UPDATE'
            );
            $invStmt->execute(['id' => $payment['invoice_id'], 'business_id' => $businessId]);
            $invoice = $invStmt->fetch();
            if (!$invoice) {
                throw new RuntimeException('Parent invoice not found.');
            }

            $upd = $this->pdo->prepare(
                "UPDATE payments SET status = 'voided', voided_at = :now, void_reason = :reason WHERE id = :id AND business_id = :business_id"
            );
            $upd->execute([
                'now' => $nowStr,
                'reason' => $reason,
                'id' => $paymentId,
                'business_id' => $businessId,
            ]);

            $newState = $this->recomputeInvoiceBalance($businessId, (int) $invoice['id'], (string) $invoice['total']);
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
            'payment.voided',
            'payment',
            $paymentId,
            ['status' => 'recorded'],
            ['status' => 'voided', 'reason' => $reason, 'balance_due' => $newState['balance_due']]
        );
    }

    public function updatePaymentNotes(
        int $businessId,
        int $paymentId,
        int $actorUserId,
        string $actorRole,
        ?string $transactionRef,
        ?string $notes
    ): void {
        $this->assertUserVerified($actorUserId);
        $this->entitlement->require($businessId, 'payments.edit_notes');

        $stmt = $this->pdo->prepare(
            'SELECT id, transaction_ref, notes FROM payments WHERE id = :id AND business_id = :business_id LIMIT 1'
        );
        $stmt->execute(['id' => $paymentId, 'business_id' => $businessId]);
        $existing = $stmt->fetch();
        if (!$existing) {
            throw new RuntimeException('Payment not found.');
        }

        $newRef = $transactionRef !== null ? trim($transactionRef) : null;
        $newNotes = $notes !== null ? trim($notes) : null;

        $upd = $this->pdo->prepare(
            'UPDATE payments SET transaction_ref = :ref, notes = :notes WHERE id = :id AND business_id = :business_id'
        );
        $upd->execute([
            'ref' => $newRef,
            'notes' => $newNotes,
            'id' => $paymentId,
            'business_id' => $businessId,
        ]);

        $this->audit->record(
            $businessId,
            $actorUserId,
            $actorRole,
            'payment.updated',
            'payment',
            $paymentId,
            ['transaction_ref' => $existing['transaction_ref'], 'notes' => $existing['notes']],
            ['transaction_ref' => $newRef, 'notes' => $newNotes]
        );
    }

    /**
     * Recompute paid_total, balance_due, and invoice status strictly in BCMath.
     *
     * @return array{paid_total: string, balance_due: string, status: string}
     */
    private function recomputeInvoiceBalance(int $businessId, int $invoiceId, string $invoiceTotal): array
    {
        $sumStmt = $this->pdo->prepare(
            "SELECT amount FROM payments WHERE business_id = :business_id AND invoice_id = :invoice_id AND status = 'recorded'"
        );
        $sumStmt->execute(['business_id' => $businessId, 'invoice_id' => $invoiceId]);
        $rows = $sumStmt->fetchAll();

        $paidTotal = '0.00';
        foreach ($rows as $row) {
            $paidTotal = $this->money->add($paidTotal, (string) $row['amount'], MoneyService::MONEY_SCALE);
        }

        $balanceDue = $this->money->sub($invoiceTotal, $paidTotal, MoneyService::MONEY_SCALE);
        if ($this->money->isNegative($balanceDue, MoneyService::MONEY_SCALE)) {
            throw new RuntimeException('Invariant violation: balance_due became negative.');
        }

        $newStatus = $this->money->isZero($balanceDue, MoneyService::MONEY_SCALE)
            ? 'paid'
            : ($this->money->isZero($paidTotal, MoneyService::MONEY_SCALE) ? 'sent' : 'partially_paid');

        $upd = $this->pdo->prepare(
            'UPDATE invoices SET paid_total = :paid_total, balance_due = :balance_due, status = :status
             WHERE id = :id AND business_id = :business_id'
        );
        $upd->execute([
            'paid_total' => $paidTotal,
            'balance_due' => $balanceDue,
            'status' => $newStatus,
            'id' => $invoiceId,
            'business_id' => $businessId,
        ]);

        return [
            'paid_total' => $paidTotal,
            'balance_due' => $balanceDue,
            'status' => $newStatus,
        ];
    }

    private function assertUserVerified(int $userId): void
    {
        $stmt = $this->pdo->prepare('SELECT email_verified_at FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        if (!$row || empty($row['email_verified_at'])) {
            throw new RuntimeException('Email verification is required for payment operations.');
        }
    }
}
