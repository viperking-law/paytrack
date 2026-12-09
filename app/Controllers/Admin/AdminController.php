<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Core\Database;
use App\Helpers\View;
use App\Models\AdminRepository;
use App\Models\SubscriptionRepository;
use App\Services\AdminService;
use App\Services\AuditService;
use App\Services\EntitlementService;
use Throwable;

final class AdminController extends BaseController
{
    public function dashboard(): string
    {
        $pdo = Database::connection();
        $repo = new AdminRepository($pdo);

        return View::render('admin/dashboard', [
            'title' => 'Admin Dashboard — PayTrack',
            'stats' => $repo->getDashboardStats(),
            'pendingRenewals' => $repo->listPendingRenewalRequests(),
            'flashes' => $this->pullFlashes(),
        ], 'layouts/admin');
    }

    public function businesses(): string
    {
        $pdo = Database::connection();
        $query = (string) ($_GET['q'] ?? '');
        $businesses = (new AdminRepository($pdo))->searchBusinesses($query);

        return View::render('admin/businesses', [
            'title' => 'Businesses — PayTrack Admin',
            'query' => $query,
            'businesses' => $businesses,
            'flashes' => $this->pullFlashes(),
        ], 'layouts/admin');
    }

    /**
     * @param array<string, string> $params
     */
    public function showBusiness(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) ($params['id'] ?? 0);
        $adminRepo = new AdminRepository($pdo);
        $subRepo = new SubscriptionRepository($pdo);

        $business = $adminRepo->findBusinessProfile($businessId);
        if ($business === null) {
            http_response_code(404);
            return 'Business not found.';
        }

        $subscription = $subRepo->findLatestForBusiness($businessId);
        $effectiveState = (new EntitlementService($pdo))->evaluateState(
            $subscription,
            (string) $business['account_status']
        );

        return View::render('admin/business_show', [
            'title' => 'Business: ' . $business['name'] . ' — PayTrack Admin',
            'business' => $business,
            'members' => $adminRepo->listBusinessMembers($businessId),
            'subscription' => $subscription,
            'effectiveState' => $effectiveState,
            'plans' => $subRepo->listAllPlans(),
            'history' => $adminRepo->listSubscriptionHistory($businessId),
            'auditLogs' => $adminRepo->listAuditLogs($businessId, 50),
            'flashes' => $this->pullFlashes(),
        ], 'layouts/admin');
    }

    /**
     * @param array<string, string> $params
     */
    public function assignPlan(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) ($params['id'] ?? 0);
        $service = new AdminService($pdo, new AuditService($pdo));

        try {
            $service->assignPlan(
                (int) $_SESSION['user_id'],
                $businessId,
                (int) ($_POST['plan_id'] ?? 0),
                (string) ($_POST['starts_at'] ?? ''),
                (string) ($_POST['ends_at'] ?? ''),
                isset($_POST['notes']) ? (string) $_POST['notes'] : null
            );
            $this->flash('success', 'Subscription plan assigned.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/admin/businesses/' . $businessId);
    }

    /**
     * @param array<string, string> $params
     */
    public function updateDates(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) ($params['id'] ?? 0);
        $service = new AdminService($pdo, new AuditService($pdo));

        try {
            $service->updateSubscriptionDates(
                (int) $_SESSION['user_id'],
                $businessId,
                (string) ($_POST['starts_at'] ?? ''),
                (string) ($_POST['ends_at'] ?? ''),
                isset($_POST['notes']) ? (string) $_POST['notes'] : null
            );
            $this->flash('success', 'Subscription dates updated.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/admin/businesses/' . $businessId);
    }

    /**
     * @param array<string, string> $params
     */
    public function suspendSubscription(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) ($params['id'] ?? 0);
        $service = new AdminService($pdo, new AuditService($pdo));

        try {
            $service->suspendSubscription((int) $_SESSION['user_id'], $businessId, (string) ($_POST['reason'] ?? ''));
            $this->flash('warning', 'Subscription suspended.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/admin/businesses/' . $businessId);
    }

    /**
     * @param array<string, string> $params
     */
    public function reactivateSubscription(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) ($params['id'] ?? 0);
        $service = new AdminService($pdo, new AuditService($pdo));

        try {
            $service->reactivateSubscription((int) $_SESSION['user_id'], $businessId);
            $this->flash('success', 'Subscription reactivated.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/admin/businesses/' . $businessId);
    }

    /**
     * @param array<string, string> $params
     */
    public function suspendAccount(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) ($params['id'] ?? 0);
        $service = new AdminService($pdo, new AuditService($pdo));

        try {
            $service->suspendAccount((int) $_SESSION['user_id'], $businessId, (string) ($_POST['reason'] ?? ''));
            $this->flash('warning', 'Business account suspended.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/admin/businesses/' . $businessId);
    }

    /**
     * @param array<string, string> $params
     */
    public function reactivateAccount(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) ($params['id'] ?? 0);
        $service = new AdminService($pdo, new AuditService($pdo));

        try {
            $service->reactivateAccount((int) $_SESSION['user_id'], $businessId);
            $this->flash('success', 'Business account reactivated.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/admin/businesses/' . $businessId);
    }

    public function auditLogs(): string
    {
        $pdo = Database::connection();
        $logs = (new AdminRepository($pdo))->listAuditLogs(null, 150);

        return View::render('admin/audit_logs', [
            'title' => 'Audit Logs — PayTrack Admin',
            'auditLogs' => $logs,
            'flashes' => $this->pullFlashes(),
        ], 'layouts/admin');
    }
}
