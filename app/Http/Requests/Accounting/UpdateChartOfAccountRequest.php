<?php

namespace App\Http\Requests\Accounting;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateChartOfAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('accounts.update')
            || $this->user()?->hasPermission('accounts.manage')
            || false;
    }

    public function rules(): array
    {
        $account = $this->route('chart_of_account');

        return [
            'account_group_id' => ['required', 'exists:account_groups,id'],
            'code' => ['required', 'string', 'max:50', Rule::unique('chart_of_accounts', 'code')->ignore($account?->id)],
            'name' => ['required', 'string', 'max:255'],
            'parent_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'is_group' => ['sometimes', 'boolean'],
            'is_postable' => ['sometimes', 'boolean'],
            'is_bank_or_cash' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => filled($this->code) ? strtoupper(trim((string) $this->code)) : $this->code,
            'is_group' => $this->boolean('is_group'),
            'is_postable' => $this->boolean('is_postable'),
            'is_bank_or_cash' => $this->boolean('is_bank_or_cash'),
            'is_active' => $this->boolean('is_active'),
        ]);
    }
}
