<?php

declare(strict_types=1);

use App\Middleware\SessionMiddleware;

/** @var \App\Core\Router $router */

$router->get('/', static function (): string {
    return 'PayTrack Foundation Ready';
}, [SessionMiddleware::class]);

$router->get('/health', static function (): string {
    header('Content-Type: application/json; charset=utf-8');
    return json_encode(['status' => 'ok', 'app' => 'PayTrack'], JSON_THROW_ON_ERROR);
});
