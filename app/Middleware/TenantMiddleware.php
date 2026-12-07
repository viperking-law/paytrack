<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Database;

final class TenantMiddleware
{
    public function handle(callable $next): void
    {
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $businessId = (int) ($_SESSION['business_id'] ?? 0);

        if ($userId <= 0 || $businessId <= 0) {
            http_response_code(403);
            echo 'No active business selected.';
            return;
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT bm.role, bm.is_active AS member_active, b.account_status
             FROM business_members bm
             INNER JOIN businesses b ON b.id = bm.business_id
             WHERE bm.business_id = :business_id AND bm.user_id = :user_id
             LIMIT 1'
        );
        $stmt->execute([
            'business_id' => $businessId,
            'user_id' => $userId,
        ]);
        $row = $stmt->fetch();

        if (!$row || (int) $row['member_active'] !== 1) {
            http_response_code(403);
            echo 'Access denied for this business.';
            return;
        }

        if ($row['account_status'] === 'suspended') {
            http_response_code(403);
            echo 'This business account has been suspended. Please contact support.';
            return;
        }

        $_SESSION['business_role'] = (string) $row['role'];
        $next();
    }
}
