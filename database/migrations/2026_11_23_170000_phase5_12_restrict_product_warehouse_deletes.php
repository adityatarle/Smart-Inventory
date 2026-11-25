<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5.12.7 — prevent cascade deletion of stock balances and ledger history
 * when products or warehouses are deleted. CASCADE → RESTRICT on critical FKs.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->productForeignKeys() as [$table, $column]) {
            $this->changeDeleteRule($table, $column, 'products', 'restrict');
        }

        foreach ($this->warehouseForeignKeys() as [$table, $column]) {
            $this->changeDeleteRule($table, $column, 'warehouses', 'restrict');
        }
    }

    public function down(): void
    {
        foreach ($this->productForeignKeys() as [$table, $column]) {
            $this->changeDeleteRule($table, $column, 'products', 'cascade');
        }

        foreach ($this->warehouseForeignKeys() as [$table, $column]) {
            $this->changeDeleteRule($table, $column, 'warehouses', 'cascade');
        }
    }

    /**
     * @return list<array{0:string,1:string}>
     */
    private function productForeignKeys(): array
    {
        return [
            ['warehouse_stocks', 'product_id'],
            ['stock_movements', 'product_id'],
            ['stock_alerts', 'product_id'],
            ['stock_receipt_items', 'product_id'],
            ['stock_issue_items', 'product_id'],
            ['stock_adjustment_items', 'product_id'],
            ['stock_transfer_items', 'product_id'],
            ['purchase_order_items', 'product_id'],
            ['goods_receipt_items', 'product_id'],
            ['sales_order_items', 'product_id'],
            ['quotation_items', 'product_id'],
            ['blanket_order_items', 'product_id'],
            ['sales_invoice_items', 'product_id'],
            ['pick_list_items', 'product_id'],
            ['dispatch_items', 'product_id'],
            ['stock_reservation_items', 'product_id'],
            // sales_return_items already restrictOnDelete
        ];
    }

    /**
     * @return list<array{0:string,1:string}>
     */
    private function warehouseForeignKeys(): array
    {
        return [
            ['warehouse_stocks', 'warehouse_id'],
            ['stock_movements', 'warehouse_id'],
            ['stock_alerts', 'warehouse_id'],
            ['stock_receipts', 'warehouse_id'],
            ['stock_issues', 'warehouse_id'],
            ['stock_adjustments', 'warehouse_id'],
            ['stock_transfers', 'from_warehouse_id'],
            ['stock_transfers', 'to_warehouse_id'],
            ['purchase_orders', 'warehouse_id'],
            ['goods_receipts', 'warehouse_id'],
            ['sales_orders', 'warehouse_id'],
            ['quotations', 'warehouse_id'],
            ['sales_invoices', 'warehouse_id'],
            ['pick_lists', 'warehouse_id'],
            ['dispatches', 'warehouse_id'],
            ['stock_reservations', 'warehouse_id'],
            ['stock_reservation_items', 'warehouse_id'],
            // sales_returns already restrict; delivery_trackings nullOnDelete
        ];
    }

    private function changeDeleteRule(string $table, string $column, string $parent, string $rule): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        try {
            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->dropForeign([$column]);
            });
        } catch (Throwable) {
            // Constraint may already be absent or named differently.
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($column, $parent, $rule) {
            $foreign = $blueprint->foreign($column)->references('id')->on($parent);

            if ($rule === 'restrict') {
                $foreign->restrictOnDelete();
            } else {
                $foreign->cascadeOnDelete();
            }
        });
    }
};
