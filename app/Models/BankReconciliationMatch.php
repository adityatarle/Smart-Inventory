<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankReconciliationMatch extends Model
{
    public const TYPE_AUTOMATIC = 'automatic';

    public const TYPE_MANUAL = 'manual';

    public const TYPE_ADJUSTMENT = 'adjustment';

    protected $fillable = [
        'bank_reconciliation_id',
        'bank_statement_line_id',
        'bank_transaction_id',
        'match_type',
        'matched_amount',
        'confidence',
        'match_reason',
        'matched_by',
        'matched_at',
    ];

    protected function casts(): array
    {
        return [
            'matched_amount' => 'decimal:2',
            'matched_at' => 'datetime',
        ];
    }

    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(BankReconciliation::class, 'bank_reconciliation_id');
    }

    public function statementLine(): BelongsTo
    {
        return $this->belongsTo(BankStatementLine::class, 'bank_statement_line_id');
    }

    public function bankTransaction(): BelongsTo
    {
        return $this->belongsTo(BankTransaction::class);
    }

    public function matcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_by');
    }
}
