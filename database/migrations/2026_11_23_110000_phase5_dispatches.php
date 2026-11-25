<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dispatches')) {
            Schema::create('dispatches', function (Blueprint $table) {
                $table->id();
                $table->string('dispatch_number')->unique();
                $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
                $table->foreignId('pick_list_id')->nullable()->constrained('pick_lists')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status')->default('draft'); // draft, posted, cancelled
                $table->date('dispatch_date')->nullable();
                $table->string('transporter')->nullable();
                $table->string('vehicle_number')->nullable();
                $table->string('tracking_number')->nullable();
                $table->string('courier_details')->nullable();
                $table->text('remarks')->nullable();
                $table->timestamp('posted_at')->nullable();
                $table->timestamps();

                $table->index(['sales_order_id', 'status']);
            });
        }

        if (! Schema::hasTable('dispatch_items')) {
            Schema::create('dispatch_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('dispatch_id')->constrained('dispatches')->cascadeOnDelete();
                $table->foreignId('sales_order_item_id')->nullable()->constrained('sales_order_items')->nullOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->unsignedInteger('quantity');
                $table->string('sku')->nullable();
                $table->string('description')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dispatch_items');
        Schema::dropIfExists('dispatches');
    }
};
