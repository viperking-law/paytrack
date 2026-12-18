<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Helpers\View;
use App\Models\PaymentRepository;
use App\Services\AuditService;
use App\Services\EntitlementService;
use App\Services\MoneyService;
use App\Services\PaymentService;
use Throwable;

final class PaymentController extends BaseController
{
    public function index(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $payments = (new PaymentRepository($pdo))->listForBusiness($businessId);

        return View::render('payments/index', [
            'title' => 'Payments — PayTrack',
            'payments' => $payments,
            'flashes' => $this->pullFlashes(),
        ], 'layouts/app');
    }

    /**
     * @param array<string, string> $params
     */
    public function storeForInvoice(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $invoiceId = (int) ($params['id'] ?? 0);
        $service = new PaymentService($pdo, new MoneyService(), new EntitlementService($pdo), new AuditService($pdo));

        try {
            $service->recordPayment(
                $businessId,
                $invoiceId,
                (int) $_SESSION['user_id'],
                (string) ($_SESSION['user_role'] ?? 'user'),
                (string) ($_POST['amount'] ?? ''),
                (string) ($_POST['payment_date'] ?? ''),
                (string) ($_POST['method'] ?? 'bank_transfer'),
                isset($_POST['transaction_ref']) ? (string) $_POST['transaction_ref'] : null,
                isset($_POST['notes']) ? (string) $_POST['notes'] : null
            );
            $this->flash('success', 'Payment recorded.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/invoices/' . $invoiceId);
    }

    /**
     * @param array<string, string> $params
     */
    public function void(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $paymentId = (int) ($params['id'] ?? 0);
        $invoiceId = (int) ($_POST['invoice_id'] ?? 0);
        $service = new PaymentService($pdo, new MoneyService(), new EntitlementService($pdo), new AuditService($pdo));

        try {
            $service->voidPayment(
                $businessId,
                $paymentId,
                (int) $_SESSION['user_id'],
                (string) ($_SESSION['user_role'] ?? 'user'),
                (string) ($_POST['reason'] ?? '')
            );
            $this->flash('info', 'Payment voided.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect($invoiceId > 0 ? '/invoices/' . $invoiceId : '/payments');
    }

    /**
     * @param array<string, string> $params
     */
    public function updateNotes(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $paymentId = (int) ($params['id'] ?? 0);
        $invoiceId = (int) ($_POST['invoice_id'] ?? 0);
        $service = new PaymentService($pdo, new MoneyService(), new EntitlementService($pdo), new AuditService($pdo));

        try {
            $service->updatePaymentNotes(
                $businessId,
                $paymentId,
                (int) $_SESSION['user_id'],
                (string) ($_SESSION['user_role'] ?? 'user'),
                isset($_POST['transaction_ref']) ? (string) $_POST['transaction_ref'] : null,
                isset($_POST['notes']) ? (string) $_POST['notes'] : null
            );
            $this->flash('success', 'Payment notes updated.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect($invoiceId > 0 ? '/invoices/' . $invoiceId : '/payments');
    }
}
