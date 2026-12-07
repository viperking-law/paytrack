<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\MoneyService;
use App\Services\TaxService;
use InvalidArgumentException;
use Tests\Support\TestRunner;

final class TaxServiceTest
{
    public function testStandardProfileCalculates21And9And0RatesAndGroups(): void
    {
        $tax = new TaxService(new MoneyService());

        $result = $tax->calculateInvoice([
            [
                'quantity' => '2.000',
                'unit_price' => '100.0000',
                'vat_code' => 'NL_STANDARD_21',
                'vat_rate_percent' => '21.0000',
                'treatment_type' => 'standard',
            ],
            [
                'quantity' => '1.000',
                'unit_price' => '50.0000',
                'vat_code' => 'NL_REDUCED_9',
                'vat_rate_percent' => '9.0000',
                'treatment_type' => 'reduced',
            ],
            [
                'quantity' => '1.000',
                'unit_price' => '25.0000',
                'vat_code' => 'NL_ZERO_0',
                'vat_rate_percent' => '0.0000',
                'treatment_type' => 'zero',
            ],
        ], 'standard');

        TestRunner::assertSame('275.00', $result['subtotal']);
        TestRunner::assertSame('46.50', $result['vat_total']);
        TestRunner::assertSame('321.50', $result['total']);
        TestRunner::assertSame(3, count($result['tax_summaries']));
    }

    public function testKorProfileRejectsOrdinaryAndReverseChargeCodes(): void
    {
        $tax = new TaxService(new MoneyService());

        $korResult = $tax->calculateInvoice([
            [
                'quantity' => '1.000',
                'unit_price' => '150.0000',
                'vat_code' => 'NL_KOR_EXEMPT',
                'vat_rate_percent' => '0.0000',
                'treatment_type' => 'kor',
            ],
        ], 'kor');

        TestRunner::assertSame('0.00', $korResult['vat_total']);
        TestRunner::assertSame('150.00', $korResult['total']);

        TestRunner::assertThrows(InvalidArgumentException::class, static fn () => $tax->calculateLine([
            'quantity' => '1.000',
            'unit_price' => '100.0000',
            'vat_code' => 'NL_STANDARD_21',
            'vat_rate_percent' => '21.0000',
            'treatment_type' => 'standard',
        ], 'kor'));

        TestRunner::assertThrows(InvalidArgumentException::class, static fn () => $tax->calculateLine([
            'quantity' => '1.000',
            'unit_price' => '100.0000',
            'vat_code' => 'NL_REVERSE_CHARGE',
            'vat_rate_percent' => '0.0000',
            'treatment_type' => 'reverse_charge',
        ], 'kor'));
    }

    public function testExemptProfileAllowsExemptAndRejectsZeroRated(): void
    {
        $tax = new TaxService(new MoneyService());

        TestRunner::assertFalse($tax->isTreatmentAllowedForProfile('exempt', 'zero'));
        TestRunner::assertTrue($tax->isTreatmentAllowedForProfile('exempt', 'exempt'));
    }

    public function testDiscountIsCappedAtSubtotal(): void
    {
        $tax = new TaxService(new MoneyService());

        $line = $tax->calculateLine([
            'quantity' => '1.000',
            'unit_price' => '50.0000',
            'discount_type' => 'fixed',
            'discount_value' => '80.00',
            'vat_code' => 'NL_STANDARD_21',
            'vat_rate_percent' => '21.0000',
            'treatment_type' => 'standard',
        ], 'standard');

        TestRunner::assertSame('50.00', $line['line_discount']);
        TestRunner::assertSame('0.00', $line['taxable_amount']);
        TestRunner::assertSame('0.00', $line['line_total']);
    }
}
