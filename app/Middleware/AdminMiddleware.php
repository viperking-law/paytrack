<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Database;

final class AdminMiddleware
{
    public function handle(callable $next): void
    {
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) {
            http_response_code(403);
            echo 'Forbidden';
            return;
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT id, role, is_active, sessions_valid_after FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch();

        $denied = false;
        if (!$user || (int) $user['is_active'] !== 1 || $user['role'] !== 'admin') {
            $denied = true;
        } elseif (!empty($user['sessions_valid_after'])) {
            $validAfter = strtotime((string) $user['sessions_valid_after'] . ' UTC');
            $loginAt = (int) ($_SESSION['_authenticated_at'] ?? 0);
            if ($validAfter !== false && $loginAt < $validAfter) {
                $denied = true;
            }
        }

        if ($denied) {
            $this->auditDenial($pdo, $userId, $user['role'] ?? 'unknown');
            http_response_code(403);
            echo 'Forbidden: Administrator access required.';
            return;
        }

        $next();
    }

    private function auditDenial(\PDO $pdo, int $userId, string $role): void
    {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO audit_logs (business_id, actor_user_id, actor_role, action, entity_type, entity_id, ip_address, user_agent)
                 VALUES (NULL, :user_id, :role, :action, :entity_type, :entity_id, :ip, :ua)'
            );
            $stmt->execute([
                'user_id' => $userId,
                'role' => $role,
                'action' => 'admin.access_denied',
                'entity_type' => 'admin_route',
                'entity_id' => null,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
                'ua' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 512),
            ]);
        } catch (\Throwable) {
            // Do not leak audit errors on 403 response
        }
    }
}
