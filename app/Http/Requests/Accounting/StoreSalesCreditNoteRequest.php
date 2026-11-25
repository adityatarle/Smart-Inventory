<?php

namespace App\Http\Requests\Accounting;

use Illuminate\Foundation\Http\FormRequest;

class StoreSalesCreditNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('sales_credit_notes.create') || false;
    }

    protected function prepareForValidation(): void
    {
        $items = collect($this->input('items', []))
            ->filter(fn ($row) => filled($row['unit_price'] ?? null) || filled($row['quantity'] ?? null) || filled($row['description'] ?? null))
            ->values()
            ->all();

        $applications = collect($this->input('applications', []))
            ->filter(fn ($row) => filled($row['amount'] ?? null) && (float) ($row['amount'] ?? 0) > 0)
            ->values()
            ->all();

        $this->merge([
            'items' => $items,
            'applications' => $applications === [] ? null : $applications,
            'sales_invoice_id' => $this->filled('sales_invoice_id') ? $this->integer('sales_invoice_id') : null,
            'sales_return_id' => $this->filled('sales_return_id') ? $this->integer('sales_return_id') : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'sales_invoice_id' => ['nullable', 'integer', 'exists:sales_invoices,id'],
            'sales_return_id' => ['nullable', 'integer', 'exists:sales_returns,id'],
            'credit_note_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'items.*.sales_invoice_item_id' => ['nullable', 'integer', 'exists:sales_invoice_items,id'],
            'items.*.sales_return_item_id' => ['nullable', 'integer', 'exists:sales_return_items,id'],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'gte:0'],
            'items.*.discount_percent' => ['nullable', 'numeric', 'gte:0'],
            'items.*.tax_percent' => ['nullable', 'numeric', 'gte:0'],
            'applications' => ['nullable', 'array'],
            'applications.*.sales_invoice_id' => ['required_with:applications', 'integer', 'exists:sales_invoices,id'],
            'applications.*.amount' => ['required_with:applications', 'numeric', 'gt:0'],
        ];
    }
}
