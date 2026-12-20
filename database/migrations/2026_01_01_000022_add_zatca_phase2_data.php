<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** ZATCA Phase 2, step 1: buyer details on partners, one e-invoice unit per company, and one e-invoice record per issued document. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $t) {
            $t->boolean('is_business')->default(false);          // true = B2B: a standard invoice that ZATCA must clear; false = B2C simplified
            $t->string('vat_number', 15)->nullable();
            $t->string('id_scheme', 3)->nullable();              // when there is no VAT number: CRN, NAT, IQA, TIN, ... (BR-KSA-14)
            $t->string('id_number')->nullable();
            $t->string('street')->nullable();
            $t->string('building_number', 4)->nullable();
            $t->string('district')->nullable();
            $t->string('city')->nullable();
            $t->string('postal_code', 5)->nullable();
            $t->string('country', 2)->default('SA');
        });

        // The signing unit of a company: keys and certificates (encrypted by the model) plus the invoice counter and last hash.
        Schema::create('einvoice_units', function (Blueprint $t) {
            $t->ulid('id')->primary();
            $t->foreignUlid('company_id')->constrained();
            $t->unique('company_id');                            // shortcut: one unit per company, per-branch units when a customer needs them
            $t->string('environment')->default('sandbox');       // sandbox | simulation | production
            $t->string('common_name');
            $t->string('serial');                                // 1-<maker>|2-<model>|3-<serial>
            $t->string('invoice_types', 4)->default('1100');     // TSCZ: standard, simplified, buyer QR, seller QR
            $t->text('private_key')->nullable();                 // encrypted
            $t->text('csr')->nullable();
            $t->text('compliance_certificate')->nullable();      // encrypted
            $t->text('compliance_secret')->nullable();           // encrypted
            $t->string('compliance_request_id')->nullable();
            $t->text('production_certificate')->nullable();     // encrypted
            $t->text('production_secret')->nullable();           // encrypted
            $t->string('status')->default('new');                // new | compliance | active
            $t->unsignedBigInteger('last_icv')->default(0);
            $t->string('last_hash')->nullable();                 // null = the first invoice uses ZATCA's starting hash
            $t->timestamps();
        });

        // Kept out of invoices and credit_notes so those tables and their audit trail stay small.
        Schema::create('einvoice_documents', function (Blueprint $t) {
            $t->ulid('id')->primary();
            $t->foreignUlid('company_id')->constrained();
            $t->ulidMorphs('subject');                           // an Invoice or a CreditNote
            $t->unique(['company_id', 'subject_type', 'subject_id']);
            $t->string('uuid', 36);
            $t->unique(['company_id', 'uuid']);
            $t->unsignedBigInteger('icv');
            $t->unique(['company_id', 'icv']);
            $t->string('previous_hash');
            $t->string('invoice_hash')->nullable();
            $t->timestamp('issued_at');
            $t->string('status')->default('pending');           // pending | cleared | reported | rejected
            $t->text('xml')->nullable();                         // as built and signed by us
            $t->text('cleared_xml')->nullable();                 // as stamped by ZATCA (standard invoices)
            $t->text('qr')->nullable();
            $t->text('response')->nullable();                    // ZATCA's last answer, JSON
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->timestamp('submitted_at')->nullable();
            $t->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['einvoice_units', 'einvoice_documents'] as $table) {
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
                DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
                DB::statement("CREATE POLICY company_isolation ON {$table}
                    USING (company_id = current_setting('app.company_id', true))
                    WITH CHECK (company_id = current_setting('app.company_id', true))");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('einvoice_documents');
        Schema::dropIfExists('einvoice_units');
        Schema::table('partners', fn (Blueprint $t) => $t->dropColumn(['is_business', 'vat_number', 'id_scheme', 'id_number', 'street', 'building_number', 'district', 'city', 'postal_code', 'country']));
    }
};
