<?php

declare(strict_types=1);

namespace App\Middleware;

final class EmailVerifiedMiddleware
{
    public function handle(callable $next): void
    {
        if (empty($_SESSION['email_verified_at'])) {
            http_response_code(403);
            header('Location: /verify-email');
            return;
        }

        $next();
    }
}
