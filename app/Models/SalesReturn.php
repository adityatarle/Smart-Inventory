<?php

namespace App\Models;

use App\Models\Concerns\TrustsServiceAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class SalesReturn extends Model
{
    use TrustsServiceAssignment;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_POSTED = 'posted';

    public const STATUS_CANCELLED = 'cancelled';

    public const REASONS = [
        'damaged',
        'defective',
        'wrong_product',
        'excess_quantity',
        'customer_cancellation',
        'other',
    ];

    protected $fillable = [
        'sales_order_id',
        'dispatch_id',
        'customer_id',
        'warehouse_id',
        'return_date',
        'reason',
        'credit_note_reference',
        'remarks',
    ];


    protected function casts(): array
    {
        return [
            'return_date' => 'date',
            'posted_at' => 'datetime',
        ];
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(Dispatch::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesReturnItem::class);
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'reference');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isPosted(): bool
    {
        return $this->status === self::STATUS_POSTED;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_POSTED => 'Posted',
            self::STATUS_CANCELLED => 'Cancelled',
            default => ucfirst((string) $this->status),
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'bg-slate-400/15 text-slate-300',
            self::STATUS_POSTED => 'bg-emerald-400/15 text-emerald-300',
            self::STATUS_CANCELLED => 'bg-rose-400/15 text-rose-300',
            default => 'bg-sky-400/15 text-sky-300',
        };
    }

    public function reasonLabel(): string
    {
        return match ($this->reason) {
            'damaged' => 'Damaged',
            'defective' => 'Defective',
            'wrong_product' => 'Wrong product',
            'excess_quantity' => 'Excess quantity',
            'customer_cancellation' => 'Customer cancellation',
            'other' => 'Other',
            default => $this->reason ? ucfirst(str_replace('_', ' ', $this->reason)) : '—',
        };
    }
}
