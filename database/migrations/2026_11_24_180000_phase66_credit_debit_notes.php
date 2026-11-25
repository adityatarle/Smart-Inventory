<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->decimal('amount_credited', 15, 2)->default(0)->after('amount_paid');
        });

        Schema::table('supplier_bills', function (Blueprint $table) {
            $table->decimal('amount_debited', 15, 2)->default(0)->after('amount_paid');
        });

        Schema::create('sales_credit_notes', function (Blueprint $table) {
            $table->id();
            $table->string('credit_note_number')->unique();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('sales_invoice_id')->nullable()->constrained('sales_invoices')->restrictOnDelete();
            $table->foreignId('sales_return_id')->nullable()->constrained('sales_returns')->nullOnDelete();
            $table->date('credit_note_date');
            $table->string('reason')->nullable();
            $table->text('description')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('allocated_amount', 15, 2)->default(0);
            $table->string('status', 20)->default('draft'); // draft|posted|reversed
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('sales_credit_notes')->restrictOnDelete();
            $table->foreignId('reversed_by_id')->nullable()->unique()->constrained('sales_credit_notes')->nullOnDelete();
            $table->timestamps();

            $table->index(['customer_id', 'status', 'credit_note_date']);
            $table->index(['sales_invoice_id', 'status']);
            $table->index(['sales_return_id']);
        });

        Schema::create('sales_credit_note_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_credit_note_id')->constrained('sales_credit_notes')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('sales_invoice_item_id')->nullable()->constrained('sales_invoice_items')->nullOnDelete();
            $table->foreignId('sales_return_item_id')->nullable()->constrained('sales_return_items')->nullOnDelete();
            $table->string('description')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 15, 4)->default(0);
            $table->decimal('discount_percent', 8, 2)->default(0);
            $table->decimal('tax_percent', 8, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('line_subtotal', 15, 2)->default(0);
            $table->decimal('line_total', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('sales_credit_note_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_credit_note_id')->constrained('sales_credit_notes')->cascadeOnDelete();
            $table->foreignId('sales_invoice_id')->constrained('sales_invoices')->restrictOnDelete();
            $table->decimal('applied_amount', 15, 2);
            $table->timestamps();

            $table->unique(['sales_credit_note_id', 'sales_invoice_id'], 'scn_app_note_invoice_unique');
            $table->index(['sales_invoice_id']);
        });

        Schema::create('purchase_debit_notes', function (Blueprint $table) {
            $table->id();
            $table->string('debit_note_number')->unique();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('supplier_bill_id')->nullable()->constrained('supplier_bills')->restrictOnDelete();
            $table->string('supplier_return_reference')->nullable(); // no supplier-return module
            $table->date('debit_note_date');
            $table->string('reason')->nullable();
            $table->text('description')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('allocated_amount', 15, 2)->default(0);
            $table->string('status', 20)->default('draft');
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('purchase_debit_notes')->restrictOnDelete();
            $table->foreignId('reversed_by_id')->nullable()->unique()->constrained('purchase_debit_notes')->nullOnDelete();
            $table->timestamps();

            $table->index(['supplier_id', 'status', 'debit_note_date']);
            $table->index(['supplier_bill_id', 'status']);
        });

        Schema::create('purchase_debit_note_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_debit_note_id')->constrained('purchase_debit_notes')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('supplier_bill_item_id')->nullable()->constrained('supplier_bill_items')->nullOnDelete();
            $table->string('description')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 15, 4)->default(0);
            $table->decimal('discount_percent', 8, 2)->default(0);
            $table->decimal('tax_percent', 8, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('line_subtotal', 15, 2)->default(0);
            $table->decimal('line_total', 15, 2)->default(0);
            $table->string('line_type', 20)->default('expense'); // inventory|expense
            $table->timestamps();
        });

        Schema::create('purchase_debit_note_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_debit_note_id')->constrained('purchase_debit_notes')->cascadeOnDelete();
            $table->foreignId('supplier_bill_id')->constrained('supplier_bills')->restrictOnDelete();
            $table->decimal('applied_amount', 15, 2);
            $table->timestamps();

            $table->unique(['purchase_debit_note_id', 'supplier_bill_id'], 'pdn_app_note_bill_unique');
            $table->index(['supplier_bill_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_debit_note_applications');
        Schema::dropIfExists('purchase_debit_note_items');
        Schema::dropIfExists('purchase_debit_notes');
        Schema::dropIfExists('sales_credit_note_applications');
        Schema::dropIfExists('sales_credit_note_items');
        Schema::dropIfExists('sales_credit_notes');

        Schema::table('supplier_bills', function (Blueprint $table) {
            $table->dropColumn('amount_debited');
        });
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropColumn('amount_credited');
        });
    }
};
