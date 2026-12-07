<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Helpers\Config;

final class SessionMiddleware
{
    public function handle(callable $next): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['SERVER_PORT'] ?? null) === '443');

            $secure = (bool) Config::get('session.cookie_secure', false) || $isHttps;

            session_name((string) Config::get('session.name', 'paytrack_session'));
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => $secure,
                'httponly' => (bool) Config::get('session.cookie_httponly', true),
                'samesite' => (string) Config::get('session.cookie_samesite', 'Lax'),
            ]);
            session_start();
        }

        $now = time();

        // Enforce absolute session timeout (12 hours)
        $createdAt = $_SESSION['_created_at'] ?? null;
        $absoluteLimit = (int) Config::get('session.absolute_timeout_seconds', 43200);
        if (is_int($createdAt) && ($now - $createdAt) > $absoluteLimit) {
            $this->destroySession();
            header('Location: /login?expired=1');
            return;
        }

        // Enforce idle timeout (15 min for admin, 30 min for user)
        $lastActivity = $_SESSION['_last_activity_at'] ?? null;
        $isAdmin = ($_SESSION['user_role'] ?? 'user') === 'admin';
        $idleLimit = $isAdmin
            ? (int) Config::get('session.admin_idle_timeout_seconds', 900)
            : (int) Config::get('session.user_idle_timeout_seconds', 1800);

        if (is_int($lastActivity) && ($now - $lastActivity) > $idleLimit) {
            $this->destroySession();
            header('Location: /login?timeout=1');
            return;
        }

        if (!isset($_SESSION['_created_at'])) {
            $_SESSION['_created_at'] = $now;
        }
        $_SESSION['_last_activity_at'] = $now;

        $next();
    }

    private function destroySession(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}
