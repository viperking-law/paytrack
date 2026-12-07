<?php

declare(strict_types=1);

use App\Helpers\Env;

return [
    'name' => Env::get('SESSION_NAME', 'paytrack_session'),
    'cookie_httponly' => true,
    'cookie_secure' => Env::bool('SESSION_SECURE', false),
    'cookie_samesite' => 'Lax',
    'user_idle_timeout_seconds' => 1800,     // 30 minutes
    'admin_idle_timeout_seconds' => 900,     // 15 minutes
    'absolute_timeout_seconds' => 43200,     // 12 hours
];
