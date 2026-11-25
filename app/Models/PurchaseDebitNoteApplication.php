<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseDebitNoteApplication extends Model
{
    protected $fillable = [
        'purchase_debit_note_id',
        'supplier_bill_id',
        'applied_amount',
    ];

    protected function casts(): array
    {
        return [
            'applied_amount' => 'decimal:2',
        ];
    }

    public function debitNote(): BelongsTo
    {
        return $this->belongsTo(PurchaseDebitNote::class, 'purchase_debit_note_id');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(SupplierBill::class, 'supplier_bill_id');
    }
}
