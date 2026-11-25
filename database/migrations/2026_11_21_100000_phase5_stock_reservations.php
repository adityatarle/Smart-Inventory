<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('stock_reservations')) {
            Schema::create('stock_reservations', function (Blueprint $table) {
                $table->id();
                $table->string('reservation_number')->unique();
                $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
                $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
                $table->foreignId('reserved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status')->default('active'); // active, partially_released, released, cancelled
                $table->timestamp('reserved_at')->nullable();
                $table->timestamp('released_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['sales_order_id', 'status']);
            });
        }

        if (! Schema::hasTable('stock_reservation_items')) {
            Schema::create('stock_reservation_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('stock_reservation_id')->constrained('stock_reservations')->cascadeOnDelete();
                $table->foreignId('sales_order_item_id')->nullable()->constrained('sales_order_items')->nullOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
                $table->unsignedInteger('quantity');
                $table->unsignedInteger('released_quantity')->default(0);
                $table->string('status')->default('active'); // active, partially_released, released
                $table->timestamps();

                $table->index(['product_id', 'warehouse_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservation_items');
        Schema::dropIfExists('stock_reservations');
    }
};
