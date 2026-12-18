<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

final class ReminderRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listSchedules(int $businessId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM reminder_schedules WHERE business_id = :business_id ORDER BY days_after_due ASC, id ASC'
        );
        $stmt->execute(['business_id' => $businessId]);
        return $stmt->fetchAll();
    }

    public function upsertSchedule(int $businessId, string $stageKey, int $daysAfterDue, bool $isActive): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO reminder_schedules (business_id, stage_key, days_after_due, is_active)
             VALUES (:business_id, :stage_key, :days_after_due, :is_active)
             ON DUPLICATE KEY UPDATE days_after_due = VALUES(days_after_due), is_active = VALUES(is_active)'
        );
        $stmt->execute([
            'business_id' => $businessId,
            'stage_key' => trim($stageKey),
            'days_after_due' => $daysAfterDue,
            'is_active' => $isActive ? 1 : 0,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listTemplates(int $businessId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM reminder_templates WHERE business_id = :business_id ORDER BY stage_key ASC'
        );
        $stmt->execute(['business_id' => $businessId]);
        return $stmt->fetchAll();
    }

    public function upsertTemplate(int $businessId, string $stageKey, string $subject, string $body): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO reminder_templates (business_id, stage_key, subject_template, body_template)
             VALUES (:business_id, :stage_key, :subject, :body)
             ON DUPLICATE KEY UPDATE subject_template = VALUES(subject_template), body_template = VALUES(body_template)'
        );
        $stmt->execute([
            'business_id' => $businessId,
            'stage_key' => trim($stageKey),
            'subject' => trim($subject),
            'body' => trim($body),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listHistory(int $businessId, int $limit = 100): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.*, i.invoice_number
             FROM reminders r
             INNER JOIN invoices i ON i.id = r.invoice_id AND i.business_id = r.business_id
             WHERE r.business_id = :business_id
             ORDER BY r.id DESC
             LIMIT :lim'
        );
        $stmt->bindValue('business_id', $businessId, PDO::PARAM_INT);
        $stmt->bindValue('lim', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
