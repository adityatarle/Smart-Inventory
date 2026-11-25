<?php

namespace App\Http\Requests\Accounting;

use Illuminate\Foundation\Http\FormRequest;

class ApplyPurchaseDebitNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('purchase_debit_notes.update') || false;
    }

    protected function prepareForValidation(): void
    {
        $applications = collect($this->input('applications', []))
            ->filter(fn ($row) => filled($row['amount'] ?? null) && (float) ($row['amount'] ?? 0) > 0)
            ->values()
            ->all();

        $this->merge(['applications' => $applications]);
    }

    public function rules(): array
    {
        return [
            'applications' => ['required', 'array', 'min:1'],
            'applications.*.supplier_bill_id' => ['required', 'integer', 'exists:supplier_bills,id'],
            'applications.*.amount' => ['required', 'numeric', 'gt:0'],
        ];
    }
}
