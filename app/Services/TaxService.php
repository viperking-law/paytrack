<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

final class TaxService
{
    public function __construct(private readonly MoneyService $money)
    {
    }

    /**
     * Validate whether a VAT treatment type is allowed under a business VAT profile.
     */
    public function isTreatmentAllowedForProfile(string $profileType, string $treatmentType): bool
    {
        return match ($profileType) {
            'standard' => in_array($treatmentType, ['standard', 'reduced', 'zero', 'reverse_charge'], true),
            'kor' => $treatmentType === 'kor',
            'exempt' => $treatmentType === 'exempt',
            default => false,
        };
    }

    /**
     * Calculate a single invoice line using MoneyService (line-level rounding only).
     *
     * @param array{
     *   quantity: string,
     *   unit_price: string,
     *   discount_type?: string|null,
     *   discount_value?: string|null,
     *   vat_code: string,
     *   vat_rate_percent: string,
     *   treatment_type: string
     * } $line
     * @return array{
     *   line_subtotal: string,
     *   line_discount: string,
     *   taxable_amount: string,
     *   line_vat: string,
     *   line_total: string,
     *   vat_code: string,
     *   vat_rate_percent: string,
     *   treatment_type: string
     * }
     */
    public function calculateLine(array $line, string $profileType): array
    {
        $treatmentType = (string) ($line['treatment_type'] ?? '');
        if (!$this->isTreatmentAllowedForProfile($profileType, $treatmentType)) {
            throw new InvalidArgumentException(
                "VAT treatment '{$treatmentType}' is not permitted under '{$profileType}' VAT profile."
            );
        }

        $quantity = $this->money->assertDecimalString($line['quantity'] ?? null);
        $unitPrice = $this->money->assertDecimalString($line['unit_price'] ?? null);
        $ratePercent = $this->money->assertDecimalString($line['vat_rate_percent'] ?? null);

        if ($this->money->isNegative($quantity) || $this->money->isNegative($unitPrice)) {
            throw new InvalidArgumentException('Quantity and unit price must be non-negative.');
        }

        if ($this->money->isNegative($ratePercent)) {
            throw new InvalidArgumentException('VAT rate must be non-negative.');
        }

        // Line subtotal = round(quantity * unit_price)
        $rawSubtotal = $this->money->mul($quantity, $unitPrice, MoneyService::WORKING_SCALE);
        $lineSubtotal = $this->money->roundMoney($rawSubtotal);

        // Line discount = round(subtotal * percent) or fixed amount, capped at subtotal
        $discountType = $line['discount_type'] ?? null;
        $discountValue = $line['discount_value'] ?? '0';
        $lineDiscount = '0.00';

        if ($discountType === 'percent' && $discountValue !== null && $discountValue !== '') {
            $pct = $this->money->assertDecimalString($discountValue);
            if ($this->money->isNegative($pct) || $this->money->compare($pct, '100') > 0) {
                throw new InvalidArgumentException('Discount percentage must be between 0 and 100.');
            }
            $fraction = $this->money->div($pct, '100', MoneyService::WORKING_SCALE);
            $lineDiscount = $this->money->roundMoney($this->money->mul($lineSubtotal, $fraction, MoneyService::WORKING_SCALE));
        } elseif ($discountType === 'fixed' && $discountValue !== null && $discountValue !== '') {
            $fixed = $this->money->assertDecimalString($discountValue);
            if ($this->money->isNegative($fixed)) {
                throw new InvalidArgumentException('Fixed discount must be non-negative.');
            }
            $lineDiscount = $this->money->roundMoney($fixed);
        }

        // Cap discount at lineSubtotal
        if ($this->money->compare($lineDiscount, $lineSubtotal, MoneyService::MONEY_SCALE) > 0) {
            $lineDiscount = $lineSubtotal;
        }

        $taxableAmount = $this->money->sub($lineSubtotal, $lineDiscount, MoneyService::MONEY_SCALE);

        // Line VAT = round(taxable * (rate / 100))
        $rateFraction = $this->money->div($ratePercent, '100', MoneyService::WORKING_SCALE);
        $rawVat = $this->money->mul($taxableAmount, $rateFraction, MoneyService::WORKING_SCALE);
        $lineVat = $this->money->roundMoney($rawVat);

        $lineTotal = $this->money->add($taxableAmount, $lineVat, MoneyService::MONEY_SCALE);

        return [
            'line_subtotal' => $lineSubtotal,
            'line_discount' => $lineDiscount,
            'taxable_amount' => $taxableAmount,
            'line_vat' => $lineVat,
            'line_total' => $lineTotal,
            'vat_code' => (string) $line['vat_code'],
            'vat_rate_percent' => $ratePercent,
            'treatment_type' => $treatmentType,
        ];
    }

    /**
     * Calculate invoice totals and VAT summary groups from multiple lines.
     * Invoice totals are sums of rounded line values.
     *
     * @param list<array<string, mixed>> $lines
     * @return array{
     *   lines: list<array<string, string>>,
     *   subtotal: string,
     *   discount_total: string,
     *   taxable_total: string,
     *   vat_total: string,
     *   total: string,
     *   tax_summaries: array<string, array{vat_code: string, treatment_type: string, rate_percent: string, taxable_amount: string, vat_amount: string}>
     * }
     */
    public function calculateInvoice(array $lines, string $profileType): array
    {
        $calculatedLines = [];
        $subtotal = '0.00';
        $discountTotal = '0.00';
        $taxableTotal = '0.00';
        $vatTotal = '0.00';
        $total = '0.00';
        $taxSummaries = [];

        foreach ($lines as $line) {
            $calc = $this->calculateLine($line, $profileType);
            $calculatedLines[] = $calc;

            $subtotal = $this->money->add($subtotal, $calc['line_subtotal'], MoneyService::MONEY_SCALE);
            $discountTotal = $this->money->add($discountTotal, $calc['line_discount'], MoneyService::MONEY_SCALE);
            $taxableTotal = $this->money->add($taxableTotal, $calc['taxable_amount'], MoneyService::MONEY_SCALE);
            $vatTotal = $this->money->add($vatTotal, $calc['line_vat'], MoneyService::MONEY_SCALE);
            $total = $this->money->add($total, $calc['line_total'], MoneyService::MONEY_SCALE);

            $groupKey = $calc['vat_code'] . '|' . $calc['vat_rate_percent'];
            if (!isset($taxSummaries[$groupKey])) {
                $taxSummaries[$groupKey] = [
                    'vat_code' => $calc['vat_code'],
                    'treatment_type' => $calc['treatment_type'],
                    'rate_percent' => $calc['vat_rate_percent'],
                    'taxable_amount' => '0.00',
                    'vat_amount' => '0.00',
                ];
            }

            $taxSummaries[$groupKey]['taxable_amount'] = $this->money->add(
                $taxSummaries[$groupKey]['taxable_amount'],
                $calc['taxable_amount'],
                MoneyService::MONEY_SCALE
            );
            $taxSummaries[$groupKey]['vat_amount'] = $this->money->add(
                $taxSummaries[$groupKey]['vat_amount'],
                $calc['line_vat'],
                MoneyService::MONEY_SCALE
            );
        }

        return [
            'lines' => $calculatedLines,
            'subtotal' => $subtotal,
            'discount_total' => $discountTotal,
            'taxable_total' => $taxableTotal,
            'vat_total' => $vatTotal,
            'total' => $total,
            'tax_summaries' => $taxSummaries,
        ];
    }
}
