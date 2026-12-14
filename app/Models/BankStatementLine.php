<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BankStatementLine extends Model
{
    public const MATCH_UNMATCHED = 'unmatched';

    public const MATCH_MATCHED = 'matched';

    public const MATCH_EXCLUDED = 'excluded';

    protected $fillable = [
        'bank_statement_id',
        'line_number',
        'transaction_date',
        'value_date',
        'description',
        'reference_number',
        'debit_amount',
        'credit_amount',
        'running_balance',
        'external_transaction_id',
        'match_status',
        'raw_payload',
    ];

    protected function casts(): array
    {
        return [
            'transaction_date' => 'date',
            'value_date' => 'date',
            'debit_amount' => 'decimal:2',
            'credit_amount' => 'decimal:2',
            'running_balance' => 'decimal:2',
            'raw_payload' => 'array',
        ];
    }

    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    public function match(): HasOne
    {
        return $this->hasOne(BankReconciliationMatch::class);
    }

    public function isCredit(): bool
    {
        return Money::isPositive($this->credit_amount);
    }

    public function isDebit(): bool
    {
        return Money::isPositive($this->debit_amount);
    }

    /** Bank statement credit = money into account = book direction in. */
    public function bookDirection(): string
    {
        return $this->isCredit() ? BankTransaction::DIRECTION_IN : BankTransaction::DIRECTION_OUT;
    }

    public function amount(): string
    {
        return $this->isCredit()
            ? Money::format($this->credit_amount)
            : Money::format($this->debit_amount);
    }

    public function isUnmatched(): bool
    {
        return $this->match_status === self::MATCH_UNMATCHED;
    }
}
