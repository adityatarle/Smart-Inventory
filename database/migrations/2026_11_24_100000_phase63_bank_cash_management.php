<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->unsignedBigInteger('last_value')->default(0);
            $table->timestamps();
        });

        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('account_type', 20); // bank|cash
            $table->foreignId('chart_of_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->string('bank_name')->nullable();
            $table->string('branch_name')->nullable();
            $table->text('account_number')->nullable(); // encrypted at application layer
            $table->string('ifsc', 32)->nullable();
            $table->string('currency', 3)->default('INR');
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->date('opening_balance_date')->nullable();
            $table->foreignId('opening_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('chart_of_account_id');
            $table->index(['account_type', 'is_active']);
        });

        Schema::create('bank_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $table->string('transaction_number')->unique();
            $table->date('transaction_date');
            $table->string('transaction_type', 30); // deposit|withdrawal|transfer_in|transfer_out|adjustment
            $table->string('direction', 10); // in|out
            $table->decimal('amount', 15, 2);
            $table->foreignId('contra_account_id')->nullable()->constrained('chart_of_accounts')->restrictOnDelete();
            $table->foreignId('contra_bank_account_id')->nullable()->constrained('bank_accounts')->restrictOnDelete();
            $table->string('reference_number')->nullable();
            $table->text('description')->nullable();
            $table->string('counterparty_name')->nullable();
            $table->string('status', 20)->default('draft'); // draft|posted|reversed
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->uuid('transfer_group_id')->nullable()->index();
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('bank_transactions')->restrictOnDelete();
            $table->foreignId('reversed_by_id')->nullable()->unique()->constrained('bank_transactions')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->index(['bank_account_id', 'status', 'transaction_date']);
            $table->index(['transaction_type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_transactions');
        Schema::dropIfExists('bank_accounts');
        Schema::dropIfExists('document_sequences');
    }
};
