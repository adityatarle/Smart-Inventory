<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5.12.3 — at most one active reservation per sales order.
 *
 * MariaDB 10.4 has no partial unique indexes. A STORED generated column holds
 * sales_order_id only while status is active or partially_released; inactive
 * rows store NULL so multiple historical reservations per order remain allowed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('stock_reservations')) {
            return;
        }

        if (Schema::hasColumn('stock_reservations', 'active_sales_order_id')) {
            return;
        }

        $expression = $this->activeSalesOrderExpression();

        Schema::table('stock_reservations', function (Blueprint $table) use ($expression) {
            $table->unsignedBigInteger('active_sales_order_id')
                ->nullable()
                ->storedAs($expression);

            $table->unique('active_sales_order_id', 'stock_reservations_active_sales_order_id_unique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('stock_reservations')) {
            return;
        }

        if (! Schema::hasColumn('stock_reservations', 'active_sales_order_id')) {
            return;
        }

        Schema::table('stock_reservations', function (Blueprint $table) {
            $table->dropUnique('stock_reservations_active_sales_order_id_unique');
            $table->dropColumn('active_sales_order_id');
        });
    }

    private function activeSalesOrderExpression(): string
    {
        $driver = Schema::getConnection()->getDriverName();

        // Quote identifiers for MySQL/MariaDB; SQLite accepts bare identifiers here.
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            return "CASE WHEN `status` IN ('active', 'partially_released') THEN `sales_order_id` ELSE NULL END";
        }

        return "CASE WHEN status IN ('active', 'partially_released') THEN sales_order_id ELSE NULL END";
    }
};
