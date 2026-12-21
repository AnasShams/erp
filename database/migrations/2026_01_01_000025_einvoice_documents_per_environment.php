<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each ZATCA environment (sandbox, simulation, production) has its own counter chain, so a document belongs to the environment it was sent to. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('einvoice_documents', function (Blueprint $t) {
            $t->string('environment', 20)->default('sandbox');
            $t->dropUnique(['company_id', 'icv']);
            $t->unique(['company_id', 'environment', 'icv']);
        });
    }

    public function down(): void
    {
        Schema::table('einvoice_documents', function (Blueprint $t) {
            $t->dropUnique(['company_id', 'environment', 'icv']);
            $t->unique(['company_id', 'icv']);
            $t->dropColumn('environment');
        });
    }
};
