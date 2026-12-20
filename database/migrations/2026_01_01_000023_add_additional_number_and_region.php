<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ZATCA's validator (SDK rules BR-KSA-63/64/10) wants the Saudi National Address "additional number" and the buyer's region. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $t) {
            $t->string('additional_number', 4)->nullable();
            $t->string('region')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('partners', fn (Blueprint $t) => $t->dropColumn(['additional_number', 'region']));
    }
};
