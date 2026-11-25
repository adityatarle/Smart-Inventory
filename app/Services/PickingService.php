<?php

namespace App\Services;

use App\Models\PickList;
use App\Models\PickListItem;
use App\Models\SalesOrder;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PickingService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly StockReservationService $reservations,
    ) {
    }

    /**
     * Generate a pick list for a processing sales order with an active reservation.
     */
    public function generateForOrder(SalesOrder $order): PickList
    {
        return DB::transaction(function () use ($order) {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $order->load('items');

            if ($order->status !== SalesOrder::STATUS_PROCESSING) {
                throw ValidationException::withMessages([
                    'order' => 'Only processing sales orders (with reserved stock) can generate a pick list.',
                ]);
            }

            $reservation = $this->reservations->activeReservationFor($order);
            if (! $reservation) {
                throw ValidationException::withMessages([
                    'order' => 'Reserve stock before generating a pick list.',
                ]);
            }

            $open = PickList::query()
                ->where('sales_order_id', $order->id)
                ->whereNotIn('status', [PickList::STATUS_PACKED])
                ->lockForUpdate()
                ->first();

            if ($open) {
                throw ValidationException::withMessages([
                    'order' => 'An open pick list already exists for this sales order ('.$open->pick_number.').',
                ]);
            }

            if ($order->items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Sales order has no items to pick.']);
            }

            $pickList = PickList::createTrusted([
                'pick_number' => DocumentNumber::make('PICK'),
                'warehouse_id' => $order->warehouse_id,
                'sales_order_id' => $order->id,
                'created_by' => Auth::id(),
                'status' => PickList::STATUS_PENDING_PICKING,
            ]);

            foreach ($order->items as $item) {
                $outstanding = max(0, (int) $item->quantity - (int) $item->dispatched_quantity);
                $reservedRemaining = max(0, (int) $item->reserved_quantity);
                $requested = min($outstanding, $reservedRemaining);

                if ($requested <= 0) {
                    continue;
                }

                PickListItem::createTrusted([
                    'pick_list_id' => $pickList->id,
                    'sales_order_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'quantity' => $requested,
                    'picked_quantity' => 0,
                    'shortage_quantity' => 0,
                    'packed_quantity' => 0,
                ]);
            }

            $pickList->load('items');
            if ($pickList->items->isEmpty()) {
                $pickList->delete();
                throw ValidationException::withMessages([
                    'items' => 'No pickable quantities remain on this sales order.',
                ]);
            }

            $this->logger->log(
                'pick_list.created',
                "Generated pick list {$pickList->pick_number} for {$order->order_number}",
                'sales_orders',
                $pickList,
                ['sales_order_id' => $order->id]
            );

            return $pickList->load(['items.product', 'salesOrder', 'warehouse']);
        });
    }

    public function startPicking(PickList $pickList): PickList
    {
        return DB::transaction(function () use ($pickList) {
            $pickList = PickList::query()->whereKey($pickList->id)->lockForUpdate()->firstOrFail();

            if (! in_array($pickList->status, [PickList::STATUS_PENDING_PICKING, PickList::STATUS_PICKING], true)) {
                throw ValidationException::withMessages(['status' => 'Pick list cannot start picking in its current status.']);
            }

            $pickList->updateTrusted([
                'status' => PickList::STATUS_PICKING,
                'started_at' => $pickList->started_at ?? now(),
                'picked_by' => Auth::id(),
            ]);

            $this->logger->log('pick_list.started', "Started picking {$pickList->pick_number}", 'sales_orders', $pickList);

            return $pickList->fresh();
        });
    }

    /**
     * Record partial or full picked quantities.
     * @param  array<int, array{pick_list_item_id:int, picked_quantity:int, remarks?:string}>  $lines
     */
    public function recordPicking(PickList $pickList, array $lines): PickList
    {
        return DB::transaction(function () use ($pickList, $lines) {
            $pickList = PickList::query()->whereKey($pickList->id)->lockForUpdate()->firstOrFail();

            if (! $pickList->isPickEditable()) {
                throw ValidationException::withMessages(['status' => 'This pick list is not open for picking updates.']);
            }

            $pickList->load(['items.salesOrderItem', 'salesOrder']);
            $order = $pickList->salesOrder;
            if (! $order || $order->status !== SalesOrder::STATUS_PROCESSING) {
                throw ValidationException::withMessages(['order' => 'Sales order must be processing to pick.']);
            }

            $reservation = $this->reservations->activeReservationFor($order);
            if (! $reservation) {
                throw ValidationException::withMessages(['order' => 'Active stock reservation is required for picking.']);
            }

            $byId = collect($lines)->keyBy('pick_list_item_id');
            $validItemIds = $pickList->items->pluck('id')->map(fn ($id) => (int) $id)->all();
            foreach ($byId->keys() as $submittedId) {
                if (! in_array((int) $submittedId, $validItemIds, true)) {
                    throw ValidationException::withMessages([
                        'items' => 'Pick list item does not belong to this pick list.',
                    ]);
                }
            }

            foreach ($pickList->items as $item) {
                if (! $byId->has($item->id)) {
                    continue;
                }

                $picked = (int) $byId[$item->id]['picked_quantity'];
                $remarks = $byId[$item->id]['remarks'] ?? $item->remarks;

                if ($picked < 0) {
                    throw ValidationException::withMessages(['items' => 'Picked quantity cannot be negative.']);
                }

                $requested = (int) $item->quantity;
                if ($picked > $requested) {
                    throw ValidationException::withMessages([
                        'items' => "Picked qty {$picked} exceeds requested {$requested} for product #{$item->product_id}.",
                    ]);
                }

                // Cannot pick more than still reserved on the SO line
                $soItem = $item->salesOrderItem;
                $maxReservable = $soItem ? (int) $soItem->reserved_quantity : $requested;
                if ($picked > $maxReservable) {
                    throw ValidationException::withMessages([
                        'items' => "Picked qty {$picked} exceeds reserved qty {$maxReservable} for product #{$item->product_id}.",
                    ]);
                }

                // Packed cannot exceed new picked
                if ($picked < (int) $item->packed_quantity) {
                    throw ValidationException::withMessages([
                        'items' => 'Picked quantity cannot be less than already packed quantity.',
                    ]);
                }

                $item->updateTrusted([
                    'picked_quantity' => $picked,
                    'shortage_quantity' => max(0, $requested - $picked),
                    'remarks' => $remarks,
                ]);

                if ($soItem) {
                    $soItem->updateTrusted(['picked_quantity' => $picked]);
                }
            }

            $pickList->updateTrusted([
                'status' => PickList::STATUS_PICKING,
                'started_at' => $pickList->started_at ?? now(),
                'picked_by' => Auth::id(),
            ]);

            $this->logger->log('pick_list.updated', "Updated picking for {$pickList->pick_number}", 'sales_orders', $pickList);

            return $pickList->fresh(['items.product', 'salesOrder']);
        });
    }

    public function completePicking(PickList $pickList): PickList
    {
        return DB::transaction(function () use ($pickList) {
            $pickList = PickList::query()->whereKey($pickList->id)->lockForUpdate()->firstOrFail();
            $pickList->load('items');

            if (! in_array($pickList->status, [PickList::STATUS_PENDING_PICKING, PickList::STATUS_PICKING], true)) {
                throw ValidationException::withMessages(['status' => 'Pick list cannot be completed in its current status.']);
            }

            $totalPicked = (int) $pickList->items->sum('picked_quantity');
            if ($totalPicked <= 0) {
                throw ValidationException::withMessages(['items' => 'Record at least one picked quantity before completing.']);
            }

            foreach ($pickList->items as $item) {
                $item->updateTrusted([
                    'shortage_quantity' => max(0, (int) $item->quantity - (int) $item->picked_quantity),
                ]);
            }

            $pickList->updateTrusted([
                'status' => PickList::STATUS_PICKED,
                'picked_at' => now(),
                'picked_by' => Auth::id(),
            ]);

            $this->logger->log('pick_list.picked', "Completed picking {$pickList->pick_number}", 'sales_orders', $pickList);

            return $pickList->fresh(['items.product']);
        });
    }
}
