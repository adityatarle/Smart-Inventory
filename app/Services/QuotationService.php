<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\SalesOrder;
use App\Support\DocumentNumber;
use App\Support\DocumentPricing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuotationService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly SalesOrderService $salesOrders,
    ) {
    }

    public function createDraft(array $header, array $items): Quotation
    {
        $this->assertItems($items);
        $customer = Customer::query()->findOrFail($header['customer_id']);

        return DB::transaction(function () use ($header, $items, $customer) {
            $totals = $this->calculateTotals($items);
            $addresses = $this->resolveAddresses($customer, $header);

            $quotation = Quotation::createTrusted([
                'quotation_number' => DocumentNumber::make('QT'),
                'customer_id' => $customer->id,
                'warehouse_id' => $header['warehouse_id'],
                'sales_person_id' => $header['sales_person_id'] ?? $customer->sales_person_id,
                'sales_partner_id' => $header['sales_partner_id'] ?? $customer->sales_partner_id,
                'created_by' => Auth::id(),
                'status' => Quotation::STATUS_DRAFT,
                'quotation_date' => $header['quotation_date'] ?? now()->toDateString(),
                'valid_until' => $header['valid_until'] ?? now()->addDays(14)->toDateString(),
                'billing_address' => $addresses['billing_address'],
                'shipping_address' => $addresses['shipping_address'],
                'subtotal' => $totals['subtotal'],
                'discount_amount' => $totals['discount_amount'],
                'tax_amount' => $totals['tax_amount'],
                'total' => $totals['total'],
                'notes' => $header['notes'] ?? null,
                'terms' => $header['terms'] ?? null,
            ]);

            $this->syncItems($quotation, $items);
            $this->logger->log('quotation.created', "Created quotation {$quotation->quotation_number}", 'quotations', $quotation);

            return $quotation->load(['items.product', 'customer', 'warehouse']);
        });
    }

    public function updateDraft(Quotation $quotation, array $header, array $items): Quotation
    {
        $this->assertDraftEditable($quotation);
        $this->assertItems($items);
        $customer = Customer::query()->findOrFail($header['customer_id']);

        return DB::transaction(function () use ($quotation, $header, $items, $customer) {
            $quotation = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            $this->assertDraftEditable($quotation);

            $totals = $this->calculateTotals($items);
            $addresses = $this->resolveAddresses($customer, $header);

            $quotation->updateTrusted([
                'customer_id' => $customer->id,
                'warehouse_id' => $header['warehouse_id'],
                'sales_person_id' => $header['sales_person_id'] ?? $customer->sales_person_id,
                'sales_partner_id' => $header['sales_partner_id'] ?? $customer->sales_partner_id,
                'quotation_date' => $header['quotation_date'] ?? $quotation->quotation_date,
                'valid_until' => $header['valid_until'] ?? $quotation->valid_until,
                'billing_address' => $addresses['billing_address'],
                'shipping_address' => $addresses['shipping_address'],
                'subtotal' => $totals['subtotal'],
                'discount_amount' => $totals['discount_amount'],
                'tax_amount' => $totals['tax_amount'],
                'total' => $totals['total'],
                'notes' => $header['notes'] ?? null,
                'terms' => $header['terms'] ?? null,
            ]);

            $quotation->items()->delete();
            $this->syncItems($quotation, $items);
            $this->logger->log('quotation.updated', "Updated quotation {$quotation->quotation_number}", 'quotations', $quotation);

            return $quotation->load(['items.product', 'customer', 'warehouse']);
        });
    }

    public function send(Quotation $quotation): Quotation
    {
        return DB::transaction(function () use ($quotation) {
            $quotation = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            $this->expireIfNeeded($quotation);

            if ($quotation->status === Quotation::STATUS_SENT) {
                throw ValidationException::withMessages(['status' => 'Quotation is already sent.']);
            }

            if ($quotation->status !== Quotation::STATUS_DRAFT) {
                throw ValidationException::withMessages(['status' => 'Only draft quotations can be sent.']);
            }

            $quotation->load('items');
            if ($quotation->items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Add at least one line item before sending.']);
            }

            $quotation->updateTrusted([
                'status' => Quotation::STATUS_SENT,
                'sent_at' => now(),
            ]);

            $this->logger->log('quotation.sent', "Sent quotation {$quotation->quotation_number}", 'quotations', $quotation);

            return $quotation->fresh(['items.product', 'customer']);
        });
    }

    public function accept(Quotation $quotation): Quotation
    {
        return DB::transaction(function () use ($quotation) {
            $quotation = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            $this->expireIfNeeded($quotation);

            if ($quotation->status === Quotation::STATUS_EXPIRED) {
                throw ValidationException::withMessages(['status' => 'Expired quotations cannot be accepted.']);
            }

            if ($quotation->status !== Quotation::STATUS_SENT) {
                throw ValidationException::withMessages(['status' => 'Only sent quotations can be accepted.']);
            }

            $quotation->updateTrusted([
                'status' => Quotation::STATUS_ACCEPTED,
                'accepted_at' => now(),
            ]);

            $this->logger->log('quotation.accepted', "Accepted quotation {$quotation->quotation_number}", 'quotations', $quotation);

            return $quotation->fresh();
        });
    }

    public function reject(Quotation $quotation, string $reason): Quotation
    {
        return DB::transaction(function () use ($quotation, $reason) {
            $quotation = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();

            if (! in_array($quotation->status, [Quotation::STATUS_SENT, Quotation::STATUS_DRAFT], true)) {
                throw ValidationException::withMessages(['status' => 'Only draft or sent quotations can be rejected.']);
            }

            if (trim($reason) === '') {
                throw ValidationException::withMessages(['rejection_reason' => 'Rejection reason is required.']);
            }

            $quotation->updateTrusted([
                'status' => Quotation::STATUS_REJECTED,
                'rejected_at' => now(),
                'rejection_reason' => $reason,
            ]);

            $this->logger->log('quotation.rejected', "Rejected quotation {$quotation->quotation_number}", 'quotations', $quotation);

            return $quotation->fresh();
        });
    }

    public function expire(Quotation $quotation): Quotation
    {
        return DB::transaction(function () use ($quotation) {
            $quotation = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();

            if (in_array($quotation->status, [Quotation::STATUS_CONVERTED, Quotation::STATUS_REJECTED, Quotation::STATUS_EXPIRED], true)) {
                throw ValidationException::withMessages(['status' => 'This quotation cannot be expired.']);
            }

            $quotation->updateTrusted([
                'status' => Quotation::STATUS_EXPIRED,
                'expired_at' => now(),
            ]);

            $this->logger->log('quotation.expired', "Expired quotation {$quotation->quotation_number}", 'quotations', $quotation);

            return $quotation->fresh();
        });
    }

    /**
     * Convert an accepted quotation into a draft sales order.
     * Preserves the original quotation; prevents duplicate conversion and expired conversion.
     */
    public function convertToSalesOrder(Quotation $quotation): SalesOrder
    {
        // Commit auto-expiry in its own transaction so a rejected convert cannot roll it back.
        $quotation = DB::transaction(function () use ($quotation) {
            $quotation = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            $this->expireIfNeeded($quotation);

            return $quotation->fresh();
        });

        if ($quotation->status === Quotation::STATUS_EXPIRED || $quotation->isPastExpiry()) {
            throw ValidationException::withMessages(['status' => 'Expired quotations cannot be converted.']);
        }

        return DB::transaction(function () use ($quotation) {
            $quotation = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();

            if ($quotation->status === Quotation::STATUS_CONVERTED || $quotation->converted_sales_order_id) {
                throw ValidationException::withMessages(['status' => 'Quotation has already been converted.']);
            }

            if ($quotation->status === Quotation::STATUS_EXPIRED || $quotation->isPastExpiry()) {
                throw ValidationException::withMessages(['status' => 'Expired quotations cannot be converted.']);
            }

            if ($quotation->status !== Quotation::STATUS_ACCEPTED) {
                throw ValidationException::withMessages(['status' => 'Only accepted quotations can be converted.']);
            }

            $quotation->load(['items', 'customer']);

            if ($quotation->items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Quotation has no line items to convert.']);
            }

            $order = $this->salesOrders->createFromQuotation($quotation);

            $quotation->updateTrusted([
                'status' => Quotation::STATUS_CONVERTED,
                'converted_at' => now(),
                'converted_sales_order_id' => $order->id,
            ]);

            $this->logger->log(
                'quotation.converted',
                "Converted quotation {$quotation->quotation_number} to {$order->order_number}",
                'quotations',
                $quotation,
                ['sales_order_id' => $order->id]
            );

            return $order->load(['items.product', 'customer', 'warehouse']);
        });
    }

    public function duplicate(Quotation $source): Quotation
    {
        $source->load(['items', 'customer']);

        $header = [
            'customer_id' => $source->customer_id,
            'warehouse_id' => $source->warehouse_id,
            'sales_person_id' => $source->sales_person_id,
            'sales_partner_id' => $source->sales_partner_id,
            'quotation_date' => now()->toDateString(),
            'valid_until' => now()->addDays(14)->toDateString(),
            'billing_address' => $source->billing_address,
            'shipping_address' => $source->shipping_address,
            'notes' => $source->notes,
            'terms' => $source->terms,
        ];

        $items = $source->items->map(fn (QuotationItem $item) => [
            'product_id' => $item->product_id,
            'quantity' => $item->quantity,
            'unit_price' => (float) $item->unit_price,
            'discount_percent' => (float) $item->discount_percent,
            'tax_percent' => (float) $item->tax_percent,
            'description' => $item->description,
        ])->all();

        $copy = $this->createDraft($header, $items);
        $this->logger->log(
            'quotation.duplicated',
            "Duplicated quotation {$source->quotation_number} as {$copy->quotation_number}",
            'quotations',
            $copy,
            ['source_id' => $source->id]
        );

        return $copy;
    }

    public function calculateTotals(array $items): array
    {
        return DocumentPricing::calculateTotals($items);
    }

    public function lineAmounts(array $item): array
    {
        return DocumentPricing::lineAmounts($item);
    }

    private function syncItems(Quotation $quotation, array $items): void
    {
        $productIds = collect($items)->pluck('product_id')->unique()->all();
        $products = Product::query()->whereIn('id', $productIds)->get()->keyBy('id');

        foreach ($items as $item) {
            $product = $products->get((int) $item['product_id']);
            if (! $product) {
                throw ValidationException::withMessages(['items' => 'One or more products are invalid.']);
            }

            $amounts = $this->lineAmounts($item);

            QuotationItem::createTrusted([
                'quotation_id' => $quotation->id,
                'product_id' => $product->id,
                'sku' => $product->sku,
                'description' => $item['description'] ?? ($product->description ?: $product->name),
                'quantity' => (int) $item['quantity'],
                'unit_price' => round((float) $item['unit_price'], 4),
                'discount_percent' => round((float) ($item['discount_percent'] ?? 0), 2),
                'tax_percent' => round((float) ($item['tax_percent'] ?? 0), 2),
                'discount_amount' => $amounts['discount_amount'],
                'tax_amount' => $amounts['tax_amount'],
                'line_subtotal' => $amounts['line_subtotal'],
                'line_total' => $amounts['line_total'],
            ]);
        }
    }

    private function resolveAddresses(Customer $customer, array $header): array
    {
        return [
            'billing_address' => $header['billing_address'] ?? $customer->billing_address,
            'shipping_address' => $header['shipping_address'] ?? $customer->shipping_address ?? $customer->billing_address,
        ];
    }

    private function expireIfNeeded(Quotation $quotation): void
    {
        // Drafts stay editable so validity can be extended; only live quotes auto-expire.
        if (! in_array($quotation->status, [Quotation::STATUS_SENT, Quotation::STATUS_ACCEPTED], true)) {
            return;
        }

        if ($quotation->isPastExpiry()) {
            $quotation->updateTrusted([
                'status' => Quotation::STATUS_EXPIRED,
                'expired_at' => $quotation->expired_at ?? now(),
            ]);
            $quotation->refresh();
        }
    }

    private function assertItems(array $items): void
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'At least one line item is required.']);
        }
    }

    private function assertDraftEditable(Quotation $quotation): void
    {
        if (! $quotation->isEditable()) {
            throw ValidationException::withMessages(['quotation' => 'Only draft quotations can be edited.']);
        }
    }
}
