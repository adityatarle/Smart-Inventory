<?php

namespace App\Http\Requests\Accounting;

use Illuminate\Foundation\Http\FormRequest;

class PreviewBankStatementImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('bank_statements.import') || false;
    }

    public function rules(): array
    {
        return [
            'bank_account_id' => ['required', 'integer', 'exists:bank_accounts,id'],
            'statement_reference' => ['required', 'string', 'max:120'],
            'statement_start_date' => ['required', 'date'],
            'statement_end_date' => ['required', 'date', 'after_or_equal:statement_start_date'],
            'opening_balance' => ['required', 'numeric'],
            'closing_balance' => ['required', 'numeric'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'mapping' => ['nullable', 'array'],
            'mapping.transaction_date' => ['nullable', 'string', 'max:80'],
            'mapping.value_date' => ['nullable', 'string', 'max:80'],
            'mapping.description' => ['nullable', 'string', 'max:80'],
            'mapping.reference_number' => ['nullable', 'string', 'max:80'],
            'mapping.debit_amount' => ['nullable', 'string', 'max:80'],
            'mapping.credit_amount' => ['nullable', 'string', 'max:80'],
            'mapping.running_balance' => ['nullable', 'string', 'max:80'],
            'mapping.external_transaction_id' => ['nullable', 'string', 'max:80'],
        ];
    }
}
