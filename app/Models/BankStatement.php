<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BankStatement extends Model
{
    public const IMPORT_PREVIEW = 'preview';

    public const IMPORT_CONFIRMED = 'confirmed';

    public const IMPORT_CANCELLED = 'cancelled';

    public const STATUS_IMPORTED = 'imported';

    public const STATUS_RECONCILING = 'reconciling';

    public const STATUS_RECONCILED = 'reconciled';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'bank_account_id',
        'statement_reference',
        'statement_start_date',
        'statement_end_date',
        'opening_balance',
        'closing_balance',
        'imported_file_name',
        'import_status',
        'column_mapping',
        'imported_by',
        'imported_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'statement_start_date' => 'date',
            'statement_end_date' => 'date',
            'opening_balance' => 'decimal:2',
            'closing_balance' => 'decimal:2',
            'column_mapping' => 'array',
            'imported_at' => 'datetime',
        ];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class);
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    public function reconciliation(): HasOne
    {
        return $this->hasOne(BankReconciliation::class);
    }

    public function isConfirmed(): bool
    {
        return $this->import_status === self::IMPORT_CONFIRMED;
    }

    public function canStartReconciliation(): bool
    {
        return $this->isConfirmed()
            && in_array($this->status, [self::STATUS_IMPORTED, self::STATUS_RECONCILING], true)
            && (! $this->reconciliation || $this->reconciliation->status === BankReconciliation::STATUS_DRAFT);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (! filled($term)) {
            return $query;
        }
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('statement_reference', 'like', $like)
                ->orWhere('imported_file_name', 'like', $like);
        });
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        if (! filled($status)) {
            return $query;
        }

        return $query->where('status', $status);
    }
}
