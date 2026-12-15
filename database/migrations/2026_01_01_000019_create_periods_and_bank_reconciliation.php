<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Phase 8: closing the books up to a date, and matching bank statement lines to the bank account in the ledger. */
return new class extends Migration
{
    private const TABLES = ['period_closings', 'bank_statement_lines'];

    public function up(): void
    {
        // Every closing or reopening is a row; the latest one is in force.
        Schema::create('period_closings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->date('closed_through')->nullable();   // null = nothing closed
            $table->string('note')->nullable();
            $table->foreignUlid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'created_at']);
        });

        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->unique(['company_id', 'id']);
            $table->string('batch');                       // hash of the imported file, so a file is imported once
            $table->date('line_date');
            $table->string('description')->nullable();
            $table->decimal('amount', 14, 2);              // money in positive, money out negative
            $table->ulid('journal_line_id')->nullable()->unique();
            $table->foreign(['company_id', 'journal_line_id'])->references(['company_id', 'id'])->on('journal_lines');
            $table->timestamp('matched_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'batch']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (self::TABLES as $table) {
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
                DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
                DB::statement("CREATE POLICY company_isolation ON {$table}
                    USING (company_id = current_setting('app.company_id', true))
                    WITH CHECK (company_id = current_setting('app.company_id', true))");
            }
        }

        Role::syncSystemRoles(); // new permissions: period.close, bank.reconcile
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('period_closings');
    }
};
