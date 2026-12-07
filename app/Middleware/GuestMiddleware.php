<?php

declare(strict_types=1);

namespace App\Middleware;

final class GuestMiddleware
{
    public function handle(callable $next): void
    {
        if (!empty($_SESSION['user_id'])) {
            header('Location: /dashboard');
            return;
        }

        $next();
    }
}
