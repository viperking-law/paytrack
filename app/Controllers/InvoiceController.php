<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Helpers\View;
use App\Models\BusinessRepository;
use App\Models\CustomerRepository;
use App\Models\InvoiceRepository;
use App\Models\PaymentRepository;
use App\Models\VatProfileRepository;
use App\Services\AuditService;
use App\Services\EntitlementService;
use App\Services\InvoiceService;
use App\Services\MoneyService;
use App\Services\PdfService;
use App\Services\TaxService;
use Throwable;

final class InvoiceController extends BaseController
{
    private function makeInvoiceService(\PDO $pdo): InvoiceService
    {
        $money = new MoneyService();
        return new InvoiceService(
            $pdo,
            $money,
            new TaxService($money),
            new EntitlementService($pdo),
            new InvoiceRepository($pdo),
            new CustomerRepository($pdo),
            new BusinessRepository($pdo),
            new VatProfileRepository($pdo),
            new AuditService($pdo)
        );
    }

    public function index(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $status = (string) ($_GET['status'] ?? '');
        $business = (new BusinessRepository($pdo))->findById($businessId);
        $invoices = (new InvoiceRepository($pdo))->listForBusiness($businessId, $status ?: null);

        return View::render('invoices/index', [
            'title' => 'Invoices — PayTrack',
            'invoices' => $invoices,
            'statusFilter' => $status,
            'timezone' => (string) ($business['timezone'] ?? 'Europe/Amsterdam'),
            'flashes' => $this->pullFlashes(),
        ], 'layouts/app');
    }

    public function create(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $customers = (new CustomerRepository($pdo))->listForBusiness($businessId);
        $vatRates = (new InvoiceRepository($pdo))->getVatRatesByCode();

        return View::render('invoices/form', [
            'title' => 'New Draft Invoice — PayTrack',
            'invoice' => null,
            'items' => [],
            'customers' => $customers,
            'vatRates' => $vatRates,
            'action' => '/invoices',
            'flashes' => $this->pullFlashes(),
        ], 'layouts/app');
    }

    public function store(): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];

        try {
            $items = $this->parsePostedItems($_POST);
            $id = $this->makeInvoiceService($pdo)->createDraft($businessId, (int) $_SESSION['user_id'], [
                'customer_id' => (int) ($_POST['customer_id'] ?? 0),
                'supply_date' => (string) ($_POST['supply_date'] ?? ''),
                'due_date' => $_POST['due_date'] ?? null,
                'notes' => $_POST['notes'] ?? null,
                'footer_note' => $_POST['footer_note'] ?? null,
            ], $items);
            $this->flash('success', 'Draft invoice created.');
            return $this->redirect('/invoices/' . $id);
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
            return $this->redirect('/invoices/new');
        }
    }

    /**
     * @param array<string, string> $params
     */
    public function show(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $invoiceId = (int) ($params['id'] ?? 0);

        $invRepo = new InvoiceRepository($pdo);
        $invoice = $invRepo->findForBusiness($businessId, $invoiceId);
        if (!$invoice) {
            http_response_code(404);
            return 'Invoice not found.';
        }

        $business = (new BusinessRepository($pdo))->findById($businessId);

        return View::render('invoices/show', [
            'title' => ($invoice['invoice_number'] ?: 'Draft #' . $invoice['id']) . ' — PayTrack',
            'invoice' => $invoice,
            'items' => $invRepo->getItems($businessId, $invoiceId),
            'taxSummaries' => $invRepo->getTaxSummaries($businessId, $invoiceId),
            'payments' => (new PaymentRepository($pdo))->listForInvoice($businessId, $invoiceId),
            'timezone' => (string) ($business['timezone'] ?? 'Europe/Amsterdam'),
            'flashes' => $this->pullFlashes(),
        ], 'layouts/app');
    }

    /**
     * @param array<string, string> $params
     */
    public function edit(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $invoiceId = (int) ($params['id'] ?? 0);

        $invRepo = new InvoiceRepository($pdo);
        $invoice = $invRepo->findForBusiness($businessId, $invoiceId);
        if (!$invoice) {
            http_response_code(404);
            return 'Invoice not found.';
        }
        if ($invoice['status'] !== 'draft') {
            $this->flash('warning', 'Issued invoices are immutable and cannot be edited.');
            return $this->redirect('/invoices/' . $invoiceId);
        }

        return View::render('invoices/form', [
            'title' => 'Edit Draft #' . $invoiceId . ' — PayTrack',
            'invoice' => $invoice,
            'items' => $invRepo->getItems($businessId, $invoiceId),
            'customers' => (new CustomerRepository($pdo))->listForBusiness($businessId),
            'vatRates' => $invRepo->getVatRatesByCode(),
            'action' => '/invoices/' . $invoiceId . '/update',
            'flashes' => $this->pullFlashes(),
        ], 'layouts/app');
    }

    /**
     * @param array<string, string> $params
     */
    public function update(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $invoiceId = (int) ($params['id'] ?? 0);

        try {
            $items = $this->parsePostedItems($_POST);
            $this->makeInvoiceService($pdo)->updateDraft($businessId, $invoiceId, (int) $_SESSION['user_id'], [
                'customer_id' => (int) ($_POST['customer_id'] ?? 0),
                'supply_date' => (string) ($_POST['supply_date'] ?? ''),
                'due_date' => $_POST['due_date'] ?? null,
                'notes' => $_POST['notes'] ?? null,
                'footer_note' => $_POST['footer_note'] ?? null,
            ], $items);
            $this->flash('success', 'Draft invoice updated.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/invoices/' . $invoiceId);
    }

    /**
     * @param array<string, string> $params
     */
    public function issue(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $invoiceId = (int) ($params['id'] ?? 0);

        try {
            $res = $this->makeInvoiceService($pdo)->issue(
                $businessId,
                $invoiceId,
                (int) $_SESSION['user_id'],
                (string) ($_SESSION['user_role'] ?? 'user')
            );
            $this->flash('success', 'Invoice ' . $res['invoice_number'] . ' issued.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/invoices/' . $invoiceId);
    }

    /**
     * @param array<string, string> $params
     */
    public function duplicate(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $invoiceId = (int) ($params['id'] ?? 0);

        try {
            $newId = $this->makeInvoiceService($pdo)->duplicate($businessId, $invoiceId, (int) $_SESSION['user_id']);
            $this->flash('success', 'Invoice duplicated into a new draft.');
            return $this->redirect('/invoices/' . $newId);
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
            return $this->redirect('/invoices/' . $invoiceId);
        }
    }

    /**
     * @param array<string, string> $params
     */
    public function cancel(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $invoiceId = (int) ($params['id'] ?? 0);

        try {
            $this->makeInvoiceService($pdo)->cancel(
                $businessId,
                $invoiceId,
                (int) $_SESSION['user_id'],
                (string) ($_SESSION['user_role'] ?? 'user'),
                (string) ($_POST['reason'] ?? '')
            );
            $this->flash('info', 'Invoice cancelled.');
        } catch (Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return $this->redirect('/invoices/' . $invoiceId);
    }

    /**
     * @param array<string, string> $params
     */
    public function downloadPdf(array $params): string
    {
        $pdo = Database::connection();
        $businessId = (int) $_SESSION['business_id'];
        $invoiceId = (int) ($params['id'] ?? 0);

        $invRepo = new InvoiceRepository($pdo);
        $invoice = $invRepo->findForBusiness($businessId, $invoiceId);
        if (!$invoice) {
            http_response_code(404);
            return 'Invoice not found.';
        }

        $pdfService = new PdfService(
            $pdo,
            $invRepo,
            new EntitlementService($pdo),
            dirname(__DIR__, 2) . '/storage/invoices'
        );

        try {
            $bytes = $pdfService->getInvoicePdfBytes($businessId, $invoiceId);
            $filename = ($invoice['invoice_number'] ?: 'invoice-' . $invoiceId) . '.pdf';
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($bytes));
            return $bytes;
        } catch (Throwable $e) {
            http_response_code(403);
            return htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        }
    }

    /**
     * @param array<string, mixed> $post
     * @return list<array<string, mixed>>
     */
    private function parsePostedItems(array $post): array
    {
        $descriptions = $post['item_description'] ?? [];
        $quantities = $post['item_quantity'] ?? [];
        $prices = $post['item_unit_price'] ?? [];
        $discountTypes = $post['item_discount_type'] ?? [];
        $discountValues = $post['item_discount_value'] ?? [];
        $vatCodes = $post['item_vat_code'] ?? [];

        $items = [];
        if (!is_array($descriptions)) {
            return [];
        }

        foreach ($descriptions as $i => $desc) {
            $descStr = trim((string) $desc);
            if ($descStr === '') {
                continue;
            }
            $items[] = [
                'description' => $descStr,
                'quantity' => (string) ($quantities[$i] ?? '1'),
                'unit_price' => (string) ($prices[$i] ?? '0'),
                'discount_type' => $discountTypes[$i] ?? null,
                'discount_value' => $discountValues[$i] ?? null,
                'vat_code' => (string) ($vatCodes[$i] ?? ''),
            ];
        }

        return $items;
    }
}
