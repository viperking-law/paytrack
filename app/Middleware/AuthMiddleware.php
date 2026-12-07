<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Database;

final class AuthMiddleware
{
    public function handle(callable $next): void
    {
        $userId = $_SESSION['user_id'] ?? null;
        if (!is_int($userId) && !ctype_digit((string) $userId)) {
            header('Location: /login');
            return;
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT id, role, is_active, email_verified_at, sessions_valid_after FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => (int) $userId]);
        $user = $stmt->fetch();

        if (!$user || (int) $user['is_active'] !== 1) {
            $_SESSION = [];
            session_destroy();
            header('Location: /login');
            return;
        }

        if (!empty($user['sessions_valid_after'])) {
            $validAfter = strtotime((string) $user['sessions_valid_after'] . ' UTC');
            $loginAt = (int) ($_SESSION['_authenticated_at'] ?? 0);
            if ($validAfter !== false && $loginAt < $validAfter) {
                $_SESSION = [];
                session_destroy();
                header('Location: /login');
                return;
            }
        }

        $_SESSION['user_role'] = (string) $user['role'];
        $_SESSION['email_verified_at'] = $user['email_verified_at'];

        $next();
    }
}
