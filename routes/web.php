<?php

declare(strict_types=1);

use App\Controllers\Auth\AuthController;
use App\Controllers\Dashboard\DashboardController;
use App\Controllers\Settings\SettingsController;
use App\Controllers\Subscription\SubscriptionController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\EmailVerifiedMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\SessionMiddleware;
use App\Middleware\TenantMiddleware;

/** @var \App\Core\Router $router */

$guestChain = [SessionMiddleware::class, CsrfMiddleware::class, GuestMiddleware::class];
$authChain = [SessionMiddleware::class, CsrfMiddleware::class, AuthMiddleware::class];
$tenantChain = [SessionMiddleware::class, CsrfMiddleware::class, AuthMiddleware::class, TenantMiddleware::class];
$verifiedTenantChain = [SessionMiddleware::class, CsrfMiddleware::class, AuthMiddleware::class, EmailVerifiedMiddleware::class, TenantMiddleware::class];

$router->get('/', static function (): string {
    if (!empty($_SESSION['user_id'])) {
        header('Location: /dashboard');
        return '';
    }
    header('Location: /login');
    return '';
}, [SessionMiddleware::class]);

$router->get('/health', static function (): string {
    header('Content-Type: application/json; charset=utf-8');
    return json_encode(['status' => 'ok', 'app' => 'PayTrack'], JSON_THROW_ON_ERROR);
});

// Guest authentication routes
$router->get('/register', [AuthController::class, 'showRegister'], $guestChain);
$router->post('/register', [AuthController::class, 'register'], $guestChain);
$router->get('/login', [AuthController::class, 'showLogin'], $guestChain);
$router->post('/login', [AuthController::class, 'login'], $guestChain);
$router->get('/forgot-password', [AuthController::class, 'showForgotPassword'], $guestChain);
$router->post('/forgot-password', [AuthController::class, 'sendResetLink'], $guestChain);
$router->get('/reset-password', [AuthController::class, 'showResetPassword'], $guestChain);
$router->post('/reset-password', [AuthController::class, 'resetPassword'], $guestChain);

// Verification & logout
$router->get('/verify-email', [AuthController::class, 'showVerifyNotice'], $authChain);
$router->get('/verify-email/confirm', [AuthController::class, 'verifyConfirm'], [SessionMiddleware::class]);
$router->post('/verify-email/resend', [AuthController::class, 'resendVerification'], [SessionMiddleware::class, CsrfMiddleware::class]);
$router->post('/logout', [AuthController::class, 'logout'], $authChain);

// Dashboard
$router->get('/dashboard', [DashboardController::class, 'index'], $tenantChain);

// Profile (accessible to unverified users)
$router->get('/settings/profile', [SettingsController::class, 'showProfile'], $authChain);
$router->post('/settings/profile', [SettingsController::class, 'updateProfile'], $authChain);

// Business & VAT settings
$router->get('/settings/business', [SettingsController::class, 'showBusiness'], $tenantChain);
$router->post('/settings/business', [SettingsController::class, 'updateBusiness'], $verifiedTenantChain);
$router->get('/settings/vat', [SettingsController::class, 'showVatProfiles'], $tenantChain);
$router->post('/settings/vat', [SettingsController::class, 'createVatProfile'], $verifiedTenantChain);

// Subscription
$router->get('/subscription', [SubscriptionController::class, 'index'], $tenantChain);
$router->post('/subscription/renewal-request', [SubscriptionController::class, 'requestRenewal'], $tenantChain);
$router->post('/subscription/cancel', [SubscriptionController::class, 'cancel'], $tenantChain);
