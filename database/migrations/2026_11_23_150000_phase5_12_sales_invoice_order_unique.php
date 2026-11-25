<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5.12.2 — one invoice per sales order (nullable unique).
 * MariaDB/MySQL allow multiple NULL values under a UNIQUE index.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sales_invoices')) {
            return;
        }

        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropForeign(['sales_order_id']);
        });

        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->unique('sales_order_id', 'sales_invoices_sales_order_id_unique');
            $table->foreign('sales_order_id', 'sales_invoices_sales_order_id_foreign')
                ->references('id')
                ->on('sales_orders')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('sales_invoices')) {
            return;
        }

        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropForeign('sales_invoices_sales_order_id_foreign');
            $table->dropUnique('sales_invoices_sales_order_id_unique');
        });

        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->foreign('sales_order_id', 'sales_invoices_sales_order_id_foreign')
                ->references('id')
                ->on('sales_orders')
                ->nullOnDelete();
        });
    }
};
