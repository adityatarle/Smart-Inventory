<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('sales_orders', 'order_date')) {
                $table->date('order_date')->nullable()->after('customer_name');
            }
            if (! Schema::hasColumn('sales_orders', 'expected_delivery_date')) {
                $table->date('expected_delivery_date')->nullable()->after('order_date');
            }
            if (! Schema::hasColumn('sales_orders', 'billing_address')) {
                $table->text('billing_address')->nullable()->after('expected_delivery_date');
            }
            if (! Schema::hasColumn('sales_orders', 'shipping_address')) {
                $table->text('shipping_address')->nullable()->after('billing_address');
            }
            if (! Schema::hasColumn('sales_orders', 'payment_terms')) {
                $table->string('payment_terms')->nullable()->after('shipping_address');
            }
            if (! Schema::hasColumn('sales_orders', 'subtotal')) {
                $table->decimal('subtotal', 14, 2)->default(0)->after('total');
            }
            if (! Schema::hasColumn('sales_orders', 'discount_amount')) {
                $table->decimal('discount_amount', 14, 2)->default(0)->after('subtotal');
            }
            if (! Schema::hasColumn('sales_orders', 'tax_amount')) {
                $table->decimal('tax_amount', 14, 2)->default(0)->after('discount_amount');
            }
            if (! Schema::hasColumn('sales_orders', 'submitted_by')) {
                $table->foreignId('submitted_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('sales_orders', 'submitted_at')) {
                $table->timestamp('submitted_at')->nullable()->after('submitted_by');
            }
            if (! Schema::hasColumn('sales_orders', 'approved_by')) {
                $table->foreignId('approved_by')->nullable()->after('submitted_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('sales_orders', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('approved_by');
            }
            if (! Schema::hasColumn('sales_orders', 'rejected_by')) {
                $table->foreignId('rejected_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('sales_orders', 'rejected_at')) {
                $table->timestamp('rejected_at')->nullable()->after('rejected_by');
            }
            if (! Schema::hasColumn('sales_orders', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable()->after('rejected_at');
            }
            if (! Schema::hasColumn('sales_orders', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('fulfilled_at');
            }
            if (! Schema::hasColumn('sales_orders', 'cancellation_reason')) {
                $table->text('cancellation_reason')->nullable()->after('cancelled_at');
            }
        });

        Schema::table('sales_order_items', function (Blueprint $table) {
            if (! Schema::hasColumn('sales_order_items', 'sku')) {
                $table->string('sku')->nullable()->after('product_id');
            }
            if (! Schema::hasColumn('sales_order_items', 'description')) {
                $table->text('description')->nullable()->after('sku');
            }
            if (! Schema::hasColumn('sales_order_items', 'discount_percent')) {
                $table->decimal('discount_percent', 8, 2)->default(0)->after('unit_price');
            }
            if (! Schema::hasColumn('sales_order_items', 'tax_percent')) {
                $table->decimal('tax_percent', 8, 2)->default(0)->after('discount_percent');
            }
            if (! Schema::hasColumn('sales_order_items', 'discount_amount')) {
                $table->decimal('discount_amount', 14, 2)->default(0)->after('tax_percent');
            }
            if (! Schema::hasColumn('sales_order_items', 'tax_amount')) {
                $table->decimal('tax_amount', 14, 2)->default(0)->after('discount_amount');
            }
            if (! Schema::hasColumn('sales_order_items', 'line_subtotal')) {
                $table->decimal('line_subtotal', 14, 2)->default(0)->after('tax_amount');
            }
            if (! Schema::hasColumn('sales_order_items', 'line_total')) {
                $table->decimal('line_total', 14, 2)->default(0)->after('line_subtotal');
            }
            if (! Schema::hasColumn('sales_order_items', 'reserved_quantity')) {
                $table->unsignedInteger('reserved_quantity')->default(0)->after('line_total');
            }
            if (! Schema::hasColumn('sales_order_items', 'picked_quantity')) {
                $table->unsignedInteger('picked_quantity')->default(0)->after('reserved_quantity');
            }
            if (! Schema::hasColumn('sales_order_items', 'packed_quantity')) {
                $table->unsignedInteger('packed_quantity')->default(0)->after('picked_quantity');
            }
            if (! Schema::hasColumn('sales_order_items', 'dispatched_quantity')) {
                $table->unsignedInteger('dispatched_quantity')->default(0)->after('packed_quantity');
            }
            if (! Schema::hasColumn('sales_order_items', 'returned_quantity')) {
                $table->unsignedInteger('returned_quantity')->default(0)->after('dispatched_quantity');
            }
        });

        // Remap legacy statuses to Phase 5 workflow
        DB::table('sales_orders')->where('status', 'confirmed')->update(['status' => 'approved']);
        DB::table('sales_orders')->where('status', 'fulfilled')->update(['status' => 'dispatched']);

        if (Schema::hasColumn('sales_orders', 'order_date')) {
            DB::table('sales_orders')->whereNull('order_date')->update([
                'order_date' => DB::raw('DATE(COALESCE(confirmed_at, created_at))'),
            ]);
        }

        if (Schema::hasColumn('sales_orders', 'subtotal')) {
            DB::table('sales_orders')->where('subtotal', 0)->where('total', '>', 0)->update([
                'subtotal' => DB::raw('total'),
            ]);
        }

        if (Schema::hasColumn('sales_orders', 'approved_at')) {
            DB::table('sales_orders')
                ->where('status', 'approved')
                ->whereNull('approved_at')
                ->update([
                    'approved_at' => DB::raw('COALESCE(confirmed_at, created_at)'),
                ]);
        }

        if (Schema::hasTable('sales_order_items') && Schema::hasColumn('sales_order_items', 'sku')) {
            $items = DB::table('sales_order_items')->get();
            foreach ($items as $item) {
                $product = DB::table('products')->where('id', $item->product_id)->first();
                $qty = (int) $item->quantity;
                $unit = (float) $item->unit_price;
                $line = round($qty * $unit, 2);

                DB::table('sales_order_items')->where('id', $item->id)->update([
                    'sku' => $item->sku ?: ($product->sku ?? null),
                    'description' => $item->description ?: ($product->name ?? null),
                    'discount_percent' => $item->discount_percent ?? 0,
                    'tax_percent' => $item->tax_percent ?? 0,
                    'discount_amount' => $item->discount_amount ?? 0,
                    'tax_amount' => $item->tax_amount ?? 0,
                    'line_subtotal' => ($item->line_subtotal ?? 0) > 0 ? $item->line_subtotal : $line,
                    'line_total' => ($item->line_total ?? 0) > 0 ? $item->line_total : $line,
                ]);
            }
        }

        // Copy addresses from customers where missing
        if (Schema::hasColumn('sales_orders', 'billing_address')) {
            $orders = DB::table('sales_orders')->whereNull('billing_address')->whereNotNull('customer_id')->get();
            foreach ($orders as $order) {
                $customer = DB::table('customers')->where('id', $order->customer_id)->first();
                if ($customer) {
                    DB::table('sales_orders')->where('id', $order->id)->update([
                        'billing_address' => $customer->billing_address,
                        'shipping_address' => $customer->shipping_address ?: $customer->billing_address,
                        'payment_terms' => $order->payment_terms ?: $customer->payment_terms,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            foreach ([
                'submitted_by', 'approved_by', 'rejected_by',
            ] as $fk) {
                if (Schema::hasColumn('sales_orders', $fk)) {
                    try {
                        $table->dropForeign([$fk]);
                    } catch (Throwable) {
                        // ignore
                    }
                }
            }

            foreach ([
                'order_date', 'expected_delivery_date', 'billing_address', 'shipping_address',
                'payment_terms', 'subtotal', 'discount_amount', 'tax_amount',
                'submitted_by', 'submitted_at', 'approved_by', 'approved_at',
                'rejected_by', 'rejected_at', 'rejection_reason',
                'cancelled_at', 'cancellation_reason',
            ] as $column) {
                if (Schema::hasColumn('sales_orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('sales_order_items', function (Blueprint $table) {
            foreach ([
                'sku', 'description', 'discount_percent', 'tax_percent',
                'discount_amount', 'tax_amount', 'line_subtotal', 'line_total',
                'reserved_quantity', 'picked_quantity', 'packed_quantity',
                'dispatched_quantity', 'returned_quantity',
            ] as $column) {
                if (Schema::hasColumn('sales_order_items', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        DB::table('sales_orders')->where('status', 'approved')->update(['status' => 'confirmed']);
        DB::table('sales_orders')->where('status', 'dispatched')->update(['status' => 'fulfilled']);
    }
};
