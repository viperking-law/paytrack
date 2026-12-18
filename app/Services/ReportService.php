<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\View;
use DateTimeImmutable;
use DateTimeZone;
use Dompdf\Dompdf;
use Dompdf\Options;
use InvalidArgumentException;
use PDO;

final class ReportService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly MoneyService $money,
        private readonly EntitlementService $entitlement
    ) {
    }

    /**
     * Resolve one of the 5 supported date ranges in the business timezone.
     *
     * @return array{range: string, start_date: string, end_date: string}
     */
    public function resolveDateRange(
        string $range,
        string $timezone = 'Europe/Amsterdam',
        ?string $customStart = null,
        ?string $customEnd = null,
        ?DateTimeImmutable $nowOverride = null
    ): array {
        $tz = new DateTimeZone($timezone);
        $now = ($nowOverride ?? new DateTimeImmutable('now', $tz))->setTimezone($tz);

        return match ($range) {
            'this_week' => [
                'range' => 'this_week',
                'start_date' => $now->modify('monday this week')->format('Y-m-d'),
                'end_date' => $now->modify('sunday this week')->format('Y-m-d'),
            ],
            'this_month' => [
                'range' => 'this_month',
                'start_date' => $now->format('Y-m-01'),
                'end_date' => $now->format('Y-m-t'),
            ],
            'last_month' => [
                'range' => 'last_month',
                'start_date' => $now->modify('first day of last month')->format('Y-m-d'),
                'end_date' => $now->modify('last day of last month')->format('Y-m-d'),
            ],
            'this_year' => [
                'range' => 'this_year',
                'start_date' => $now->format('Y-01-01'),
                'end_date' => $now->format('Y-12-31'),
            ],
            'custom' => $this->validateCustomRange($customStart, $customEnd),
            default => throw new InvalidArgumentException("Unsupported report range: '{$range}'."),
        };
    }

    /**
     * Compute invoiced vs. received financial report strictly in BCMath.
     *
     * @return array{
     *   range: string,
     *   start_date: string,
     *   end_date: string,
     *   invoiced_count: int,
     *   invoiced_subtotal: string,
     *   invoiced_vat: string,
     *   invoiced_total: string,
     *   received_count: int,
     *   received_total: string,
     *   outstanding_total: string
     * }
     */
    public function generateSummary(
        int $businessId,
        string $range = 'this_month',
        string $timezone = 'Europe/Amsterdam',
        ?string $customStart = null,
        ?string $customEnd = null
    ): array {
        $this->entitlement->require($businessId, 'reports.view_existing');
        $bounds = $this->resolveDateRange($range, $timezone, $customStart, $customEnd);

        // Invoiced (issued, non-cancelled) within issue_date range
        $invStmt = $this->pdo->prepare(
            "SELECT subtotal, vat_total, total
             FROM invoices
             WHERE business_id = :business_id
               AND status IN ('sent', 'partially_paid', 'paid')
               AND issue_date BETWEEN :start_date AND :end_date"
        );
        $invStmt->execute([
            'business_id' => $businessId,
            'start_date' => $bounds['start_date'],
            'end_date' => $bounds['end_date'],
        ]);
        $invoices = $invStmt->fetchAll();

        $invoicedSubtotal = '0.00';
        $invoicedVat = '0.00';
        $invoicedTotal = '0.00';
        foreach ($invoices as $inv) {
            $invoicedSubtotal = $this->money->add($invoicedSubtotal, (string) $inv['subtotal'], MoneyService::MONEY_SCALE);
            $invoicedVat = $this->money->add($invoicedVat, (string) $inv['vat_total'], MoneyService::MONEY_SCALE);
            $invoicedTotal = $this->money->add($invoicedTotal, (string) $inv['total'], MoneyService::MONEY_SCALE);
        }

        // Received (recorded payments) within payment_date range — strictly separate from invoiced!
        $payStmt = $this->pdo->prepare(
            "SELECT amount
             FROM payments
             WHERE business_id = :business_id
               AND status = 'recorded'
               AND payment_date BETWEEN :start_date AND :end_date"
        );
        $payStmt->execute([
            'business_id' => $businessId,
            'start_date' => $bounds['start_date'],
            'end_date' => $bounds['end_date'],
        ]);
        $payments = $payStmt->fetchAll();

        $receivedTotal = '0.00';
        foreach ($payments as $p) {
            $receivedTotal = $this->money->add($receivedTotal, (string) $p['amount'], MoneyService::MONEY_SCALE);
        }

        // Current open balance across active unpaid invoices
        $openStmt = $this->pdo->prepare(
            "SELECT balance_due FROM invoices WHERE business_id = :business_id AND status IN ('sent', 'partially_paid')"
        );
        $openStmt->execute(['business_id' => $businessId]);
        $outstandingTotal = '0.00';
        foreach ($openStmt->fetchAll() as $row) {
            $outstandingTotal = $this->money->add($outstandingTotal, (string) $row['balance_due'], MoneyService::MONEY_SCALE);
        }

        return [
            'range' => $bounds['range'],
            'start_date' => $bounds['start_date'],
            'end_date' => $bounds['end_date'],
            'invoiced_count' => count($invoices),
            'invoiced_subtotal' => $invoicedSubtotal,
            'invoiced_vat' => $invoicedVat,
            'invoiced_total' => $invoicedTotal,
            'received_count' => count($payments),
            'received_total' => $receivedTotal,
            'outstanding_total' => $outstandingTotal,
        ];
    }

    /**
     * @param array<string, mixed> $summary
     */
    public function exportCsv(array $summary): string
    {
        $lines = [
            'metric,value',
            'range,' . $summary['range'],
            'start_date,' . $summary['start_date'],
            'end_date,' . $summary['end_date'],
            'invoiced_count,' . $summary['invoiced_count'],
            'invoiced_subtotal_eur,' . $summary['invoiced_subtotal'],
            'invoiced_vat_eur,' . $summary['invoiced_vat'],
            'invoiced_total_eur,' . $summary['invoiced_total'],
            'received_count,' . $summary['received_count'],
            'received_total_eur,' . $summary['received_total'],
            'outstanding_total_eur,' . $summary['outstanding_total'],
        ];

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param array<string, mixed> $summary
     * @param array<string, mixed> $business
     */
    public function exportPdf(array $summary, array $business): string
    {
        $html = View::render('reports/pdf', [
            'summary' => $summary,
            'business' => $business,
        ], null);

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * @return array{range: string, start_date: string, end_date: string}
     */
    private function validateCustomRange(?string $start, ?string $end): array
    {
        $s = trim((string) $start);
        $e = trim((string) $end);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) !== 1 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $e) !== 1) {
            throw new InvalidArgumentException('Custom range requires valid start_date and end_date (YYYY-MM-DD).');
        }
        if ($e < $s) {
            throw new InvalidArgumentException('End date cannot precede start date.');
        }
        return ['range' => 'custom', 'start_date' => $s, 'end_date' => $e];
    }
}
