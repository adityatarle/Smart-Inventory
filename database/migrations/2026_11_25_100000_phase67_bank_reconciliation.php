<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $table->string('statement_reference');
            $table->date('statement_start_date');
            $table->date('statement_end_date');
            $table->decimal('opening_balance', 15, 2);
            $table->decimal('closing_balance', 15, 2);
            $table->string('imported_file_name')->nullable();
            $table->string('import_status', 20)->default('preview'); // preview|confirmed|cancelled
            $table->json('column_mapping')->nullable();
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('imported_at')->nullable();
            $table->string('status', 20)->default('imported'); // imported|reconciling|reconciled|cancelled
            $table->timestamps();

            $table->unique(['bank_account_id', 'statement_reference'], 'bank_stmt_account_ref_unique');
            $table->index(['bank_account_id', 'status', 'statement_end_date']);
        });

        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_statement_id')->constrained('bank_statements')->cascadeOnDelete();
            $table->unsignedInteger('line_number')->default(0);
            $table->date('transaction_date');
            $table->date('value_date')->nullable();
            $table->string('description')->nullable();
            $table->string('reference_number')->nullable();
            $table->decimal('debit_amount', 15, 2)->default(0);
            $table->decimal('credit_amount', 15, 2)->default(0);
            $table->decimal('running_balance', 15, 2)->nullable();
            $table->string('external_transaction_id')->nullable();
            $table->string('match_status', 20)->default('unmatched'); // unmatched|matched|excluded
            $table->json('raw_payload')->nullable();
            $table->timestamps();

            $table->index(['bank_statement_id', 'match_status']);
            $table->index(['bank_statement_id', 'transaction_date']);
            $table->unique(['bank_statement_id', 'external_transaction_id'], 'bank_stmt_line_ext_id_unique');
        });

        Schema::create('bank_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $table->foreignId('bank_statement_id')->constrained('bank_statements')->restrictOnDelete();
            $table->string('reconciliation_number')->unique();
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('opening_book_balance', 15, 2)->default(0);
            $table->decimal('closing_book_balance', 15, 2)->default(0);
            $table->decimal('statement_closing_balance', 15, 2)->default(0);
            $table->decimal('outstanding_deposits', 15, 2)->default(0);
            $table->decimal('outstanding_withdrawals', 15, 2)->default(0);
            $table->decimal('adjusted_book_balance', 15, 2)->default(0);
            $table->decimal('difference', 15, 2)->default(0);
            $table->string('status', 20)->default('draft'); // draft|completed|reversed
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('bank_reconciliations')->restrictOnDelete();
            $table->foreignId('reversed_by_id')->nullable()->unique()->constrained('bank_reconciliations')->nullOnDelete();
            $table->timestamps();

            $table->index(['bank_account_id', 'status', 'period_end']);
            $table->unique(['bank_statement_id'], 'bank_recon_statement_unique');
        });

        Schema::create('bank_reconciliation_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_reconciliation_id')->constrained('bank_reconciliations')->cascadeOnDelete();
            $table->foreignId('bank_statement_line_id')->constrained('bank_statement_lines')->restrictOnDelete();
            $table->foreignId('bank_transaction_id')->nullable()->constrained('bank_transactions')->restrictOnDelete();
            $table->string('match_type', 20)->default('manual'); // automatic|manual|adjustment
            $table->decimal('matched_amount', 15, 2);
            $table->unsignedTinyInteger('confidence')->nullable();
            $table->string('match_reason')->nullable();
            $table->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('matched_at')->nullable();
            $table->timestamps();

            $table->unique(['bank_statement_line_id'], 'bank_recon_match_line_unique');
            $table->unique(['bank_transaction_id'], 'bank_recon_match_txn_unique');
            $table->index(['bank_reconciliation_id', 'match_type'], 'bank_recon_match_recon_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_reconciliation_matches');
        Schema::dropIfExists('bank_reconciliations');
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_statements');
    }
};
