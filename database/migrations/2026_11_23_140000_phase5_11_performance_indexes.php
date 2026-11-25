<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quotations')) {
            Schema::table('quotations', function (Blueprint $table) {
                $table->index('status', 'quotations_status_idx');
                $table->index('quotation_date', 'quotations_quotation_date_idx');
                $table->index(['customer_id', 'status'], 'quotations_customer_status_idx');
                $table->index(['warehouse_id', 'status'], 'quotations_warehouse_status_idx');
            });
        }

        if (Schema::hasTable('sales_orders')) {
            Schema::table('sales_orders', function (Blueprint $table) {
                $table->index('status', 'sales_orders_status_idx');
                $table->index('order_date', 'sales_orders_order_date_idx');
                $table->index(['status', 'order_date'], 'sales_orders_status_order_date_idx');
                $table->index(['status', 'created_at'], 'sales_orders_status_created_at_idx');
                $table->index(['customer_id', 'status'], 'sales_orders_customer_status_idx');
                $table->index(['warehouse_id', 'status'], 'sales_orders_warehouse_status_idx');
            });
        }

        if (Schema::hasTable('stock_reservations')) {
            Schema::table('stock_reservations', function (Blueprint $table) {
                $table->index('status', 'stock_reservations_status_idx');
            });
        }

        if (Schema::hasTable('pick_lists')) {
            Schema::table('pick_lists', function (Blueprint $table) {
                $table->index('status', 'pick_lists_status_idx');
                $table->index(['sales_order_id', 'status'], 'pick_lists_so_status_idx');
                $table->index(['warehouse_id', 'status'], 'pick_lists_wh_status_idx');
            });
        }

        if (Schema::hasTable('dispatches')) {
            Schema::table('dispatches', function (Blueprint $table) {
                $table->index('status', 'dispatches_status_idx');
                $table->index('dispatch_date', 'dispatches_dispatch_date_idx');
                $table->index('posted_at', 'dispatches_posted_at_idx');
                $table->index(['warehouse_id', 'status'], 'dispatches_wh_status_idx');
                $table->index(['status', 'posted_at'], 'dispatches_status_posted_at_idx');
            });
        }

        if (Schema::hasTable('delivery_trackings')) {
            Schema::table('delivery_trackings', function (Blueprint $table) {
                $table->index(['status', 'created_at'], 'delivery_trackings_status_created_idx');
            });
        }

        if (Schema::hasTable('sales_returns')) {
            Schema::table('sales_returns', function (Blueprint $table) {
                $table->index('posted_at', 'sales_returns_posted_at_idx');
                $table->index('return_date', 'sales_returns_return_date_idx');
                $table->index(['sales_order_id', 'status'], 'sales_returns_so_status_idx');
                $table->index(['warehouse_id', 'status'], 'sales_returns_wh_status_idx');
                $table->index(['customer_id', 'status'], 'sales_returns_customer_status_idx');
                $table->index(['status', 'posted_at'], 'sales_returns_status_posted_at_idx');
            });
        }
    }

    public function down(): void
    {
        $drops = [
            'quotations' => [
                'quotations_status_idx',
                'quotations_quotation_date_idx',
                'quotations_customer_status_idx',
                'quotations_warehouse_status_idx',
            ],
            'sales_orders' => [
                'sales_orders_status_idx',
                'sales_orders_order_date_idx',
                'sales_orders_status_order_date_idx',
                'sales_orders_status_created_at_idx',
                'sales_orders_customer_status_idx',
                'sales_orders_warehouse_status_idx',
            ],
            'stock_reservations' => ['stock_reservations_status_idx'],
            'pick_lists' => [
                'pick_lists_status_idx',
                'pick_lists_so_status_idx',
                'pick_lists_wh_status_idx',
            ],
            'dispatches' => [
                'dispatches_status_idx',
                'dispatches_dispatch_date_idx',
                'dispatches_posted_at_idx',
                'dispatches_wh_status_idx',
                'dispatches_status_posted_at_idx',
            ],
            'delivery_trackings' => ['delivery_trackings_status_created_idx'],
            'sales_returns' => [
                'sales_returns_posted_at_idx',
                'sales_returns_return_date_idx',
                'sales_returns_so_status_idx',
                'sales_returns_wh_status_idx',
                'sales_returns_customer_status_idx',
                'sales_returns_status_posted_at_idx',
            ],
        ];

        foreach ($drops as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            Schema::table($table, function (Blueprint $blueprint) use ($indexes) {
                foreach ($indexes as $index) {
                    $blueprint->dropIndex($index);
                }
            });
        }
    }
};
