<?php

use App\Models\Account;
use App\Models\Company;
use App\Models\Invoice;
use App\Support\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Phase 8, first slice: VAT on invoices and bills, and credit notes against them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('subtotal', 14, 2)->default(0);   // before VAT; total = subtotal + tax
            $table->decimal('tax', 14, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);    // the rate used, kept for credit notes
            $table->decimal('credited', 14, 2)->default(0);   // sum of credit notes; open balance = total - paid - credited
        });

        Schema::create('credit_notes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->unique(['company_id', 'id']);
            $table->string('number');
            $table->unique(['company_id', 'number']);
            $table->ulid('invoice_id');
            $table->foreign(['company_id', 'invoice_id'])->references(['company_id', 'id'])->on('invoices');
            $table->date('credit_date');
            $table->decimal('subtotal', 14, 2);
            $table->decimal('tax', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->string('reason');
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE credit_notes ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE credit_notes FORCE ROW LEVEL SECURITY');
            DB::statement("CREATE POLICY company_isolation ON credit_notes
                USING (company_id = current_setting('app.company_id', true))
                WITH CHECK (company_id = current_setting('app.company_id', true))");
        }

        // Existing documents had no VAT: their subtotal is their total. Done per company because of row-level security.
        foreach (Company::cursor() as $company) {
            Tenant::run($company, function () {
                Invoice::query()->update(['subtotal' => DB::raw('total')]);
                foreach ([['1300', 'VAT Receivable (input)', 'asset'], ['2100', 'VAT Payable (output)', 'liability']] as [$code, $name, $type]) {
                    Account::firstOrCreate(['code' => $code], ['name' => $name, 'type' => $type]);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_notes');
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn(['subtotal', 'tax', 'tax_rate', 'credited']));
    }
};
