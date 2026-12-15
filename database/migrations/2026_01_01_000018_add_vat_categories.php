<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Per-line VAT: a product is standard-rated, zero-rated or exempt; documents remember the net of each. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->string('tax_category')->default('standard')); // standard | zero | exempt
        Schema::table('invoices', function (Blueprint $t) {
            $t->decimal('zero_rated_net', 14, 2)->default(0);
            $t->decimal('exempt_net', 14, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn(['zero_rated_net', 'exempt_net']));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('tax_category'));
    }
};
