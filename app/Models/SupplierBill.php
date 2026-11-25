<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierBill extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_POSTED = 'posted';

    public const STATUS_PARTIALLY_PAID = 'partially_paid';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REVERSED = 'reversed';

    protected $fillable = [
        'bill_number',
        'supplier_id',
        'supplier_invoice_number',
        'supplier_invoice_date',
        'bill_date',
        'due_date',
        'purchase_order_id',
        'goods_receipt_id',
        'subtotal',
        'tax_amount',
        'discount_amount',
        'total_amount',
        'amount_paid',
        'amount_debited',
        'status',

        'journal_entry_id',
        'notes',
        'created_by',
        'posted_by',
        'posted_at',
        'reverses_id',
        'reversed_by_id',
    ];

    protected function casts(): array
    {
        return [
            'supplier_invoice_date' => 'date',
            'bill_date' => 'date',
            'due_date' => 'date',
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'amount_debited' => 'decimal:2',
            'posted_at' => 'datetime',
        ];
    }


    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SupplierBillItem::class);
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_by_id');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isPostedOpen(): bool
    {
        return in_array($this->status, [self::STATUS_POSTED, self::STATUS_PARTIALLY_PAID, self::STATUS_PAID], true);
    }

    public function canBePosted(): bool
    {
        return $this->isDraft();
    }

    public function canBeReversed(): bool
    {
        return $this->isPostedOpen() && $this->reversed_by_id === null && $this->reverses_id === null;
    }

    public function canReceivePayment(): bool
    {
        return in_array($this->status, [self::STATUS_POSTED, self::STATUS_PARTIALLY_PAID], true);
    }

    public function outstandingAmount(): string
    {
        $settled = Money::add($this->amount_paid, $this->amount_debited ?? 0, Money::SCALE);
        $due = Money::sub($this->total_amount, $settled, Money::SCALE);

        return Money::isNegative($due) ? Money::format(0) : Money::format($due);
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        if (! filled($status)) {
            return $query;
        }

        return $query->where('status', $status);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (! filled($term)) {
            return $query;
        }

        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('bill_number', 'like', $like)
                ->orWhere('supplier_invoice_number', 'like', $like)
                ->orWhere('notes', 'like', $like);
        });
    }
}
