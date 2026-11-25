<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Shared line / document totals for quotations and sales orders.
 *
 * Business rules (unchanged from Phase 5):
 * - Quantity is a positive integer
 * - Discount is percentage of line gross (not a client-submitted fixed amount)
 * - Tax is percentage of (gross − discount) — tax after discount
 * - Each monetary step is rounded half-up to 2 decimals before the next step
 * - Document totals are the sum of rounded line components, then rounded to 2
 */
final class DocumentPricing
{
    /**
     * @param  array{quantity:mixed, unit_price:mixed, discount_percent?:mixed, tax_percent?:mixed}  $item
     * @return array{discount_amount:float, tax_amount:float, line_subtotal:float, line_total:float}
     */
    public static function lineAmounts(array $item): array
    {
        $qty = (int) ($item['quantity'] ?? 0);
        $unit = Money::round($item['unit_price'] ?? 0, Money::UNIT_SCALE);
        $discPct = Money::round($item['discount_percent'] ?? 0, Money::PERCENT_SCALE);
        $taxPct = Money::round($item['tax_percent'] ?? 0, Money::PERCENT_SCALE);

        if ($qty < 1) {
            throw ValidationException::withMessages(['items' => 'Quantity must be at least 1.']);
        }

        if ($unit < 0 || $discPct < 0 || $taxPct < 0) {
            throw ValidationException::withMessages(['items' => 'Prices, discount and tax cannot be negative.']);
        }

        $gross = Money::round(Money::mul($qty, $unit, 8), Money::SCALE);
        $discountAmount = Money::round(
            Money::div(Money::mul($gross, $discPct, 8), 100, 8),
            Money::SCALE
        );
        $lineSubtotal = Money::round(Money::sub($gross, $discountAmount, 8), Money::SCALE);
        $taxAmount = Money::round(
            Money::div(Money::mul($lineSubtotal, $taxPct, 8), 100, 8),
            Money::SCALE
        );
        $lineTotal = Money::round(Money::add($lineSubtotal, $taxAmount, 8), Money::SCALE);

        return [
            'discount_amount' => $discountAmount,
            'tax_amount' => $taxAmount,
            'line_subtotal' => $lineSubtotal,
            'line_total' => $lineTotal,
        ];
    }

    /**
     * @param  list<array{quantity:mixed, unit_price:mixed, discount_percent?:mixed, tax_percent?:mixed}>  $items
     * @return array{subtotal:float, discount_amount:float, tax_amount:float, total:float}
     */
    public static function calculateTotals(array $items): array
    {
        $subtotal = '0';
        $discount = '0';
        $tax = '0';
        $total = '0';

        foreach ($items as $item) {
            $line = self::lineAmounts($item);
            $subtotal = Money::add($subtotal, $line['line_subtotal'], 8);
            $discount = Money::add($discount, $line['discount_amount'], 8);
            $tax = Money::add($tax, $line['tax_amount'], 8);
            $total = Money::add($total, $line['line_total'], 8);
        }

        return [
            'subtotal' => Money::round($subtotal, Money::SCALE),
            'discount_amount' => Money::round($discount, Money::SCALE),
            'tax_amount' => Money::round($tax, Money::SCALE),
            'total' => Money::round($total, Money::SCALE),
        ];
    }

    /**
     * Invoice line total: qty × unit_price, rounded half-up to 2 (no discount/tax on invoice lines).
     */
    public static function invoiceLineTotal(int $quantity, string|int|float $unitPrice): float
    {
        $unit = Money::round($unitPrice, Money::SCALE);

        return Money::round(Money::mul(max(0, $quantity), $unit, 8), Money::SCALE);
    }
}
