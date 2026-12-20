<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A document is queued when the invoice is made; its counter number and previous hash are given when it is signed, so they stay in sending order. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('einvoice_documents', function (Blueprint $t) {
            $t->unsignedBigInteger('icv')->nullable()->change();
            $t->string('previous_hash')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('einvoice_documents', function (Blueprint $t) {
            $t->unsignedBigInteger('icv')->nullable(false)->change();
            $t->string('previous_hash')->nullable(false)->change();
        });
    }
};
