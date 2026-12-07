<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Helpers\Csrf;

final class CsrfMiddleware
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function handle(callable $next): void
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (in_array($method, self::SAFE_METHODS, true)) {
            $next();
            return;
        }

        $submitted = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (!Csrf::validate(is_string($submitted) ? $submitted : null)) {
            http_response_code(419);
            echo 'Invalid or missing CSRF token.';
            return;
        }

        $next();
    }
}
