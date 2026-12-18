<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use App\Core\Database;
use App\Helpers\Config;
use App\Helpers\View;
use App\Models\BusinessRepository;
use App\Models\SubscriptionRepository;
use App\Services\EntitlementService;
use App\Services\MoneyService;
use App\Services\ReportService;

final class DashboardController extends BaseController
{
    public function index(): string
    {
        $pdo = Database::connection();
        $businessId = (int) ($_SESSION['business_id'] ?? 0);

        $business = (new BusinessRepository($pdo))->findById($businessId);
        $subscription = (new SubscriptionRepository($pdo))->findLatestForBusiness($businessId);
        $entitlement = new EntitlementService($pdo);
        $state = $entitlement->evaluateState(
            $subscription,
            (string) ($business['account_status'] ?? 'active')
        );

        $reportSummary = null;
        if ($state !== EntitlementService::STATE_ACCOUNT_SUSPENDED) {
            try {
                $reportSummary = (new ReportService($pdo, new MoneyService(), $entitlement))->generateSummary(
                    $businessId,
                    'this_month',
                    (string) ($business['timezone'] ?? 'Europe/Amsterdam')
                );
            } catch (\Throwable) {
                $reportSummary = null;
            }
        }

        return View::render('dashboard/index', [
            'title' => 'Dashboard — PayTrack',
            'business' => $business,
            'subscription' => $subscription,
            'subscriptionState' => $state,
            'reportSummary' => $reportSummary,
            'supportEmail' => (string) Config::get('app.support_email', 'support@paytrack.local'),
            'isVerified' => !empty($_SESSION['email_verified_at']),
            'flashes' => $this->pullFlashes(),
        ], 'layouts/app');
    }
}
