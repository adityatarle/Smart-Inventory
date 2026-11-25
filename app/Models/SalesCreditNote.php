<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesCreditNote extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_POSTED = 'posted';

    public const STATUS_REVERSED = 'reversed';

    protected $fillable = [
        'credit_note_number',
        'customer_id',
        'sales_invoice_id',
        'sales_return_id',
        'credit_note_date',
        'reason',
        'description',
        'subtotal',
        'tax_amount',
        'discount_amount',
        'total_amount',
        'allocated_amount',
        'status',
        'journal_entry_id',
        'created_by',
        'posted_by',
        'posted_at',
        'reverses_id',
        'reversed_by_id',
    ];

    protected function casts(): array
    {
        return [
            'credit_note_date' => 'date',
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'allocated_amount' => 'decimal:2',
            'posted_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function salesInvoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class);
    }

    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesCreditNoteItem::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(SalesCreditNoteApplication::class);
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

    public function isPosted(): bool
    {
        return $this->status === self::STATUS_POSTED;
    }

    public function isReversalDocument(): bool
    {
        return $this->reverses_id !== null;
    }

    public function canBePosted(): bool
    {
        return $this->isDraft();
    }

    public function canBeReversed(): bool
    {
        return $this->isPosted() && $this->reversed_by_id === null && ! $this->isReversalDocument();
    }

    public function unallocatedAmount(): string
    {
        if ($this->isReversalDocument() || $this->status !== self::STATUS_POSTED) {
            return Money::format(0);
        }

        return Money::format(Money::sub($this->total_amount, $this->allocated_amount, Money::SCALE));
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
            $q->where('credit_note_number', 'like', $like)
                ->orWhere('reason', 'like', $like)
                ->orWhere('description', 'like', $like);
        });
    }
}
