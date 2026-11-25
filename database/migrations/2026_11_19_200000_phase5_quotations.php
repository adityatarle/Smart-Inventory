<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            if (! Schema::hasColumn('quotations', 'quotation_date')) {
                $table->date('quotation_date')->nullable()->after('created_by');
            }
            if (! Schema::hasColumn('quotations', 'billing_address')) {
                $table->text('billing_address')->nullable()->after('valid_until');
            }
            if (! Schema::hasColumn('quotations', 'shipping_address')) {
                $table->text('shipping_address')->nullable()->after('billing_address');
            }
            if (! Schema::hasColumn('quotations', 'subtotal')) {
                $table->decimal('subtotal', 14, 2)->default(0)->after('total');
            }
            if (! Schema::hasColumn('quotations', 'discount_amount')) {
                $table->decimal('discount_amount', 14, 2)->default(0)->after('subtotal');
            }
            if (! Schema::hasColumn('quotations', 'tax_amount')) {
                $table->decimal('tax_amount', 14, 2)->default(0)->after('discount_amount');
            }
            if (! Schema::hasColumn('quotations', 'terms')) {
                $table->text('terms')->nullable()->after('notes');
            }
            if (! Schema::hasColumn('quotations', 'sent_at')) {
                $table->timestamp('sent_at')->nullable()->after('converted_at');
            }
            if (! Schema::hasColumn('quotations', 'accepted_at')) {
                $table->timestamp('accepted_at')->nullable()->after('sent_at');
            }
            if (! Schema::hasColumn('quotations', 'rejected_at')) {
                $table->timestamp('rejected_at')->nullable()->after('accepted_at');
            }
            if (! Schema::hasColumn('quotations', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable()->after('rejected_at');
            }
            if (! Schema::hasColumn('quotations', 'expired_at')) {
                $table->timestamp('expired_at')->nullable()->after('rejection_reason');
            }
            if (! Schema::hasColumn('quotations', 'converted_sales_order_id')) {
                $table->unsignedBigInteger('converted_sales_order_id')->nullable()->after('expired_at');
            }
        });

        // Add FK separately so re-runs / SQLite remain safe
        try {
            Schema::table('quotations', function (Blueprint $table) {
                $table->foreign('converted_sales_order_id')
                    ->references('id')
                    ->on('sales_orders')
                    ->nullOnDelete();
            });
        } catch (Throwable) {
            // Foreign key may already exist.
        }

        Schema::table('quotation_items', function (Blueprint $table) {
            if (! Schema::hasColumn('quotation_items', 'sku')) {
                $table->string('sku')->nullable()->after('product_id');
            }
            if (! Schema::hasColumn('quotation_items', 'description')) {
                $table->text('description')->nullable()->after('sku');
            }
            if (! Schema::hasColumn('quotation_items', 'discount_percent')) {
                $table->decimal('discount_percent', 8, 2)->default(0)->after('unit_price');
            }
            if (! Schema::hasColumn('quotation_items', 'tax_percent')) {
                $table->decimal('tax_percent', 8, 2)->default(0)->after('discount_percent');
            }
            if (! Schema::hasColumn('quotation_items', 'discount_amount')) {
                $table->decimal('discount_amount', 14, 2)->default(0)->after('tax_percent');
            }
            if (! Schema::hasColumn('quotation_items', 'tax_amount')) {
                $table->decimal('tax_amount', 14, 2)->default(0)->after('discount_amount');
            }
            if (! Schema::hasColumn('quotation_items', 'line_subtotal')) {
                $table->decimal('line_subtotal', 14, 2)->default(0)->after('tax_amount');
            }
            if (! Schema::hasColumn('quotation_items', 'line_total')) {
                $table->decimal('line_total', 14, 2)->default(0)->after('line_subtotal');
            }
        });

        // Backfill dates and money fields for existing rows
        if (Schema::hasColumn('quotations', 'quotation_date')) {
            DB::table('quotations')->whereNull('quotation_date')->update([
                'quotation_date' => DB::raw('DATE(created_at)'),
            ]);
        }

        if (Schema::hasColumn('quotations', 'subtotal')) {
            DB::table('quotations')->where('subtotal', 0)->where('total', '>', 0)->update([
                'subtotal' => DB::raw('total'),
            ]);
        }

        // Snapshot SKU/description and line totals for existing items
        if (Schema::hasTable('quotation_items') && Schema::hasColumn('quotation_items', 'sku')) {
            $items = DB::table('quotation_items')->get();
            foreach ($items as $item) {
                $product = DB::table('products')->where('id', $item->product_id)->first();
                $qty = (int) $item->quantity;
                $unit = (float) $item->unit_price;
                $line = round($qty * $unit, 2);

                DB::table('quotation_items')->where('id', $item->id)->update([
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

        // Link converted quotations to existing sales orders where possible
        if (Schema::hasColumn('quotations', 'converted_sales_order_id')) {
            $converted = DB::table('quotations')->where('status', 'converted')->whereNull('converted_sales_order_id')->get();
            foreach ($converted as $qt) {
                $soId = DB::table('sales_orders')->where('quotation_id', $qt->id)->value('id');
                if ($soId) {
                    DB::table('quotations')->where('id', $qt->id)->update([
                        'converted_sales_order_id' => $soId,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            if (Schema::hasColumn('quotations', 'converted_sales_order_id')) {
                try {
                    $table->dropForeign(['converted_sales_order_id']);
                } catch (Throwable) {
                    // ignore
                }
            }

            foreach ([
                'quotation_date', 'billing_address', 'shipping_address',
                'subtotal', 'discount_amount', 'tax_amount', 'terms',
                'sent_at', 'accepted_at', 'rejected_at', 'rejection_reason',
                'expired_at', 'converted_sales_order_id',
            ] as $column) {
                if (Schema::hasColumn('quotations', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('quotation_items', function (Blueprint $table) {
            foreach ([
                'sku', 'description', 'discount_percent', 'tax_percent',
                'discount_amount', 'tax_amount', 'line_subtotal', 'line_total',
            ] as $column) {
                if (Schema::hasColumn('quotation_items', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
