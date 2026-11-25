<?php

namespace App\Services;

use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\StockReservation;
use App\Models\StockReservationItem;
use App\Models\WarehouseStock;
use App\Support\DocumentNumber;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockReservationService
{
    public function __construct(private readonly ActivityLogger $logger)
    {
    }

    /**
     * Reserve ATP stock for an approved sales order.
     * Physical quantity is unchanged; only reserved_quantity increases.
     */
    public function reserveForOrder(SalesOrder $order): StockReservation
    {
        try {
            return DB::transaction(function () use ($order) {
                $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                $order->load('items');

                if (! in_array($order->status, [SalesOrder::STATUS_APPROVED, SalesOrder::STATUS_PROCESSING], true)) {
                    throw ValidationException::withMessages([
                        'order' => 'Only approved sales orders can reserve stock.',
                    ]);
                }

                $existing = StockReservation::query()
                    ->where('sales_order_id', $order->id)
                    ->whereIn('status', StockReservation::ACTIVE_STATUSES)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    throw ValidationException::withMessages([
                        'order' => 'Stock is already reserved for this sales order.',
                    ]);
                }

                if ($order->items->isEmpty()) {
                    throw ValidationException::withMessages(['items' => 'Sales order has no line items to reserve.']);
                }

                // Lock stocks in stable product order to reduce deadlocks
                $productIds = $order->items->pluck('product_id')->unique()->sort()->values();
                foreach ($productIds as $productId) {
                    $this->lockStockRow((int) $order->warehouse_id, (int) $productId);
                }

                foreach ($order->items as $item) {
                    $this->assertCanReserve((int) $order->warehouse_id, (int) $item->product_id, (int) $item->quantity);
                }

                $reservation = StockReservation::createTrusted([
                    'reservation_number' => DocumentNumber::make('RSV'),
                    'sales_order_id' => $order->id,
                    'warehouse_id' => $order->warehouse_id,
                    'reserved_by' => Auth::id(),
                    'status' => StockReservation::STATUS_ACTIVE,
                    'reserved_at' => now(),
                ]);

                foreach ($order->items as $item) {
                    $qty = (int) $item->quantity;
                    $this->incrementReserved((int) $order->warehouse_id, (int) $item->product_id, $qty);

                    StockReservationItem::createTrusted([
                        'stock_reservation_id' => $reservation->id,
                        'sales_order_item_id' => $item->id,
                        'product_id' => $item->product_id,
                        'warehouse_id' => $order->warehouse_id,
                        'quantity' => $qty,
                        'released_quantity' => 0,
                        'status' => StockReservationItem::STATUS_ACTIVE,
                    ]);

                    $item->updateTrusted(['reserved_quantity' => $qty]);
                }

                $order->updateTrusted([
                    'status' => SalesOrder::STATUS_PROCESSING,
                ]);


                $this->logger->log(
                    'stock_reservation.created',
                    "Reserved stock for {$order->order_number} ({$reservation->reservation_number})",
                    'sales_orders',
                    $reservation,
                    ['sales_order_id' => $order->id]
                );

                return $reservation->load(['items.product', 'salesOrder', 'warehouse']);
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (QueryException $e) {
            if ($this->isActiveSalesOrderUniqueViolation($e)) {
                throw ValidationException::withMessages([
                    'order' => 'Stock is already reserved for this sales order.',
                ]);
            }

            throw ValidationException::withMessages([
                'order' => 'Unable to reserve stock. Please try again.',
            ]);
        }
    }

    /**
     * Release all remaining reserved qty for an order (cancel / unused completion).
     */
    public function releaseForOrder(SalesOrder $order, ?string $notes = null): ?StockReservation
    {
        return DB::transaction(function () use ($order, $notes) {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $reservation = StockReservation::query()
                ->where('sales_order_id', $order->id)
                ->whereIn('status', StockReservation::ACTIVE_STATUSES)
                ->lockForUpdate()
                ->first();

            if (! $reservation) {
                return null;
            }

            $reservation->load('items');

            foreach ($reservation->items as $item) {
                $remaining = $item->remainingQuantity();
                if ($remaining <= 0) {
                    continue;
                }

                $this->decrementReserved((int) $item->warehouse_id, (int) $item->product_id, $remaining);

                $item->updateTrusted([
                    'released_quantity' => (int) $item->quantity,
                    'status' => StockReservationItem::STATUS_RELEASED,
                ]);

                if ($item->sales_order_item_id) {
                    SalesOrderItem::query()->whereKey($item->sales_order_item_id)->update([
                        'reserved_quantity' => 0,
                    ]);
                }
            }

            $reservation->updateTrusted([
                'status' => StockReservation::STATUS_CANCELLED,
                'released_at' => now(),
                'notes' => $notes ?: $reservation->notes,
            ]);


            $this->logger->log(
                'stock_reservation.released',
                "Released reservation {$reservation->reservation_number} for {$order->order_number}",
                'sales_orders',
                $reservation,
                ['sales_order_id' => $order->id]
            );

            return $reservation->fresh(['items']);
        });
    }

    /**
     * Release a portion of a reservation line (used later by partial dispatch).
     */
    public function releaseQuantity(StockReservationItem $item, int $quantity): StockReservationItem
    {
        if ($quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Release quantity must be positive.']);
        }

        return DB::transaction(function () use ($item, $quantity) {
            $item = StockReservationItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $remaining = $item->remainingQuantity();

            if ($quantity > $remaining) {
                throw ValidationException::withMessages([
                    'quantity' => "Cannot release {$quantity}; only {$remaining} remains reserved.",
                ]);
            }

            $this->decrementReserved((int) $item->warehouse_id, (int) $item->product_id, $quantity);

            $released = (int) $item->released_quantity + $quantity;
            $status = $released >= (int) $item->quantity
                ? StockReservationItem::STATUS_RELEASED
                : StockReservationItem::STATUS_PARTIALLY_RELEASED;

            $item->updateTrusted([
                'released_quantity' => $released,
                'status' => $status,
            ]);

            if ($item->sales_order_item_id) {
                $soItem = SalesOrderItem::query()->whereKey($item->sales_order_item_id)->lockForUpdate()->first();
                if ($soItem) {
                    $soItem->updateTrusted([
                        'reserved_quantity' => max(0, (int) $soItem->reserved_quantity - $quantity),
                    ]);
                }
            }

            $reservation = StockReservation::query()->whereKey($item->stock_reservation_id)->lockForUpdate()->firstOrFail();
            $reservation->load('items');
            $allReleased = $reservation->items->every(fn (StockReservationItem $i) => $i->remainingQuantity() === 0);
            $anyReleased = $reservation->items->contains(fn (StockReservationItem $i) => (int) $i->released_quantity > 0);

            $reservation->updateTrusted([
                'status' => $allReleased
                    ? StockReservation::STATUS_RELEASED
                    : ($anyReleased ? StockReservation::STATUS_PARTIALLY_RELEASED : StockReservation::STATUS_ACTIVE),
                'released_at' => $allReleased ? now() : $reservation->released_at,

            ]);

            return $item->fresh();
        });
    }

    public function activeReservationFor(SalesOrder $order): ?StockReservation
    {
        return StockReservation::query()
            ->with(['items.product', 'reservedBy', 'warehouse'])
            ->where('sales_order_id', $order->id)
            ->whereIn('status', StockReservation::ACTIVE_STATUSES)
            ->latest('id')
            ->first();
    }

    private function isActiveSalesOrderUniqueViolation(QueryException $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, 'stock_reservations_active_sales_order_id_unique')
            || (str_contains($message, 'UNIQUE constraint failed') && str_contains($message, 'active_sales_order_id'))
            || (($e->errorInfo[1] ?? null) === 1062 && str_contains($message, 'active_sales_order_id'));
    }

    private function lockStockRow(int $warehouseId, int $productId): WarehouseStock
    {
        $stock = WarehouseStock::query()->firstOrCreate(
            [
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
            ],
            [
                'quantity' => 0,
                'reserved_quantity' => 0,
                'average_cost' => 0,
            ]
        );

        return WarehouseStock::query()->whereKey($stock->id)->lockForUpdate()->firstOrFail();
    }

    private function assertCanReserve(int $warehouseId, int $productId, int $quantity): void
    {
        $stock = $this->lockStockRow($warehouseId, $productId);
        $available = $stock->availableQuantity();

        if ($available < $quantity) {
            $product = Product::query()->find($productId);
            throw ValidationException::withMessages([
                'stock' => 'Insufficient available stock for '.($product?->name ?? 'product')
                    .". Available: {$available}, requested: {$quantity}.",
            ]);
        }
    }

    private function incrementReserved(int $warehouseId, int $productId, int $quantity): void
    {
        $stock = $this->lockStockRow($warehouseId, $productId);
        $available = $stock->availableQuantity();

        if ($available < $quantity) {
            $product = Product::query()->find($productId);
            throw ValidationException::withMessages([
                'stock' => 'Cannot reserve '.$quantity.' of '.($product?->name ?? 'product')
                    ."; available {$available}.",
            ]);
        }

        $newReserved = (int) $stock->reserved_quantity + $quantity;
        if ($newReserved > (int) $stock->quantity) {
            throw ValidationException::withMessages([
                'stock' => 'Reservation would exceed physical stock.',
            ]);
        }

        $stock->updateTrusted(['reserved_quantity' => $newReserved]);
    }

    private function decrementReserved(int $warehouseId, int $productId, int $quantity): void
    {
        $stock = $this->lockStockRow($warehouseId, $productId);
        $newReserved = max(0, (int) $stock->reserved_quantity - $quantity);
        $stock->updateTrusted(['reserved_quantity' => $newReserved]);
    }
}
