<?php

namespace App\Http\Requests\Accounting;

use Illuminate\Foundation\Http\FormRequest;

class MatchBankReconciliationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('bank_reconciliation.match') || false;
    }

    public function rules(): array
    {
        return [
            'bank_statement_line_id' => ['required', 'integer', 'exists:bank_statement_lines,id'],
            'bank_transaction_id' => ['required', 'integer', 'exists:bank_transactions,id'],
        ];
    }
}
