<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChartOfAccount extends Model
{
    public const NATURE_ASSET = 'asset';

    public const NATURE_LIABILITY = 'liability';

    public const NATURE_EQUITY = 'equity';

    public const NATURE_INCOME = 'income';

    public const NATURE_EXPENSE = 'expense';

    protected $table = 'chart_of_accounts';

    protected $fillable = [
        'account_group_id',
        'code',
        'name',
        'nature',
        'parent_id',
        'is_group',
        'is_postable',
        'is_system',
        'is_bank_or_cash',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_group' => 'boolean',
            'is_postable' => 'boolean',
            'is_system' => 'boolean',
            'is_bank_or_cash' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(AccountGroup::class, 'account_group_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('code');
    }

    public function journalLines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class, 'account_id');
    }

    public function systemMappings(): HasMany
    {
        return $this->hasMany(SystemAccountMapping::class, 'chart_of_account_id');
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (! filled($term)) {
            return $query;
        }

        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('code', 'like', $like)
                ->orWhere('name', 'like', $like);
        });
    }

    public function scopeActive(Builder $query, ?string $status): Builder
    {
        if ($status === 'active') {
            return $query->where('is_active', true);
        }
        if ($status === 'inactive') {
            return $query->where('is_active', false);
        }

        return $query;
    }

    public function scopeNature(Builder $query, ?string $nature): Builder
    {
        if (! filled($nature)) {
            return $query;
        }

        return $query->where('nature', $nature);
    }

    public function scopePostable(Builder $query): Builder
    {
        return $query->where('is_postable', true)->where('is_group', false)->where('is_active', true);
    }

    public function isPostableLeaf(): bool
    {
        return $this->is_active && $this->is_postable && ! $this->is_group;
    }
}
