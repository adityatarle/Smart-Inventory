<?php

namespace App\Services;

use App\Models\PickList;
use App\Models\SalesOrderItem;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PackingService
{
    public function __construct(private readonly ActivityLogger $logger)
    {
    }

    public function startPacking(PickList $pickList): PickList
    {
        return DB::transaction(function () use ($pickList) {
            $pickList = PickList::query()->whereKey($pickList->id)->lockForUpdate()->firstOrFail();

            if (! in_array($pickList->status, [PickList::STATUS_PICKED, PickList::STATUS_PACKING], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Packing can only start after picking is completed.',
                ]);
            }

            $pickList->updateTrusted([
                'status' => PickList::STATUS_PACKING,
                'packed_by' => Auth::id(),
            ]);

            $this->logger->log('pick_list.packing_started', "Started packing {$pickList->pick_number}", 'sales_orders', $pickList);

            return $pickList->fresh();
        });
    }

    /**
     * @param  array<int, array{pick_list_item_id:int, packed_quantity:int, remarks?:string}>  $lines
     */
    public function recordPacking(PickList $pickList, array $lines, ?string $packingNotes = null): PickList
    {
        return DB::transaction(function () use ($pickList, $lines, $packingNotes) {
            $pickList = PickList::query()->whereKey($pickList->id)->lockForUpdate()->firstOrFail();

            if (! $pickList->isPackEditable()) {
                throw ValidationException::withMessages(['status' => 'This pick list is not open for packing updates.']);
            }

            $pickList->load(['items.salesOrderItem']);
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

                $packed = (int) $byId[$item->id]['packed_quantity'];
                $remarks = $byId[$item->id]['remarks'] ?? $item->remarks;

                if ($packed < 0) {
                    throw ValidationException::withMessages(['items' => 'Packed quantity cannot be negative.']);
                }

                $picked = (int) $item->picked_quantity;
                if ($packed > $picked) {
                    throw ValidationException::withMessages([
                        'items' => "Packed qty {$packed} exceeds picked {$picked} for product #{$item->product_id}.",
                    ]);
                }

                $item->updateTrusted([
                    'packed_quantity' => $packed,
                    'remarks' => $remarks,
                ]);

                if ($item->sales_order_item_id) {
                    SalesOrderItem::query()->whereKey($item->sales_order_item_id)->update([
                        'packed_quantity' => $packed,
                    ]);
                }
            }

            $pickList->updateTrusted([
                'status' => PickList::STATUS_PACKING,
                'packed_by' => Auth::id(),
                'packing_notes' => $packingNotes ?? $pickList->packing_notes,
            ]);

            $this->logger->log('pick_list.packing_updated', "Updated packing for {$pickList->pick_number}", 'sales_orders', $pickList);

            return $pickList->fresh(['items.product']);
        });
    }

    public function completePacking(PickList $pickList): PickList
    {
        return DB::transaction(function () use ($pickList) {
            $pickList = PickList::query()->whereKey($pickList->id)->lockForUpdate()->firstOrFail();
            $pickList->load('items');

            if (! in_array($pickList->status, [PickList::STATUS_PICKED, PickList::STATUS_PACKING], true)) {
                throw ValidationException::withMessages(['status' => 'Packing cannot be completed in the current status.']);
            }

            $totalPacked = (int) $pickList->items->sum('packed_quantity');
            if ($totalPacked <= 0) {
                throw ValidationException::withMessages(['items' => 'Record at least one packed quantity before completing.']);
            }

            foreach ($pickList->items as $item) {
                if ((int) $item->packed_quantity > (int) $item->picked_quantity) {
                    throw ValidationException::withMessages([
                        'items' => 'Packed quantities cannot exceed picked quantities.',
                    ]);
                }
            }

            $pickList->updateTrusted([
                'status' => PickList::STATUS_PACKED,
                'packed_at' => now(),
                'packed_by' => Auth::id(),
            ]);

            $this->logger->log('pick_list.packed', "Completed packing {$pickList->pick_number}", 'sales_orders', $pickList);

            return $pickList->fresh(['items.product', 'salesOrder']);
        });
    }
}
