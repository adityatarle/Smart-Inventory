<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Evolve orphan empty pick_lists for Phase 5.6 fulfilment
        if (Schema::hasTable('pick_lists')) {
            Schema::table('pick_lists', function (Blueprint $table) {
                if (! Schema::hasColumn('pick_lists', 'started_at')) {
                    $table->timestamp('started_at')->nullable()->after('notes');
                }
                if (! Schema::hasColumn('pick_lists', 'packed_at')) {
                    $table->timestamp('packed_at')->nullable()->after('picked_at');
                }
                if (! Schema::hasColumn('pick_lists', 'picked_by')) {
                    $table->foreignId('picked_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('pick_lists', 'packed_by')) {
                    $table->foreignId('packed_by')->nullable()->after('picked_by')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('pick_lists', 'packing_notes')) {
                    $table->text('packing_notes')->nullable()->after('notes');
                }
            });
        } else {
            Schema::create('pick_lists', function (Blueprint $table) {
                $table->id();
                $table->string('pick_number')->unique();
                $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
                $table->foreignId('sales_order_id')->nullable()->constrained('sales_orders')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->foreignId('picked_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('packed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status')->default('pending_picking');
                $table->text('notes')->nullable();
                $table->text('packing_notes')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('picked_at')->nullable();
                $table->timestamp('packed_at')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('pick_list_items')) {
            Schema::table('pick_list_items', function (Blueprint $table) {
                if (! Schema::hasColumn('pick_list_items', 'sales_order_item_id')) {
                    $table->foreignId('sales_order_item_id')->nullable()->after('pick_list_id')->constrained('sales_order_items')->nullOnDelete();
                }
                if (! Schema::hasColumn('pick_list_items', 'shortage_quantity')) {
                    $table->unsignedInteger('shortage_quantity')->default(0)->after('picked_quantity');
                }
                if (! Schema::hasColumn('pick_list_items', 'packed_quantity')) {
                    $table->unsignedInteger('packed_quantity')->default(0)->after('shortage_quantity');
                }
                if (! Schema::hasColumn('pick_list_items', 'remarks')) {
                    $table->text('remarks')->nullable()->after('packed_quantity');
                }
            });
        } else {
            Schema::create('pick_list_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pick_list_id')->constrained('pick_lists')->cascadeOnDelete();
                $table->foreignId('sales_order_item_id')->nullable()->constrained('sales_order_items')->nullOnDelete();
                $table->foreignId('product_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('quantity');
                $table->unsignedInteger('picked_quantity')->default(0);
                $table->unsignedInteger('shortage_quantity')->default(0);
                $table->unsignedInteger('packed_quantity')->default(0);
                $table->text('remarks')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pick_list_items')) {
            Schema::table('pick_list_items', function (Blueprint $table) {
                foreach (['sales_order_item_id', 'shortage_quantity', 'packed_quantity', 'remarks'] as $column) {
                    if (Schema::hasColumn('pick_list_items', $column)) {
                        if ($column === 'sales_order_item_id') {
                            try {
                                $table->dropForeign(['sales_order_item_id']);
                            } catch (Throwable) {
                                // ignore
                            }
                        }
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('pick_lists')) {
            Schema::table('pick_lists', function (Blueprint $table) {
                foreach (['picked_by', 'packed_by'] as $fk) {
                    if (Schema::hasColumn('pick_lists', $fk)) {
                        try {
                            $table->dropForeign([$fk]);
                        } catch (Throwable) {
                            // ignore
                        }
                    }
                }
                foreach (['started_at', 'packed_at', 'picked_by', 'packed_by', 'packing_notes'] as $column) {
                    if (Schema::hasColumn('pick_lists', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
