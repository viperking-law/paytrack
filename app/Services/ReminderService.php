<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\InvoiceRepository;
use App\Models\ReminderRepository;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

final class ReminderService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly EntitlementService $entitlement,
        private readonly InvoiceRepository $invoices,
        private readonly ReminderRepository $reminders,
        private readonly EmailService $emailService,
        private readonly AuditService $audit
    ) {
    }

    public function sendInvoiceWithPdf(
        int $businessId,
        int $invoiceId,
        int $actorUserId,
        string $actorRole,
        PdfService $pdfService
    ): void {
        $this->assertUserVerified($actorUserId);
        $this->entitlement->require($businessId, 'invoices.pdf');

        $invoice = $this->invoices->findForBusiness($businessId, $invoiceId);
        if (!$invoice || $invoice['status'] === 'draft' || $invoice['status'] === 'cancelled') {
            throw new RuntimeException('Only issued active invoices can be emailed.');
        }

        $email = trim((string) ($invoice['customer_email'] ?? ''));
        if ($email === '') {
            throw new RuntimeException('Customer has no email address configured.');
        }

        $pdfBytes = $pdfService->getInvoicePdfBytes($businessId, $invoiceId);
        $this->emailService->sendInvoiceEmail(
            $email,
            (string) $invoice['customer_name'],
            (string) $invoice['invoice_number'],
            $pdfBytes,
            '€' . (string) $invoice['total']
        );

        $this->audit->record(
            $businessId,
            $actorUserId,
            $actorRole,
            'invoice.emailed',
            'invoice',
            $invoiceId,
            null,
            ['recipient' => $email, 'invoice_number' => $invoice['invoice_number']]
        );
    }

    public function sendManualReminder(
        int $businessId,
        int $invoiceId,
        int $actorUserId,
        string $actorRole,
        string $stageKey = 'manual'
    ): int {
        $this->assertUserVerified($actorUserId);
        $this->entitlement->require($businessId, 'reminders.manual');

        $invoice = $this->invoices->findForBusiness($businessId, $invoiceId);
        if (!$invoice || !in_array($invoice['status'], ['sent', 'partially_paid'], true)) {
            throw new RuntimeException('Reminders can only be sent for unpaid issued invoices.');
        }

        $email = trim((string) ($invoice['customer_email'] ?? ''));
        if ($email === '') {
            throw new RuntimeException('Customer has no email address.');
        }

        $subject = "Payment reminder: Invoice {$invoice['invoice_number']}";
        $body = "Hello {$invoice['customer_name']},\n\n"
            . "This is a reminder that invoice {$invoice['invoice_number']} has an outstanding balance of €{$invoice['balance_due']} (due {$invoice['due_date']}).\n\n"
            . "Please arrange payment at your earliest convenience.\n";

        $reminderId = $this->claimAndSend($businessId, $invoiceId, $stageKey, 'manual', $email, $subject, $body);

        $this->audit->record(
            $businessId,
            $actorUserId,
            $actorRole,
            'reminder.manual_sent',
            'reminder',
            $reminderId,
            null,
            ['invoice_id' => $invoiceId, 'stage_key' => $stageKey]
        );

        return $reminderId;
    }

    public function configureSchedule(
        int $businessId,
        int $actorUserId,
        string $stageKey,
        int $daysAfterDue,
        bool $isActive
    ): void {
        $this->assertUserVerified($actorUserId);
        $this->entitlement->require($businessId, 'reminders.scheduled');

        $stageKey = trim($stageKey);
        if ($stageKey === '' || $daysAfterDue < 0) {
            throw new InvalidArgumentException('Valid stage key and non-negative days after due are required.');
        }

        $this->reminders->upsertSchedule($businessId, $stageKey, $daysAfterDue, $isActive);
    }

    public function configureTemplate(
        int $businessId,
        int $actorUserId,
        string $stageKey,
        string $subject,
        string $body
    ): void {
        $this->assertUserVerified($actorUserId);
        $this->entitlement->require($businessId, 'reminders.advanced');

        if (trim($stageKey) === '' || trim($subject) === '' || trim($body) === '') {
            throw new InvalidArgumentException('Stage key, subject, and body are required.');
        }

        $this->reminders->upsertTemplate($businessId, $stageKey, $subject, $body);
    }

    /**
     * Cron processor: claims before sending, blocks Starter/expired/suspended via EntitlementService.
     *
     * @return array{sent: int, skipped_entitlement: int, skipped_duplicate: int}
     */
    public function processScheduledReminders(?DateTimeImmutable $nowUtc = null): array
    {
        $utc = new DateTimeZone('UTC');
        $now = ($nowUtc ?? new DateTimeImmutable('now', $utc))->setTimezone($utc);

        $sent = 0;
        $skippedEntitlement = 0;
        $skippedDuplicate = 0;

        $businesses = $this->pdo->query(
            "SELECT DISTINCT b.id, b.timezone
             FROM businesses b
             INNER JOIN reminder_schedules rs ON rs.business_id = b.id AND rs.is_active = 1
             WHERE b.account_status = 'active'"
        )->fetchAll();

        foreach ($businesses as $biz) {
            $businessId = (int) $biz['id'];
            try {
                $this->entitlement->require($businessId, 'reminders.scheduled', $now);
            } catch (RuntimeException) {
                $skippedEntitlement++;
                continue;
            }

            $bizTz = new DateTimeZone((string) ($biz['timezone'] ?? 'Europe/Amsterdam'));
            $todayLocal = $now->setTimezone($bizTz)->format('Y-m-d');

            $schedules = $this->reminders->listSchedules($businessId);
            $templatesByStage = [];
            foreach ($this->reminders->listTemplates($businessId) as $tpl) {
                $templatesByStage[(string) $tpl['stage_key']] = $tpl;
            }

            $invStmt = $this->pdo->prepare(
                "SELECT i.*, c.name AS customer_name, c.email AS customer_email
                 FROM invoices i
                 INNER JOIN customers c ON c.id = i.customer_id AND c.business_id = i.business_id
                 WHERE i.business_id = :business_id
                   AND i.status IN ('sent', 'partially_paid')
                   AND i.balance_due > 0.00
                   AND i.due_date IS NOT NULL
                   AND c.email IS NOT NULL AND c.email <> ''"
            );
            $invStmt->execute(['business_id' => $businessId]);
            $candidates = $invStmt->fetchAll();

            foreach ($schedules as $sched) {
                if ((int) $sched['is_active'] !== 1) {
                    continue;
                }
                $stageKey = (string) $sched['stage_key'];
                $daysAfterDue = (int) $sched['days_after_due'];

                foreach ($candidates as $inv) {
                    $triggerDate = (new DateTimeImmutable((string) $inv['due_date'], $bizTz))
                        ->modify("+{$daysAfterDue} days")
                        ->format('Y-m-d');

                    if ($todayLocal < $triggerDate) {
                        continue;
                    }

                    $tpl = $templatesByStage[$stageKey] ?? null;
                    $subject = $tpl
                        ? str_replace(['{invoice_number}', '{balance_due}'], [(string) $inv['invoice_number'], (string) $inv['balance_due']], (string) $tpl['subject_template'])
                        : "Payment reminder ({$stageKey}): Invoice {$inv['invoice_number']}";
                    $body = $tpl
                        ? str_replace(['{customer_name}', '{invoice_number}', '{balance_due}', '{due_date}'], [(string) $inv['customer_name'], (string) $inv['invoice_number'], (string) $inv['balance_due'], (string) $inv['due_date']], (string) $tpl['body_template'])
                        : "Hello {$inv['customer_name']},\n\nInvoice {$inv['invoice_number']} (€{$inv['balance_due']}) was due on {$inv['due_date']}.\n";

                    try {
                        $this->claimAndSend(
                            $businessId,
                            (int) $inv['id'],
                            $stageKey,
                            'scheduled',
                            (string) $inv['customer_email'],
                            $subject,
                            $body
                        );
                        $sent++;
                    } catch (RuntimeException) {
                        $skippedDuplicate++;
                    }
                }
            }
        }

        return [
            'sent' => $sent,
            'skipped_entitlement' => $skippedEntitlement,
            'skipped_duplicate' => $skippedDuplicate,
        ];
    }

    private function claimAndSend(
        int $businessId,
        int $invoiceId,
        string $stageKey,
        string $triggerType,
        string $recipientEmail,
        string $subject,
        string $body
    ): int {
        $this->pdo->beginTransaction();
        try {
            // Re-verify subscription row inside transaction for scheduled sends
            if ($triggerType === 'scheduled') {
                $subLock = $this->pdo->prepare(
                    'SELECT id FROM subscriptions WHERE business_id = :biz ORDER BY id DESC LIMIT 1 FOR UPDATE'
                );
                $subLock->execute(['biz' => $businessId]);
                $subLock->fetch();
                $this->entitlement->require($businessId, 'reminders.scheduled');
            }

            $chk = $this->pdo->prepare(
                'SELECT id FROM reminders WHERE invoice_id = :invoice_id AND stage_key = :stage_key LIMIT 1 FOR UPDATE'
            );
            $chk->execute(['invoice_id' => $invoiceId, 'stage_key' => $stageKey]);
            if ($chk->fetch()) {
                throw new RuntimeException('Reminder already claimed or sent for this invoice and stage.');
            }

            $ins = $this->pdo->prepare(
                "INSERT INTO reminders (business_id, invoice_id, stage_key, trigger_type, status, recipient_email, subject)
                 VALUES (:business_id, :invoice_id, :stage_key, :trigger_type, 'claimed', :recipient_email, :subject)"
            );
            $ins->execute([
                'business_id' => $businessId,
                'invoice_id' => $invoiceId,
                'stage_key' => $stageKey,
                'trigger_type' => $triggerType,
                'recipient_email' => $recipientEmail,
                'subject' => $subject,
            ]);
            $reminderId = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        try {
            $this->emailService->sendReminderEmail($recipientEmail, '', $subject, $body, [
                'invoice_id' => $invoiceId,
                'stage_key' => $stageKey,
            ]);

            $upd = $this->pdo->prepare(
                "UPDATE reminders SET status = 'sent', sent_at = UTC_TIMESTAMP() WHERE id = :id"
            );
            $upd->execute(['id' => $reminderId]);
        } catch (Throwable $e) {
            $upd = $this->pdo->prepare(
                "UPDATE reminders SET status = 'failed', error_message = :err WHERE id = :id"
            );
            $upd->execute(['err' => substr($e->getMessage(), 0, 500), 'id' => $reminderId]);
            throw $e;
        }

        return $reminderId;
    }

    private function assertUserVerified(int $userId): void
    {
        $stmt = $this->pdo->prepare('SELECT email_verified_at FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        if (!$row || empty($row['email_verified_at'])) {
            throw new RuntimeException('Email verification is required for reminder operations.');
        }
    }
}
