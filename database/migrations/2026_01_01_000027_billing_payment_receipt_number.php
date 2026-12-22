<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_payments', fn (Blueprint $t) => $t->string('receipt_number', 20)->nullable()->unique());

        // Payments already taken (test payments) get their numbers in the order they were paid.
        foreach (DB::table('billing_payments')->where('status', 'paid')->orderBy('paid_at')->orderBy('id')->get() as $i => $p) {
            DB::table('billing_payments')->where('id', $p->id)->update(['receipt_number' => sprintf('RCPT-%06d', $i + 1)]);
        }
    }

    public function down(): void
    {
        Schema::table('billing_payments', fn (Blueprint $t) => $t->dropColumn('receipt_number'));
    }
};
