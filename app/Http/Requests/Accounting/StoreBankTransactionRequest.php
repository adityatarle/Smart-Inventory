<?php

namespace App\Http\Requests\Accounting;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBankTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('bank_transactions.create') || false;
    }

    public function rules(): array
    {
        return [
            'bank_account_id' => ['required', 'integer', 'exists:bank_accounts,id'],
            'transaction_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'contra_account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
            'reference_number' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'counterparty_name' => ['nullable', 'string', 'max:255'],
            'direction' => ['nullable', Rule::in(['in', 'out'])],
            'kind' => ['required', Rule::in(['deposit', 'withdrawal', 'adjustment'])],
        ];
    }
}
