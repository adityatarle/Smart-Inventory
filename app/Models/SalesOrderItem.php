<?php

namespace App\Models;

use App\Models\Concerns\TrustsServiceAssignment;
use App\Support\DocumentPricing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesOrderItem extends Model
{
    use TrustsServiceAssignment;

    /**
     * Line money and fulfilment quantities are service-controlled (not request fillable).
     */
    protected $fillable = [
        'sales_order_id',
        'product_id',
        'sku',
        'description',
        'quantity',
        'unit_price',
        'discount_percent',
        'tax_percent',
    ];


    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:4',
            'discount_percent' => 'decimal:2',
            'tax_percent' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'line_subtotal' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function lineTotal(): float
    {
        if ($this->line_total !== null && $this->line_total !== '') {
            return (float) $this->line_total;
        }

        // Fallback recalculates with tax-after-discount (never ignores discount/tax).
        return DocumentPricing::lineAmounts([
            'quantity' => $this->quantity,
            'unit_price' => $this->unit_price,
            'discount_percent' => $this->discount_percent ?? 0,
            'tax_percent' => $this->tax_percent ?? 0,
        ])['line_total'];
    }

    public function outstandingQuantity(): int
    {
        return max(0, (int) $this->quantity - (int) $this->dispatched_quantity);
    }

    public function returnableQuantity(): int
    {
        return max(0, (int) $this->dispatched_quantity - (int) $this->returned_quantity);
    }
}
