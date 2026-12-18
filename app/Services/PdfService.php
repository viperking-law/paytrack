<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\View;
use App\Models\InvoiceRepository;
use Dompdf\Dompdf;
use Dompdf\Options;
use PDO;
use RuntimeException;

final class PdfService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly InvoiceRepository $invoices,
        private readonly EntitlementService $entitlement,
        private readonly string $storageInvoicesDir
    ) {
    }

    /**
     * Render and return raw PDF bytes for an issued invoice (using stored snapshots only).
     * Persists immutable PDF file on first generation.
     */
    public function getInvoicePdfBytes(int $businessId, int $invoiceId): string
    {
        $invoice = $this->invoices->findForBusiness($businessId, $invoiceId);
        if (!$invoice) {
            throw new RuntimeException('Invoice not found.');
        }
        if ($invoice['status'] === 'draft') {
            throw new RuntimeException('PDFs can only be generated for issued invoices.');
        }

        if (!empty($invoice['pdf_path'])) {
            $this->entitlement->require($businessId, 'invoices.pdf.download_existing');
            $fullPath = rtrim($this->storageInvoicesDir, '/') . '/' . ltrim((string) $invoice['pdf_path'], '/');
            if (is_file($fullPath)) {
                $bytes = file_get_contents($fullPath);
                if ($bytes !== false) {
                    return $bytes;
                }
            }
        }

        $this->entitlement->require($businessId, 'invoices.pdf');

        $html = $this->renderInvoiceHtml($businessId, $invoice);

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $bytes = $dompdf->output();
        $relativePath = sprintf('business_%d/%s.pdf', $businessId, preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $invoice['invoice_number']));
        $fullPath = rtrim($this->storageInvoicesDir, '/') . '/' . $relativePath;
        $dir = dirname($fullPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        file_put_contents($fullPath, $bytes, LOCK_EX);

        $upd = $this->pdo->prepare('UPDATE invoices SET pdf_path = :path WHERE id = :id AND business_id = :business_id');
        $upd->execute([
            'path' => $relativePath,
            'id' => $invoiceId,
            'business_id' => $businessId,
        ]);

        return $bytes;
    }

    /**
     * Render deterministic HTML from issued invoice snapshots (for PDF and tests).
     *
     * @param array<string, mixed> $invoice
     */
    public function renderInvoiceHtml(int $businessId, array $invoice): string
    {
        $items = $this->invoices->getItems($businessId, (int) $invoice['id']);
        $taxSummaries = $this->invoices->getTaxSummaries($businessId, (int) $invoice['id']);
        $seller = json_decode((string) ($invoice['seller_snapshot_json'] ?? '{}'), true) ?: [];
        $customer = json_decode((string) ($invoice['customer_snapshot_json'] ?? '{}'), true) ?: [];

        return View::render('invoices/pdf', [
            'invoice' => $invoice,
            'items' => $items,
            'taxSummaries' => $taxSummaries,
            'seller' => $seller,
            'customer' => $customer,
        ], null);
    }
}
