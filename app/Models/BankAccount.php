<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

class BankAccount extends Model
{
    public const TYPE_BANK = 'bank';

    public const TYPE_CASH = 'cash';

    protected $fillable = [
        'name',
        'account_type',
        'chart_of_account_id',
        'bank_name',
        'branch_name',
        'account_number',
        'ifsc',
        'currency',
        'opening_balance',
        'opening_balance_date',
        'opening_journal_entry_id',
        'is_active',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:2',
            'opening_balance_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function setAccountNumberAttribute(?string $value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['account_number'] = null;

            return;
        }

        $this->attributes['account_number'] = Crypt::encryptString($value);
    }

    public function getAccountNumberAttribute(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return null;
        }
    }

    public function maskedAccountNumber(): ?string
    {
        $number = $this->account_number;
        if ($number === null || $number === '') {
            return null;
        }

        $digits = preg_replace('/\s+/', '', $number) ?? '';
        if (strlen($digits) <= 4) {
            return str_repeat('•', strlen($digits));
        }

        return str_repeat('•', max(0, strlen($digits) - 4)).substr($digits, -4);
    }

    public function chartAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'chart_of_account_id');
    }

    public function openingJournal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'opening_journal_entry_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(BankTransaction::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isBank(): bool
    {
        return $this->account_type === self::TYPE_BANK;
    }

    public function isCash(): bool
    {
        return $this->account_type === self::TYPE_CASH;
    }

    public function scopeActive(Builder $query, ?string $status = 'active'): Builder
    {
        if ($status === 'active') {
            return $query->where('is_active', true);
        }
        if ($status === 'inactive') {
            return $query->where('is_active', false);
        }

        return $query;
    }

    public function scopeType(Builder $query, ?string $type): Builder
    {
        if (! filled($type)) {
            return $query;
        }

        return $query->where('account_type', $type);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (! filled($term)) {
            return $query;
        }

        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('name', 'like', $like)
                ->orWhere('bank_name', 'like', $like)
                ->orWhere('ifsc', 'like', $like);
        });
    }
}
