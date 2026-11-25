<?php

namespace App\Services;

use App\Models\Dispatch;
use App\Models\DispatchItem;
use App\Models\PickList;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class DispatchService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly StockReservationService $reservations,
        private readonly ActivityLogger $logger,
    ) {
    }

    /**
     * Create a draft dispatch for a processing / partially dispatched sales order.
     *
     * @param  array<int, array{sales_order_item_id:int, quantity:int}>  $lines
     */
    public function createDraft(SalesOrder $order, array $header, array $lines, ?int $pickListId = null): Dispatch
    {
        return DB::transaction(function () use ($order, $header, $lines, $pickListId) {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $order->load('items');
            $this->assertDispatchableOrder($order);

            if ($pickListId) {
                $pickList = PickList::query()->whereKey($pickListId)->lockForUpdate()->firstOrFail();
                if ((int) $pickList->sales_order_id !== (int) $order->id) {
                    throw ValidationException::withMessages(['pick_list_id' => 'Pick list does not belong to this sales order.']);
                }
                if ($pickList->status !== PickList::STATUS_PACKED) {
                    throw ValidationException::withMessages(['pick_list_id' => 'Only packed pick lists can be dispatched.']);
                }
            }

            $dispatch = Dispatch::createTrusted([
                'dispatch_number' => DocumentNumber::make('DSP'),
                'sales_order_id' => $order->id,
                'customer_id' => $order->customer_id,
                'warehouse_id' => $header['warehouse_id'] ?? $order->warehouse_id,
                'pick_list_id' => $pickListId,
                'created_by' => Auth::id(),
                'status' => Dispatch::STATUS_DRAFT,
                'dispatch_date' => $header['dispatch_date'] ?? now()->toDateString(),
                'transporter' => $header['transporter'] ?? null,
                'vehicle_number' => $header['vehicle_number'] ?? null,
                'tracking_number' => $header['tracking_number'] ?? null,
                'courier_details' => $header['courier_details'] ?? null,
                'remarks' => $header['remarks'] ?? null,
            ]);

            $this->syncLines($dispatch, $order, $lines);
            $this->logger->log('dispatch.created', "Created dispatch {$dispatch->dispatch_number}", 'sales_orders', $dispatch);

            return $dispatch->load(['items.product', 'salesOrder', 'warehouse']);
        });
    }

    public function updateDraft(Dispatch $dispatch, array $header, array $lines): Dispatch
    {
        return DB::transaction(function () use ($dispatch, $header, $lines) {
            $dispatch = Dispatch::query()->whereKey($dispatch->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($dispatch);

            $order = SalesOrder::query()->whereKey($dispatch->sales_order_id)->lockForUpdate()->firstOrFail();
            $order->load('items');
            $this->assertDispatchableOrder($order);

            $dispatch->updateTrusted([
                'warehouse_id' => $header['warehouse_id'] ?? $order->warehouse_id,
                'dispatch_date' => $header['dispatch_date'] ?? $dispatch->dispatch_date,
                'transporter' => $header['transporter'] ?? null,
                'vehicle_number' => $header['vehicle_number'] ?? null,
                'tracking_number' => $header['tracking_number'] ?? null,
                'courier_details' => $header['courier_details'] ?? null,
                'remarks' => $header['remarks'] ?? null,
            ]);


            $dispatch->items()->delete();
            $this->syncLines($dispatch, $order, $lines);
            $this->logger->log('dispatch.updated', "Updated dispatch {$dispatch->dispatch_number}", 'sales_orders', $dispatch);

            return $dispatch->load(['items.product', 'salesOrder', 'warehouse']);
        });
    }

    /**
     * Post dispatch: release reservation, InventoryService::issue, update SO lines/status.
     * Idempotent guard against duplicate posting.
     */
    public function post(Dispatch $dispatch): Dispatch
    {
        return DB::transaction(function () use ($dispatch) {
            $dispatch = Dispatch::query()->whereKey($dispatch->id)->lockForUpdate()->firstOrFail();

            if ($dispatch->status === Dispatch::STATUS_POSTED) {
                throw ValidationException::withMessages([
                    'dispatch' => 'Dispatch has already been posted. Duplicate posting is not allowed.',
                ]);
            }

            if ($dispatch->status !== Dispatch::STATUS_DRAFT) {
                throw ValidationException::withMessages(['dispatch' => 'Only draft dispatches can be posted.']);
            }

            $dispatch->load('items');
            if ($dispatch->items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Add at least one dispatch line before posting.']);
            }

            $order = SalesOrder::query()->whereKey($dispatch->sales_order_id)->lockForUpdate()->firstOrFail();
            $order->load('items');
            $this->assertDispatchableOrder($order);

            $reservation = $this->reservations->activeReservationFor($order);
            if (! $reservation) {
                throw ValidationException::withMessages([
                    'order' => 'An active stock reservation is required to post dispatch.',
                ]);
            }
            $reservation->load('items');

            foreach ($dispatch->items as $line) {
                $soItem = $order->items->firstWhere('id', $line->sales_order_item_id);
                if (! $soItem) {
                    throw ValidationException::withMessages(['items' => 'Dispatch line references an invalid sales order item.']);
                }

                $qty = (int) $line->quantity;
                $outstanding = max(0, (int) $soItem->quantity - (int) $soItem->dispatched_quantity);
                if ($qty > $outstanding) {
                    throw ValidationException::withMessages([
                        'items' => "Cannot dispatch {$qty} of {$soItem->sku}; outstanding is {$outstanding}.",
                    ]);
                }

                $resItem = $reservation->items->firstWhere('sales_order_item_id', $soItem->id);
                if (! $resItem || $resItem->remainingQuantity() < $qty) {
                    $remaining = $resItem?->remainingQuantity() ?? 0;
                    throw ValidationException::withMessages([
                        'items' => "Insufficient reserved qty for {$soItem->sku}. Reserved remaining: {$remaining}.",
                    ]);
                }

                // 1) Release reservation first so ATP rises for this qty (same outer transaction).
                //    InventoryService::post then enforces newQty >= reserved under lock — without
                //    double-counting the released units as still reserved.
                $this->reservations->releaseQuantity($resItem, $qty);

                // 2) Physical stock-out via InventoryService only (ATP checked under lock)
                try {
                    $this->inventory->issue(
                        (int) $dispatch->warehouse_id,
                        (int) $line->product_id,
                        $qty,
                        $dispatch,
                        Auth::id(),
                        "Dispatch {$dispatch->dispatch_number} / SO {$order->order_number}",
                        $dispatch->dispatch_number,
                        $dispatch->dispatch_date?->toDateTime() ?? now()
                    );
                } catch (InvalidArgumentException $e) {
                    throw ValidationException::withMessages(['stock' => $e->getMessage()]);
                }

                $soItem->updateTrusted([
                    'dispatched_quantity' => (int) $soItem->dispatched_quantity + $qty,
                ]);
            }

            $dispatch->updateTrusted([
                'status' => Dispatch::STATUS_POSTED,
                'posted_by' => Auth::id(),
                'posted_at' => now(),
            ]);


            $this->refreshOrderDispatchStatus($order->fresh(['items']));

            $this->logger->log(
                'dispatch.posted',
                "Posted dispatch {$dispatch->dispatch_number}",
                'sales_orders',
                $dispatch,
                ['sales_order_id' => $order->id]
            );

            return $dispatch->fresh(['items.product', 'salesOrder', 'warehouse', 'postedBy']);
        });
    }

    public function suggestedLines(SalesOrder $order, ?PickList $pickList = null): array
    {
        $order->loadMissing('items');
        $lines = [];

        foreach ($order->items as $item) {
            $outstanding = max(0, (int) $item->quantity - (int) $item->dispatched_quantity);
            if ($outstanding <= 0) {
                continue;
            }

            if ($pickList) {
                $pickItem = $pickList->items->firstWhere('sales_order_item_id', $item->id);
                if (! $pickItem) {
                    continue;
                }
                $alreadyFromPacked = min((int) $item->dispatched_quantity, (int) $pickItem->packed_quantity);
                $suggested = min($outstanding, max(0, (int) $pickItem->packed_quantity - $alreadyFromPacked));
            } else {
                $packLeft = max(0, (int) $item->packed_quantity - (int) $item->dispatched_quantity);
                $suggested = $packLeft > 0 ? min($outstanding, $packLeft) : $outstanding;
            }

            if ($suggested <= 0) {
                continue;
            }

            $lines[] = [
                'sales_order_item_id' => $item->id,
                'product_id' => $item->product_id,
                'sku' => $item->sku,
                'description' => $item->description,
                'quantity' => $suggested,
                'outstanding' => $outstanding,
                'packed_quantity' => (int) $item->packed_quantity,
                'dispatched_quantity' => (int) $item->dispatched_quantity,
            ];
        }

        return $lines;
    }

    private function syncLines(Dispatch $dispatch, SalesOrder $order, array $lines): void
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['items' => 'At least one dispatch line is required.']);
        }

        $seen = [];
        foreach ($lines as $line) {
            $soItemId = (int) ($line['sales_order_item_id'] ?? 0);
            $qty = (int) ($line['quantity'] ?? 0);

            if ($qty <= 0) {
                continue;
            }

            if (isset($seen[$soItemId])) {
                throw ValidationException::withMessages(['items' => 'Duplicate sales order items in dispatch lines.']);
            }
            $seen[$soItemId] = true;

            $soItem = $order->items->firstWhere('id', $soItemId);
            if (! $soItem) {
                throw ValidationException::withMessages(['items' => 'Invalid sales order item on dispatch.']);
            }

            $outstanding = max(0, (int) $soItem->quantity - (int) $soItem->dispatched_quantity);
            if ($qty > $outstanding) {
                throw ValidationException::withMessages([
                    'items' => "Quantity {$qty} exceeds outstanding {$outstanding} for {$soItem->sku}.",
                ]);
            }

            DispatchItem::createTrusted([
                'dispatch_id' => $dispatch->id,
                'sales_order_item_id' => $soItem->id,
                'product_id' => $soItem->product_id,
                'quantity' => $qty,
                'sku' => $soItem->sku,
                'description' => $soItem->description,
            ]);
        }

        if ($dispatch->items()->count() === 0) {
            throw ValidationException::withMessages(['items' => 'At least one dispatch line with quantity is required.']);
        }
    }

    private function refreshOrderDispatchStatus(SalesOrder $order): void
    {
        $order->load('items');
        $totalOrdered = (int) $order->items->sum('quantity');
        $totalDispatched = (int) $order->items->sum('dispatched_quantity');

        if ($totalDispatched <= 0) {
            return;
        }

        if ($totalDispatched >= $totalOrdered) {
            $order->updateTrusted([
                'status' => SalesOrder::STATUS_DISPATCHED,
                'fulfilled_at' => $order->fulfilled_at ?? now(),
            ]);
        } else {
            $order->updateTrusted([
                'status' => SalesOrder::STATUS_PARTIALLY_DISPATCHED,
            ]);
        }

    }

    private function assertDispatchableOrder(SalesOrder $order): void
    {
        if (! in_array($order->status, [
            SalesOrder::STATUS_PROCESSING,
            SalesOrder::STATUS_PARTIALLY_DISPATCHED,
        ], true)) {
            throw ValidationException::withMessages([
                'order' => 'Only processing or partially dispatched sales orders can be dispatched.',
            ]);
        }
    }

    private function assertDraft(Dispatch $dispatch): void
    {
        if (! $dispatch->isDraft()) {
            throw ValidationException::withMessages(['dispatch' => 'Only draft dispatches can be edited.']);
        }
    }
}
