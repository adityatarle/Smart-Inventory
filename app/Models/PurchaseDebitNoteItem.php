<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseDebitNoteItem extends Model
{
    public const TYPE_INVENTORY = 'inventory';

    public const TYPE_EXPENSE = 'expense';

    protected $fillable = [
        'purchase_debit_note_id',
        'product_id',
        'supplier_bill_item_id',
        'description',
        'quantity',
        'unit_price',
        'discount_percent',
        'tax_percent',
        'discount_amount',
        'tax_amount',
        'line_subtotal',
        'line_total',
        'line_type',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'decimal:4',
            'discount_percent' => 'decimal:2',
            'tax_percent' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'line_subtotal' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    public function debitNote(): BelongsTo
    {
        return $this->belongsTo(PurchaseDebitNote::class, 'purchase_debit_note_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function supplierBillItem(): BelongsTo
    {
        return $this->belongsTo(SupplierBillItem::class);
    }
}
