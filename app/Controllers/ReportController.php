<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Helpers\View;
use App\Models\BusinessRepository;
use App\Services\EntitlementService;
use App\Services\MoneyService;
use App\Services\ReportService;
use Throwable;

final class ReportController extends BaseController
{
    public function index(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $business = (new BusinessRepository($pdo))->findById($businessId);
        $tz = (string) ($business['timezone'] ?? 'Europe/Amsterdam');

        $range = (string) ($_GET['range'] ?? 'this_month');
        $start = isset($_GET['start_date']) ? (string) $_GET['start_date'] : null;
        $end = isset($_GET['end_date']) ? (string) $_GET['end_date'] : null;

        $service = new ReportService($pdo, new MoneyService(), new EntitlementService($pdo));
        try {
            $summary = $service->generateSummary($businessId, $range, $tz, $start, $end);
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $summary = $service->generateSummary($businessId, 'this_month', $tz);
        }

        return View::render('reports/index', [
            'title' => 'Reports — PayTrack',
            'summary' => $summary,
            'flashes' => $this->pullFlashes(),
        ], 'layouts/app');
    }

    public function exportCsv(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $business = (new BusinessRepository($pdo))->findById($businessId);
        $tz = (string) ($business['timezone'] ?? 'Europe/Amsterdam');

        $range = (string) ($_GET['range'] ?? 'this_month');
        $start = isset($_GET['start_date']) ? (string) $_GET['start_date'] : null;
        $end = isset($_GET['end_date']) ? (string) $_GET['end_date'] : null;

        $service = new ReportService($pdo, new MoneyService(), new EntitlementService($pdo));
        $summary = $service->generateSummary($businessId, $range, $tz, $start, $end);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="paytrack-report-' . $summary['range'] . '.csv"');
        return $service->exportCsv($summary);
    }

    public function exportPdf(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $business = (new BusinessRepository($pdo))->findById($businessId) ?: [];
        $tz = (string) ($business['timezone'] ?? 'Europe/Amsterdam');

        $range = (string) ($_GET['range'] ?? 'this_month');
        $start = isset($_GET['start_date']) ? (string) $_GET['start_date'] : null;
        $end = isset($_GET['end_date']) ? (string) $_GET['end_date'] : null;

        $service = new ReportService($pdo, new MoneyService(), new EntitlementService($pdo));
        $summary = $service->generateSummary($businessId, $range, $tz, $start, $end);
        $bytes = $service->exportPdf($summary, $business);

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="paytrack-report-' . $summary['range'] . '.pdf"');
        return $bytes;
    }
}
