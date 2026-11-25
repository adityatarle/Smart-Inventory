<?php

namespace App\Http\Requests\Accounting;

use App\Models\SystemAccountMapping;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSystemAccountMappingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('accounting_settings.manage') || false;
    }

    public function rules(): array
    {
        $keys = array_keys(SystemAccountMapping::DEFINITIONS);

        return [
            'mappings' => ['required', 'array'],
            'mappings.*' => ['nullable', 'integer', 'exists:chart_of_accounts,id'],
        ] + collect($keys)->mapWithKeys(fn ($key) => [
            "mappings.{$key}" => ['nullable', 'integer', 'exists:chart_of_accounts,id'],
        ])->all();
    }
}
