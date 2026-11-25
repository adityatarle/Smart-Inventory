<?php

namespace App\Http\Requests\Accounting;

use App\Models\AccountGroup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAccountGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('accounts.update')
            || $this->user()?->hasPermission('accounts.manage')
            || false;
    }

    public function rules(): array
    {
        $group = $this->route('account_group');

        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('account_groups', 'code')->ignore($group?->id)],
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
