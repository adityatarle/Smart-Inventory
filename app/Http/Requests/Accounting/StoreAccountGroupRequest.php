<?php

namespace App\Http\Requests\Accounting;

use App\Models\AccountGroup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAccountGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('accounts.create')
            || $this->user()?->hasPermission('accounts.manage')
            || false;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50', 'unique:account_groups,code'],
            'name' => ['required', 'string', 'max:255'],
            'nature' => ['required', Rule::in(AccountGroup::NATURES)],
            'parent_id' => ['nullable', 'exists:account_groups,id'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->code))]);
        }
    }
}
