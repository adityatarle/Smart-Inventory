<?php

namespace App\Services;

use App\Models\BlanketOrder;
use App\Models\BlanketOrderItem;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Support\DocumentNumber;
use App\Support\DocumentPricing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesOrderService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly StockReservationService $reservations,
    ) {
    }

    public function createDraft(array $header, array $items): SalesOrder
    {
        $this->assertItems($items);
        $customer = Customer::query()->findOrFail($header['customer_id']);

        return DB::transaction(function () use ($header, $items, $customer) {
            if (! empty($header['blanket_order_id'])) {
                $this->consumeBlanketQuantities((int) $header['blanket_order_id'], $items);
            }

            $totals = $this->calculateTotals($items);
            $addresses = $this->resolveAddresses($customer, $header);

            $order = SalesOrder::createTrusted([
                'order_number' => DocumentNumber::make('SO'),
                'warehouse_id' => $header['warehouse_id'],
                'customer_id' => $customer->id,
                'sales_person_id' => $header['sales_person_id'] ?? $customer->sales_person_id,
                'sales_partner_id' => $header['sales_partner_id'] ?? $customer->sales_partner_id,
                'quotation_id' => $header['quotation_id'] ?? null,
                'blanket_order_id' => $header['blanket_order_id'] ?? null,
                'created_by' => Auth::id(),
                'customer_name' => $customer->name,
                'order_date' => $header['order_date'] ?? now()->toDateString(),
                'expected_delivery_date' => $header['expected_delivery_date'] ?? null,
                'billing_address' => $addresses['billing_address'],
                'shipping_address' => $addresses['shipping_address'],
                'payment_terms' => $header['payment_terms'] ?? $customer->payment_terms,
                'status' => SalesOrder::STATUS_DRAFT,
                'subtotal' => $totals['subtotal'],
                'discount_amount' => $totals['discount_amount'],
                'tax_amount' => $totals['tax_amount'],
                'total' => $totals['total'],
                'notes' => $header['notes'] ?? null,
            ]);

            $this->syncItems($order, $items);
            $this->logger->log('sales_order.created', "Created sales order {$order->order_number}", 'sales_orders', $order);

            return $order->load(['items.product', 'customer', 'warehouse']);
        });
    }

    public function updateDraft(SalesOrder $order, array $header, array $items): SalesOrder
    {
        $this->assertEditable($order);
        $this->assertItems($items);
        $customer = Customer::query()->findOrFail($header['customer_id']);

        return DB::transaction(function () use ($order, $header, $items, $customer) {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertEditable($order);

            $totals = $this->calculateTotals($items);
            $addresses = $this->resolveAddresses($customer, $header);

            $order->updateTrusted([
                'warehouse_id' => $header['warehouse_id'],
                'customer_id' => $customer->id,
                'sales_person_id' => $header['sales_person_id'] ?? $customer->sales_person_id,
                'sales_partner_id' => $header['sales_partner_id'] ?? $customer->sales_partner_id,
                'quotation_id' => $header['quotation_id'] ?? $order->quotation_id,
                'blanket_order_id' => $header['blanket_order_id'] ?? $order->blanket_order_id,
                'customer_name' => $customer->name,
                'order_date' => $header['order_date'] ?? $order->order_date,
                'expected_delivery_date' => $header['expected_delivery_date'] ?? null,
                'billing_address' => $addresses['billing_address'],
                'shipping_address' => $addresses['shipping_address'],
                'payment_terms' => $header['payment_terms'] ?? $customer->payment_terms,
                'subtotal' => $totals['subtotal'],
                'discount_amount' => $totals['discount_amount'],
                'tax_amount' => $totals['tax_amount'],
                'total' => $totals['total'],
                'notes' => $header['notes'] ?? null,
                'status' => SalesOrder::STATUS_DRAFT,
                'rejection_reason' => null,
                'rejected_by' => null,
                'rejected_at' => null,
            ]);


            $order->items()->delete();
            $this->syncItems($order, $items);
            $this->logger->log('sales_order.updated', "Updated sales order {$order->order_number}", 'sales_orders', $order);

            return $order->load(['items.product', 'customer', 'warehouse']);
        });
    }

    /**
     * Create a draft sales order from an accepted quotation (used by QuotationService).
     */
    public function createFromQuotation(Quotation $quotation): SalesOrder
    {
        $quotation->loadMissing(['items', 'customer']);

        $header = [
            'customer_id' => $quotation->customer_id,
            'warehouse_id' => $quotation->warehouse_id,
            'sales_person_id' => $quotation->sales_person_id,
            'sales_partner_id' => $quotation->sales_partner_id,
            'quotation_id' => $quotation->id,
            'order_date' => now()->toDateString(),
            'billing_address' => $quotation->billing_address,
            'shipping_address' => $quotation->shipping_address,
            'payment_terms' => $quotation->customer?->payment_terms,
            'notes' => trim(($quotation->notes ? $quotation->notes."\n" : '').'Converted from '.$quotation->quotation_number),
        ];

        $items = $quotation->items->map(fn ($item) => [
            'product_id' => $item->product_id,
            'quantity' => $item->quantity,
            'unit_price' => (float) $item->unit_price,
            'discount_percent' => (float) $item->discount_percent,
            'tax_percent' => (float) $item->tax_percent,
            'description' => $item->description,
        ])->all();

        return $this->createDraft($header, $items);
    }

    public function submit(SalesOrder $order): SalesOrder
    {
        return DB::transaction(function () use ($order) {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->status === SalesOrder::STATUS_PENDING_APPROVAL) {
                throw ValidationException::withMessages(['order' => 'Sales order is already pending approval.']);
            }

            if (! in_array($order->status, [SalesOrder::STATUS_DRAFT, SalesOrder::STATUS_REJECTED], true)) {
                throw ValidationException::withMessages(['order' => 'Only draft or rejected sales orders can be submitted.']);
            }

            $order->load('items');
            if ($order->items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Add at least one line item before submitting.']);
            }

            $order->updateTrusted([
                'status' => SalesOrder::STATUS_PENDING_APPROVAL,
                'submitted_by' => Auth::id(),
                'submitted_at' => now(),
                'rejection_reason' => null,
                'rejected_by' => null,
                'rejected_at' => null,
            ]);


            $this->logger->log('sales_order.submitted', "Submitted sales order {$order->order_number}", 'sales_orders', $order);

            return $order->fresh(['items.product', 'customer', 'warehouse', 'submitter']);
        });
    }

    public function cancel(SalesOrder $order, ?string $reason = null): SalesOrder
    {
        return DB::transaction(function () use ($order, $reason) {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $order->load('items');

            if ($order->status === SalesOrder::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['order' => 'Sales order is already cancelled.']);
            }

            if (! $order->isCancellable()) {
                throw ValidationException::withMessages([
                    'order' => 'This sales order cannot be cancelled in its current status.',
                ]);
            }

            $dispatched = (int) $order->items->sum('dispatched_quantity');
            if ($dispatched > 0) {
                throw ValidationException::withMessages([
                    'order' => 'Orders with dispatched quantities cannot be cancelled.',
                ]);
            }

            // Release any active stock reservation before cancelling.
            $this->reservations->releaseForOrder($order, 'Released on order cancellation');

            $order->updateTrusted([
                'status' => SalesOrder::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);


            $this->logger->log('sales_order.cancelled', "Cancelled sales order {$order->order_number}", 'sales_orders', $order);

            return $order->fresh();
        });
    }

    public function calculateTotals(array $items): array
    {
        return DocumentPricing::calculateTotals($items);
    }

    public function lineAmounts(array $item): array
    {
        return DocumentPricing::lineAmounts($item);
    }

    private function syncItems(SalesOrder $order, array $items): void
    {
        $productIds = collect($items)->pluck('product_id')->unique()->all();
        $products = Product::query()->whereIn('id', $productIds)->get()->keyBy('id');

        foreach ($items as $item) {
            $product = $products->get((int) $item['product_id']);
            if (! $product) {
                throw ValidationException::withMessages(['items' => 'One or more products are invalid.']);
            }

            $amounts = $this->lineAmounts($item);

            SalesOrderItem::createTrusted([
                'sales_order_id' => $order->id,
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
                'reserved_quantity' => 0,
                'picked_quantity' => 0,
                'packed_quantity' => 0,
                'dispatched_quantity' => 0,
                'returned_quantity' => 0,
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

    private function consumeBlanketQuantities(int $blanketOrderId, array $items): void
    {
        $blanket = BlanketOrder::query()->whereKey($blanketOrderId)->lockForUpdate()->firstOrFail();

        if ($blanket->status !== 'active') {
            throw ValidationException::withMessages(['blanket_order_id' => 'Blanket order is not active.']);
        }

        foreach ($items as $item) {
            $line = BlanketOrderItem::query()
                ->where('blanket_order_id', $blanket->id)
                ->where('product_id', $item['product_id'])
                ->lockForUpdate()
                ->first();

            if (! $line) {
                throw ValidationException::withMessages([
                    'items' => 'Product is not part of the selected blanket order.',
                ]);
            }

            if ($line->remainingQuantity() < (int) $item['quantity']) {
                throw ValidationException::withMessages([
                    'items' => 'Blanket remaining qty exceeded for product #'.$item['product_id'].'. Remaining: '.$line->remainingQuantity(),
                ]);
            }

            $line->increment('ordered_quantity', (int) $item['quantity']);
        }

        $blanket->load('items');
        if ($blanket->items->every(fn (BlanketOrderItem $i) => $i->remainingQuantity() === 0)) {
            $blanket->update(['status' => 'completed']);
        }
    }

    private function assertItems(array $items): void
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'At least one line item is required.']);
        }
    }

    private function assertEditable(SalesOrder $order): void
    {
        if (! $order->isEditable()) {
            throw ValidationException::withMessages(['order' => 'Only draft or rejected sales orders can be edited.']);
        }
    }
}
