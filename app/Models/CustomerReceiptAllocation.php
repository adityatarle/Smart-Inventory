<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerReceiptAllocation extends Model
{
    protected $fillable = [
        'customer_receipt_id',
        'sales_invoice_id',
        'allocated_amount',
        'allocation_journal_entry_id',
    ];

    protected function casts(): array
    {
        return [
            'allocated_amount' => 'decimal:2',
        ];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(CustomerReceipt::class, 'customer_receipt_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    public function allocationJournal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'allocation_journal_entry_id');
    }
}
