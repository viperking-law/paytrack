<?php

declare(strict_types=1);

use App\Controllers\Admin\AdminController;
use App\Middleware\AdminMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\SessionMiddleware;

/** @var \App\Core\Router $router */

$adminChain = [
    SessionMiddleware::class,
    CsrfMiddleware::class,
    AuthMiddleware::class,
    AdminMiddleware::class,
];

$router->get('/admin', [AdminController::class, 'dashboard'], $adminChain);
$router->get('/admin/businesses', [AdminController::class, 'businesses'], $adminChain);
$router->get('/admin/businesses/{id}', [AdminController::class, 'showBusiness'], $adminChain);
$router->post('/admin/businesses/{id}/assign-plan', [AdminController::class, 'assignPlan'], $adminChain);
$router->post('/admin/businesses/{id}/update-dates', [AdminController::class, 'updateDates'], $adminChain);
$router->post('/admin/businesses/{id}/subscription-suspend', [AdminController::class, 'suspendSubscription'], $adminChain);
$router->post('/admin/businesses/{id}/subscription-reactivate', [AdminController::class, 'reactivateSubscription'], $adminChain);
$router->post('/admin/businesses/{id}/account-suspend', [AdminController::class, 'suspendAccount'], $adminChain);
$router->post('/admin/businesses/{id}/account-reactivate', [AdminController::class, 'reactivateAccount'], $adminChain);
$router->get('/admin/audit-logs', [AdminController::class, 'auditLogs'], $adminChain);
