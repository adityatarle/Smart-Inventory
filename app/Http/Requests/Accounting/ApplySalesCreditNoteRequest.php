<?php

namespace App\Http\Requests\Accounting;

use Illuminate\Foundation\Http\FormRequest;

class ApplySalesCreditNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('sales_credit_notes.update') || false;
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
            'applications.*.sales_invoice_id' => ['required', 'integer', 'exists:sales_invoices,id'],
            'applications.*.amount' => ['required', 'numeric', 'gt:0'],
        ];
    }
}
