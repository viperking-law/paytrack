<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Helpers\View;
use App\Models\InvoiceRepository;
use App\Models\ReminderRepository;
use App\Services\AuditService;
use App\Services\EmailService;
use App\Services\EntitlementService;
use App\Services\PdfService;
use App\Services\ReminderService;
use Throwable;

final class ReminderController extends BaseController
{
    private function makeService(\PDO $pdo): ReminderService
    {
        $logger = new Logger(dirname(__DIR__, 2) . '/storage/logs');
        return new ReminderService(
            $pdo,
            new EntitlementService($pdo),
            new InvoiceRepository($pdo),
            new ReminderRepository($pdo),
            new EmailService($logger),
            new AuditService($pdo)
        );
    }

    public function index(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $repo = new ReminderRepository($pdo);

        return View::render('reminders/index', [
            'title' => 'Payment Reminders — PayTrack',
            'schedules' => $repo->listSchedules($businessId),
            'templates' => $repo->listTemplates($businessId),
            'history' => $repo->listHistory($businessId),
            'flashes' => $this->pullFlashes(),
        ], 'layouts/app');
    }

    public function saveSchedule(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];

        try {
            $this->makeService($pdo)->configureSchedule(
                $businessId,
                (int) $_SESSION['user_id'],
                (string) ($_POST['stage_key'] ?? ''),
                (int) ($_POST['days_after_due'] ?? 0),
                !empty($_POST['is_active'])
            );
            $this->flash('success', 'Reminder schedule saved.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/reminders');
    }

    public function saveTemplate(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];

        try {
            $this->makeService($pdo)->configureTemplate(
                $businessId,
                (int) $_SESSION['user_id'],
                (string) ($_POST['stage_key'] ?? ''),
                (string) ($_POST['subject_template'] ?? ''),
                (string) ($_POST['body_template'] ?? '')
            );
            $this->flash('success', 'Reminder template saved.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/reminders');
    }

    /**
     * @param array<string, string> $params
     */
    public function sendManual(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $invoiceId = (int) ($params['id'] ?? 0);

        try {
            $this->makeService($pdo)->sendManualReminder(
                $businessId,
                $invoiceId,
                (int) $_SESSION['user_id'],
                (string) ($_SESSION['user_role'] ?? 'user'),
                'manual_' . gmdate('YmdHis')
            );
            $this->flash('success', 'Manual payment reminder sent.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/invoices/' . $invoiceId);
    }

    /**
     * @param array<string, string> $params
     */
    public function emailInvoice(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $invoiceId = (int) ($params['id'] ?? 0);

        try {
            $pdfService = new PdfService(
                $pdo,
                new InvoiceRepository($pdo),
                new EntitlementService($pdo),
                dirname(__DIR__, 2) . '/storage/invoices'
            );
            $this->makeService($pdo)->sendInvoiceWithPdf(
                $businessId,
                $invoiceId,
                (int) $_SESSION['user_id'],
                (string) ($_SESSION['user_role'] ?? 'user'),
                $pdfService
            );
            $this->flash('success', 'Invoice emailed with PDF attachment.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/invoices/' . $invoiceId);
    }
}
