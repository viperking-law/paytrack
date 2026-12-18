<?php

declare(strict_types=1);

namespace App\Middleware;

final class GuestMiddleware
{
    public function handle(callable $next): void
    {
        if (!empty($_SESSION['user_id'])) {
            $target = (($_SESSION['user_role'] ?? 'user') === 'admin' && empty($_SESSION['business_id']))
                ? '/admin'
                : '/dashboard';
            header('Location: ' . $target);
            return;
        }

        $next();
    }
}
