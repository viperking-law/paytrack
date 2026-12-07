<?php

declare(strict_types=1);

use App\Helpers\Env;

return [
    'host' => Env::get('MAIL_HOST', '127.0.0.1'),
    'port' => (int) Env::get('MAIL_PORT', '1025'),
    'username' => Env::get('MAIL_USERNAME', ''),
    'password' => Env::get('MAIL_PASSWORD', ''),
    'encryption' => Env::get('MAIL_ENCRYPTION', ''),
    'from_address' => Env::get('MAIL_FROM_ADDRESS', 'noreply@paytrack.local'),
    'from_name' => Env::get('MAIL_FROM_NAME', 'PayTrack'),
];
