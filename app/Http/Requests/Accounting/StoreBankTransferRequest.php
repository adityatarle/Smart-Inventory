<?php

namespace App\Http\Requests\Accounting;

use Illuminate\Foundation\Http\FormRequest;

class StoreBankTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('bank_transfers.create') || false;
    }

    public function rules(): array
    {
        return [
            'from_bank_account_id' => ['required', 'integer', 'exists:bank_accounts,id', 'different:to_bank_account_id'],
            'to_bank_account_id' => ['required', 'integer', 'exists:bank_accounts,id'],
            'transaction_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reference_number' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'post_immediately' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'post_immediately' => $this->boolean('post_immediately', true),
        ]);
    }
}
