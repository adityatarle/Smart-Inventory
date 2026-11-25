<?php

namespace App\Services;

use App\Models\Dispatch;
use App\Models\GoodsReceipt;
use App\Models\PickList;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\SalesReturn;
use App\Models\StockAdjustment;
use App\Models\StockAlert;
use App\Models\StockIssue;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\StockReservation;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class WarehouseService
{
    public function __construct(private readonly ActivityLogger $logger)
    {
    }

    public function create(array $data): Warehouse
    {
        return DB::transaction(function () use ($data) {
            $payload = $this->normalize($data);
            if (blank($payload['code'])) {
                $payload['code'] = $this->suggestCode($payload['name']);
            }

            $warehouse = Warehouse::create($payload);
            $this->logger->log('warehouse.created', "Created warehouse {$warehouse->code}", 'warehouses', $warehouse);

            return $warehouse;
        });
    }

    public function update(Warehouse $warehouse, array $data): Warehouse
    {
        return DB::transaction(function () use ($warehouse, $data) {
            $warehouse->update($this->normalize($data));
            $this->logger->log('warehouse.updated', "Updated warehouse {$warehouse->code}", 'warehouses', $warehouse);

            return $warehouse->refresh();
        });
    }

    public function delete(Warehouse $warehouse): void
    {
        $blockers = $this->deletionBlockers($warehouse);
        if ($blockers !== []) {
            throw ValidationException::withMessages([
                'warehouse' => 'Cannot delete this warehouse: '.implode(' ', $blockers),
            ]);
        }

        DB::transaction(function () use ($warehouse) {
            $code = $warehouse->code;
            $warehouse->delete();
            $this->logger->log('warehouse.deleted', "Deleted warehouse {$code}", 'warehouses');
        });
    }

    public function deactivate(Warehouse $warehouse): Warehouse
    {
        return DB::transaction(function () use ($warehouse) {
            $warehouse->update(['is_active' => false]);
            $this->logger->log('warehouse.deactivated', "Deactivated warehouse {$warehouse->code}", 'warehouses', $warehouse);

            return $warehouse->refresh();
        });
    }

    public function deletionBlockers(Warehouse $warehouse): array
    {
        $blockers = [];
        $id = $warehouse->id;

        if (WarehouseStock::query()->where('warehouse_id', $id)->exists()) {
            $qty = (int) WarehouseStock::query()->where('warehouse_id', $id)->sum('quantity');
            $blockers[] = $qty > 0
                ? "It holds {$qty} stock units across stock rows. Deactivate instead of deleting."
                : 'It has warehouse stock history rows (including zero balances). Deactivate instead of deleting.';
        }

        if (StockMovement::query()->where('warehouse_id', $id)->exists()) {
            $blockers[] = 'It has historical stock movements.';
        }

        if (StockTransfer::query()
            ->where('from_warehouse_id', $id)
            ->orWhere('to_warehouse_id', $id)
            ->exists()) {
            $blockers[] = 'It is referenced by stock transfers.';
        }

        $referenceChecks = [
            [PurchaseOrder::class, 'purchase orders'],
            [GoodsReceipt::class, 'goods receipts'],
            [SalesOrder::class, 'sales orders'],
            [Quotation::class, 'quotations'],
            [SalesInvoice::class, 'sales invoices'],
            [Dispatch::class, 'dispatches'],
            [PickList::class, 'pick lists'],
            [StockReservation::class, 'stock reservations'],
            [SalesReturn::class, 'sales returns'],
            [StockReceipt::class, 'stock receipts'],
            [StockIssue::class, 'stock issues'],
            [StockAdjustment::class, 'stock adjustments'],
            [StockAlert::class, 'stock alerts'],
        ];

        foreach ($referenceChecks as [$model, $label]) {
            if (! class_exists($model) || ! Schema::hasTable((new $model)->getTable())) {
                continue;
            }
            if ($model::query()->where('warehouse_id', $id)->exists()) {
                $blockers[] = "It is referenced by {$label}.";
            }
        }

        return $blockers;
    }

    public function suggestCode(?string $name = null): string
    {
        $prefix = 'WH';
        if ($name) {
            $clean = preg_replace('/[^A-Za-z0-9]/', '', strtoupper($name)) ?: 'WH';
            $prefix = 'WH-'.substr($clean, 0, 4);
        }

        do {
            $code = DocumentNumber::make($prefix);
        } while (Warehouse::where('code', $code)->exists());

        return $code;
    }

    private function normalize(array $data): array
    {
        return [
            'name' => trim((string) ($data['name'] ?? '')),
            'code' => strtoupper(trim((string) ($data['code'] ?? ''))),
            'address' => $data['address'] ?? null,
            'contact_person' => $data['contact_person'] ?? null,
            'city' => $data['city'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? false),
        ];
    }
}
