<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Database;
use App\Services\EntitlementService;
use RuntimeException;

final class SubscriptionMiddleware
{
    public function __construct(private readonly string $feature = '')
    {
    }

    public function handle(callable $next): void
    {
        if ($this->feature === '') {
            $next();
            return;
        }

        $businessId = (int) ($_SESSION['business_id'] ?? 0);
        if ($businessId <= 0) {
            http_response_code(403);
            echo 'No active business selected.';
            return;
        }

        try {
            $service = new EntitlementService(Database::connection());
            $service->require($businessId, $this->feature);
        } catch (RuntimeException $e) {
            http_response_code(403);
            echo htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
            return;
        }

        $next();
    }
}
