<?php

namespace App\Services;

use App\Models\Dispatch;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use App\Models\WarehouseStock;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Sales returns: draft → post.
 * Only restock_quantity is received via InventoryService; rejected/non-restockable qty does not increase stock.
 */
class SalesReturnService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly ActivityLogger $logger,
    ) {
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function createDraft(SalesOrder $order, array $header, array $lines, ?int $dispatchId = null): SalesReturn
    {
        return DB::transaction(function () use ($order, $header, $lines, $dispatchId) {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $order->load('items');
            $this->assertReturnableOrder($order);

            $dispatch = null;
            if ($dispatchId) {
                $dispatch = Dispatch::query()->whereKey($dispatchId)->lockForUpdate()->firstOrFail();
                if ((int) $dispatch->sales_order_id !== (int) $order->id) {
                    throw ValidationException::withMessages(['dispatch_id' => 'Dispatch does not belong to this sales order.']);
                }
                if (! $dispatch->isPosted()) {
                    throw ValidationException::withMessages(['dispatch_id' => 'Only posted dispatches can be linked to a return.']);
                }
                $dispatch->load('items');
            }

            $return = SalesReturn::createTrusted([
                'return_number' => DocumentNumber::make('SRN'),
                'sales_order_id' => $order->id,
                'dispatch_id' => $dispatch?->id,
                'customer_id' => $order->customer_id,
                'warehouse_id' => $header['warehouse_id'] ?? $dispatch?->warehouse_id ?? $order->warehouse_id,
                'created_by' => Auth::id(),
                'status' => SalesReturn::STATUS_DRAFT,
                'return_date' => $header['return_date'] ?? now()->toDateString(),
                'reason' => $header['reason'] ?? null,
                'credit_note_reference' => $header['credit_note_reference'] ?? null,
                'remarks' => $header['remarks'] ?? null,
            ]);

            $this->syncLines($return, $order, $lines, $dispatch);
            $this->logger->log('sales_return.created', "Created return {$return->return_number}", 'sales_orders', $return);

            return $return->load(['items.product', 'salesOrder', 'warehouse', 'dispatch']);
        });
    }

    /**
     * Post return: bump returned_quantity; InventoryService::receive only for restock_quantity.
     */
    public function post(SalesReturn $return): SalesReturn
    {
        return DB::transaction(function () use ($return) {
            $return = SalesReturn::query()->whereKey($return->id)->lockForUpdate()->firstOrFail();

            if ($return->status === SalesReturn::STATUS_POSTED) {
                throw ValidationException::withMessages([
                    'return' => 'Return has already been posted. Duplicate posting is not allowed.',
                ]);
            }

            if ($return->status !== SalesReturn::STATUS_DRAFT) {
                throw ValidationException::withMessages(['return' => 'Only draft returns can be posted.']);
            }

            $return->load('items');
            if ($return->items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Add at least one return line before posting.']);
            }

            $order = SalesOrder::query()->whereKey($return->sales_order_id)->lockForUpdate()->firstOrFail();
            $order->load('items');
            $this->assertReturnableOrder($order);

            foreach ($return->items as $line) {
                $soItem = $order->items->firstWhere('id', $line->sales_order_item_id);
                if (! $soItem) {
                    throw ValidationException::withMessages(['items' => 'Return line references an invalid sales order item.']);
                }

                $qty = (int) $line->quantity;
                $returnable = $soItem->returnableQuantity();
                if ($qty > $returnable) {
                    throw ValidationException::withMessages([
                        'items' => "Cannot return {$qty} of {$soItem->sku}; returnable is {$returnable}.",
                    ]);
                }

                $accepted = (int) $line->accepted_quantity;
                $rejected = (int) $line->rejected_quantity;
                $restock = (int) $line->restock_quantity;

                if ($accepted + $rejected !== $qty) {
                    throw ValidationException::withMessages([
                        'items' => "Accepted + rejected must equal return qty for {$soItem->sku}.",
                    ]);
                }

                if ($restock > $accepted) {
                    throw ValidationException::withMessages([
                        'items' => "Restock qty cannot exceed accepted qty for {$soItem->sku}.",
                    ]);
                }

                if ($restock > 0) {
                    $unitCost = $line->unit_cost !== null
                        ? (float) $line->unit_cost
                        : $this->averageCost((int) $return->warehouse_id, (int) $line->product_id);

                    try {
                        $this->inventory->receive(
                            (int) $return->warehouse_id,
                            (int) $line->product_id,
                            $restock,
                            $unitCost,
                            $return,
                            Auth::id(),
                            "Sales return {$return->return_number} / SO {$order->order_number}",
                            $return->return_number,
                            $return->return_date?->toDateTime() ?? now()
                        );
                    } catch (InvalidArgumentException $e) {
                        throw ValidationException::withMessages(['stock' => $e->getMessage()]);
                    }
                }

                $soItem->updateTrusted([
                    'returned_quantity' => (int) $soItem->returned_quantity + $qty,
                ]);
            }

            $return->updateTrusted([
                'status' => SalesReturn::STATUS_POSTED,
                'posted_by' => Auth::id(),
                'posted_at' => now(),
            ]);

            $this->logger->log(
                'sales_return.posted',
                "Posted return {$return->return_number}",
                'sales_orders',
                $return,
                ['sales_order_id' => $order->id]
            );

            return $return->fresh(['items.product', 'salesOrder', 'warehouse', 'dispatch', 'postedBy', 'movements']);
        });
    }

    /**
     * Suggested return lines from SO (or a specific posted dispatch).
     *
     * @return list<array<string, mixed>>
     */
    public function suggestedLines(SalesOrder $order, ?Dispatch $dispatch = null): array
    {
        $order->loadMissing('items');
        $lines = [];

        if ($dispatch) {
            $dispatch->loadMissing('items');
            foreach ($dispatch->items as $dItem) {
                $soItem = $order->items->firstWhere('id', $dItem->sales_order_item_id);
                if (! $soItem) {
                    continue;
                }
                $returnable = $soItem->returnableQuantity();
                if ($returnable <= 0) {
                    continue;
                }
                $cap = min($returnable, (int) $dItem->quantity);
                if ($cap <= 0) {
                    continue;
                }
                $lines[] = $this->lineSuggestion($soItem, $cap, $dItem->id);
            }

            return $lines;
        }

        foreach ($order->items as $item) {
            $returnable = $item->returnableQuantity();
            if ($returnable <= 0) {
                continue;
            }
            $lines[] = $this->lineSuggestion($item, $returnable, null);
        }

        return $lines;
    }

    private function lineSuggestion(SalesOrderItem $item, int $suggested, ?int $dispatchItemId): array
    {
        return [
            'sales_order_item_id' => $item->id,
            'dispatch_item_id' => $dispatchItemId,
            'product_id' => $item->product_id,
            'sku' => $item->sku,
            'description' => $item->description,
            'quantity' => $suggested,
            'returnable' => $item->returnableQuantity(),
            'dispatched_quantity' => (int) $item->dispatched_quantity,
            'returned_quantity' => (int) $item->returned_quantity,
            'restock_quantity' => $suggested,
            'condition' => SalesReturnItem::CONDITION_GOOD,
        ];
    }

    private function syncLines(SalesReturn $return, SalesOrder $order, array $lines, ?Dispatch $dispatch): void
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['items' => 'At least one return line is required.']);
        }

        $headerReason = $return->reason;
        $seen = [];

        foreach ($lines as $line) {
            $soItemId = (int) ($line['sales_order_item_id'] ?? 0);
            $qty = (int) ($line['quantity'] ?? 0);

            if ($qty <= 0) {
                continue;
            }

            if (isset($seen[$soItemId])) {
                throw ValidationException::withMessages(['items' => 'Duplicate sales order items in return lines.']);
            }
            $seen[$soItemId] = true;

            $soItem = $order->items->firstWhere('id', $soItemId);
            if (! $soItem) {
                throw ValidationException::withMessages(['items' => 'Invalid sales order item on return.']);
            }

            $returnable = $soItem->returnableQuantity();
            if ($qty > $returnable) {
                throw ValidationException::withMessages([
                    'items' => "Quantity {$qty} exceeds returnable {$returnable} for {$soItem->sku}.",
                ]);
            }

            $condition = $line['condition'] ?? SalesReturnItem::CONDITION_GOOD;
            if (! in_array($condition, SalesReturnItem::CONDITIONS, true)) {
                throw ValidationException::withMessages(['items' => "Invalid condition for {$soItem->sku}."]);
            }

            $accepted = array_key_exists('accepted_quantity', $line)
                ? (int) $line['accepted_quantity']
                : $qty;
            $rejected = array_key_exists('rejected_quantity', $line)
                ? (int) $line['rejected_quantity']
                : max(0, $qty - $accepted);

            if ($accepted + $rejected !== $qty) {
                // Normalize: if only quantity given, treat as fully accepted
                $accepted = $qty;
                $rejected = 0;
            }

            $defaultRestock = $condition === SalesReturnItem::CONDITION_GOOD ? $accepted : 0;
            $restock = array_key_exists('restock_quantity', $line)
                ? (int) $line['restock_quantity']
                : $defaultRestock;

            if ($restock < 0 || $restock > $accepted) {
                throw ValidationException::withMessages([
                    'items' => "Restock quantity invalid for {$soItem->sku}.",
                ]);
            }

            $dispatchItemId = isset($line['dispatch_item_id']) ? (int) $line['dispatch_item_id'] : null;
            if ($dispatch && $dispatchItemId) {
                $dItem = $dispatch->items->firstWhere('id', $dispatchItemId);
                if (! $dItem || (int) $dItem->sales_order_item_id !== $soItemId) {
                    throw ValidationException::withMessages(['items' => 'Dispatch line mismatch on return.']);
                }
            } elseif ($dispatch && ! $dispatchItemId) {
                $dItem = $dispatch->items->firstWhere('sales_order_item_id', $soItemId);
                $dispatchItemId = $dItem?->id;
            }

            SalesReturnItem::createTrusted([
                'sales_return_id' => $return->id,
                'sales_order_item_id' => $soItem->id,
                'dispatch_item_id' => $dispatchItemId,
                'product_id' => $soItem->product_id,
                'quantity' => $qty,
                'accepted_quantity' => $accepted,
                'rejected_quantity' => $rejected,
                'restock_quantity' => $restock,
                'reason' => $line['reason'] ?? $headerReason,
                'condition' => $condition,
                'sku' => $soItem->sku,
                'description' => $soItem->description,
                'unit_cost' => $line['unit_cost'] ?? null,
                'notes' => $line['notes'] ?? null,
            ]);
        }

        if ($return->items()->count() === 0) {
            throw ValidationException::withMessages(['items' => 'At least one return line with quantity is required.']);
        }
    }

    private function assertReturnableOrder(SalesOrder $order): void
    {
        if (! in_array($order->status, [
            SalesOrder::STATUS_PARTIALLY_DISPATCHED,
            SalesOrder::STATUS_DISPATCHED,
            SalesOrder::STATUS_DELIVERED,
        ], true)) {
            throw ValidationException::withMessages([
                'order' => 'Only partially dispatched, dispatched, or delivered sales orders can have returns.',
            ]);
        }

        $hasDispatched = $order->items->contains(fn (SalesOrderItem $i) => (int) $i->dispatched_quantity > 0);
        if (! $hasDispatched) {
            throw ValidationException::withMessages([
                'order' => 'No dispatched quantity available to return.',
            ]);
        }
    }

    private function averageCost(int $warehouseId, int $productId): ?float
    {
        $stock = WarehouseStock::query()
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->first();

        return $stock ? (float) $stock->average_cost : null;
    }
}
