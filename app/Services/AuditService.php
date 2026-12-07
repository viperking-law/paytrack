<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Redactor;
use PDO;

final class AuditService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Append an immutable audit log entry with sensitive fields redacted.
     *
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    public function record(
        ?int $businessId,
        ?int $actorUserId,
        ?string $actorRole,
        string $action,
        string $entityType,
        ?int $entityId = null,
        ?array $before = null,
        ?array $after = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): void {
        $beforeJson = $before !== null
            ? json_encode(Redactor::redact($before), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;
        $afterJson = $after !== null
            ? json_encode(Redactor::redact($after), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;

        $stmt = $this->pdo->prepare(
            'INSERT INTO audit_logs (
                business_id, actor_user_id, actor_role, action, entity_type, entity_id,
                before_values, after_values, ip_address, user_agent
            ) VALUES (
                :business_id, :actor_user_id, :actor_role, :action, :entity_type, :entity_id,
                :before_values, :after_values, :ip_address, :user_agent
            )'
        );

        $stmt->execute([
            'business_id' => $businessId,
            'actor_user_id' => $actorUserId,
            'actor_role' => $actorRole,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'before_values' => $beforeJson,
            'after_values' => $afterJson,
            'ip_address' => $ipAddress ?? ($_SERVER['REMOTE_ADDR'] ?? null),
            'user_agent' => $userAgent ?? (isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 512) : null),
        ]);
    }
}
