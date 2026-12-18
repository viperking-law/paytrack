<?php

declare(strict_types=1);

use App\Controllers\Auth\AuthController;
use App\Controllers\CustomerController;
use App\Controllers\Dashboard\DashboardController;
use App\Controllers\InvoiceController;
use App\Controllers\PaymentController;
use App\Controllers\ReminderController;
use App\Controllers\ReportController;
use App\Controllers\Settings\SettingsController;
use App\Controllers\Subscription\SubscriptionController;
use App\Controllers\UploadController;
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
        $target = (($_SESSION['user_role'] ?? 'user') === 'admin' && empty($_SESSION['business_id']))
            ? '/admin'
            : '/dashboard';
        header('Location: ' . $target);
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

// Customers
$router->get('/customers', [CustomerController::class, 'index'], $tenantChain);
$router->get('/customers/new', [CustomerController::class, 'create'], $verifiedTenantChain);
$router->post('/customers', [CustomerController::class, 'store'], $verifiedTenantChain);
$router->get('/customers/{id}/edit', [CustomerController::class, 'edit'], $tenantChain);
$router->post('/customers/{id}/update', [CustomerController::class, 'update'], $verifiedTenantChain);

// Invoices
$router->get('/invoices', [InvoiceController::class, 'index'], $tenantChain);
$router->get('/invoices/new', [InvoiceController::class, 'create'], $verifiedTenantChain);
$router->post('/invoices', [InvoiceController::class, 'store'], $verifiedTenantChain);
$router->get('/invoices/{id}', [InvoiceController::class, 'show'], $tenantChain);
$router->get('/invoices/{id}/edit', [InvoiceController::class, 'edit'], $verifiedTenantChain);
$router->post('/invoices/{id}/update', [InvoiceController::class, 'update'], $verifiedTenantChain);
$router->post('/invoices/{id}/issue', [InvoiceController::class, 'issue'], $verifiedTenantChain);
$router->post('/invoices/{id}/duplicate', [InvoiceController::class, 'duplicate'], $verifiedTenantChain);
$router->post('/invoices/{id}/cancel', [InvoiceController::class, 'cancel'], $verifiedTenantChain);
$router->get('/invoices/{id}/pdf', [InvoiceController::class, 'downloadPdf'], $tenantChain);

// Payments
$router->get('/payments', [PaymentController::class, 'index'], $tenantChain);
$router->post('/invoices/{id}/payments', [PaymentController::class, 'storeForInvoice'], $verifiedTenantChain);
$router->post('/payments/{id}/void', [PaymentController::class, 'void'], $verifiedTenantChain);
$router->post('/payments/{id}/notes', [PaymentController::class, 'updateNotes'], $verifiedTenantChain);

// Reminders & Invoice Email
$router->get('/reminders', [ReminderController::class, 'index'], $tenantChain);
$router->post('/reminders/schedule', [ReminderController::class, 'saveSchedule'], $verifiedTenantChain);
$router->post('/reminders/template', [ReminderController::class, 'saveTemplate'], $verifiedTenantChain);
$router->post('/invoices/{id}/remind', [ReminderController::class, 'sendManual'], $verifiedTenantChain);
$router->post('/invoices/{id}/email', [ReminderController::class, 'emailInvoice'], $verifiedTenantChain);

// Reports
$router->get('/reports', [ReportController::class, 'index'], $tenantChain);
$router->get('/reports/export/csv', [ReportController::class, 'exportCsv'], $tenantChain);
$router->get('/reports/export/pdf', [ReportController::class, 'exportPdf'], $tenantChain);

// Uploads
$router->get('/uploads', [UploadController::class, 'index'], $tenantChain);
$router->post('/uploads', [UploadController::class, 'store'], $verifiedTenantChain);
$router->get('/uploads/{id}', [UploadController::class, 'download'], $tenantChain);
