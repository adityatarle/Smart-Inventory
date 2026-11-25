<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number')->unique();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $table->foreignId('bank_transaction_id')->nullable()->constrained('bank_transactions')->nullOnDelete();
            $table->date('receipt_date');
            $table->decimal('amount', 15, 2);
            $table->decimal('allocated_amount', 15, 2)->default(0);
            $table->string('payment_method', 50)->default('bank_transfer');
            $table->string('reference_number')->nullable();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft'); // draft|posted|reversed
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('customer_receipts')->restrictOnDelete();
            $table->foreignId('reversed_by_id')->nullable()->unique()->constrained('customer_receipts')->nullOnDelete();
            $table->timestamps();

            $table->index(['customer_id', 'status', 'receipt_date']);
            $table->index(['status', 'receipt_date']);
        });

        Schema::create('customer_receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_receipt_id')->constrained('customer_receipts')->cascadeOnDelete();
            $table->foreignId('sales_invoice_id')->constrained('sales_invoices')->restrictOnDelete();
            $table->decimal('allocated_amount', 15, 2);
            $table->foreignId('allocation_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamps();

            $table->unique(['customer_receipt_id', 'sales_invoice_id'], 'cr_alloc_receipt_invoice_unique');
            $table->index(['sales_invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_receipt_allocations');
        Schema::dropIfExists('customer_receipts');
    }
};
