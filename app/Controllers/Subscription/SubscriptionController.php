<?php

declare(strict_types=1);

namespace App\Controllers\Subscription;

use App\Controllers\BaseController;
use App\Core\Database;
use App\Helpers\Config;
use App\Helpers\View;
use App\Models\BusinessRepository;
use App\Models\SubscriptionRepository;
use App\Services\AuditService;
use App\Services\EntitlementService;
use App\Services\SubscriptionService;
use Throwable;

final class SubscriptionController extends BaseController
{
    public function index(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];

        $business = (new BusinessRepository($pdo))->findById($businessId);
        $repo = new SubscriptionRepository($pdo);
        $subscription = $repo->findLatestForBusiness($businessId);
        $plans = $repo->listAllPlans();
        $requests = $repo->listRenewalRequestsForBusiness($businessId);

        $state = (new EntitlementService($pdo))->evaluateState(
            $subscription,
            (string) ($business['account_status'] ?? 'active')
        );

        return View::render('subscription/index', [
            'title' => 'Subscription — PayTrack',
            'subscription' => $subscription,
            'subscriptionState' => $state,
            'plans' => $plans,
            'renewalRequests' => $requests,
            'supportEmail' => (string) Config::get('app.support_email', 'support@paytrack.local'),
            'flashes' => $this->pullFlashes(),
        ], 'layouts/app');
    }

    public function requestRenewal(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $service = new SubscriptionService($pdo, new SubscriptionRepository($pdo), new AuditService($pdo));

        try {
            $service->requestRenewal(
                $businessId,
                (int) $_SESSION['user_id'],
                (string) ($_SESSION['user_role'] ?? 'user'),
                (int) ($_POST['requested_plan_id'] ?? 0),
                isset($_POST['message']) ? (string) $_POST['message'] : null
            );
            $this->flash('success', 'Renewal request submitted to administrators.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/subscription');
    }

    public function cancel(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $service = new SubscriptionService($pdo, new SubscriptionRepository($pdo), new AuditService($pdo));

        try {
            $service->cancelAtPeriodEnd(
                $businessId,
                (int) $_SESSION['user_id'],
                (string) ($_SESSION['user_role'] ?? 'user')
            );
            $this->flash('info', 'Your subscription will remain active until the end of the current period.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/subscription');
    }
}
