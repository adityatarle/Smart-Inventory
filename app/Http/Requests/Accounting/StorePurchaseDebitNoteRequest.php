<?php

namespace App\Http\Requests\Accounting;

use Illuminate\Foundation\Http\FormRequest;

class StorePurchaseDebitNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('purchase_debit_notes.create') || false;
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
            'supplier_bill_id' => $this->filled('supplier_bill_id') ? $this->integer('supplier_bill_id') : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'supplier_bill_id' => ['nullable', 'integer', 'exists:supplier_bills,id'],
            'supplier_return_reference' => ['nullable', 'string', 'max:120'],
            'debit_note_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'items.*.supplier_bill_item_id' => ['nullable', 'integer', 'exists:supplier_bill_items,id'],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'gte:0'],
            'items.*.discount_percent' => ['nullable', 'numeric', 'gte:0'],
            'items.*.tax_percent' => ['nullable', 'numeric', 'gte:0'],
            'items.*.line_type' => ['nullable', 'in:inventory,expense'],
            'applications' => ['nullable', 'array'],
            'applications.*.supplier_bill_id' => ['required_with:applications', 'integer', 'exists:supplier_bills,id'],
            'applications.*.amount' => ['required_with:applications', 'numeric', 'gt:0'],
        ];
    }
}
