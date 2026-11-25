<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5.12.10 — composite indexes for ledger / valuation query patterns.
 *
 * Rollback must re-bind product/warehouse FKs onto dedicated single-column
 * indexes before composites can be dropped (MariaDB error 1553 otherwise).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            if (! $this->hasIndex('stock_movements', 'stock_movements_warehouse_id_transaction_date_index')) {
                $table->index(['warehouse_id', 'transaction_date'], 'stock_movements_warehouse_id_transaction_date_index');
            }
            if (! $this->hasIndex('stock_movements', 'stock_movements_product_id_transaction_date_index')) {
                $table->index(['product_id', 'transaction_date'], 'stock_movements_product_id_transaction_date_index');
            }
            if (! $this->hasIndex('stock_movements', 'stock_movements_warehouse_id_product_id_transaction_date_index')) {
                $table->index(
                    ['warehouse_id', 'product_id', 'transaction_date'],
                    'stock_movements_warehouse_id_product_id_transaction_date_index'
                );
            }
        });
    }

    public function down(): void
    {
        // Re-bind FKs to dedicated indexes so composites are free to drop.
        $this->rebindForeignKey('warehouse_id', 'warehouses');
        $this->rebindForeignKey('product_id', 'products');

        Schema::table('stock_movements', function (Blueprint $table) {
            foreach ([
                'stock_movements_warehouse_id_product_id_transaction_date_index',
                'stock_movements_warehouse_id_transaction_date_index',
                'stock_movements_product_id_transaction_date_index',
            ] as $name) {
                if ($this->hasIndex('stock_movements', $name)) {
                    $table->dropIndex($name);
                }
            }
        });
    }

    private function rebindForeignKey(string $column, string $parent): void
    {
        try {
            Schema::table('stock_movements', function (Blueprint $table) use ($column) {
                $table->dropForeign([$column]);
            });
        } catch (Throwable) {
            // Already absent or differently named.
        }

        $indexName = 'stock_movements_'.$column.'_foreign';
        if (! $this->hasIndex('stock_movements', $indexName)) {
            Schema::table('stock_movements', function (Blueprint $table) use ($column, $indexName) {
                $table->index($column, $indexName);
            });
        }

        Schema::table('stock_movements', function (Blueprint $table) use ($column, $parent) {
            $table->foreign($column)->references('id')->on($parent)->restrictOnDelete();
        });
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        $connection = Schema::getConnection();
        $database = $connection->getDatabaseName();

        if ($connection->getDriverName() === 'sqlite') {
            foreach ($connection->select("PRAGMA index_list('{$table}')") as $index) {
                if (($index->name ?? null) === $indexName) {
                    return true;
                }
            }

            return false;
        }

        $row = $connection->selectOne(
            'SELECT COUNT(*) as c FROM information_schema.statistics
             WHERE table_schema = ? AND table_name = ? AND index_name = ?',
            [$database, $table, $indexName]
        );

        return (int) ($row->c ?? 0) > 0;
    }
};
