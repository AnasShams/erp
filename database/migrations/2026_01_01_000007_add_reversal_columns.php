<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->timestamp('reversed_at')->nullable();
        });

        // A reversal is a normal journal entry that points back at the entry it cancels.
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->unsignedBigInteger('reversal_of_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('journal_entries', fn (Blueprint $table) => $table->dropColumn('reversal_of_id'));
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('reversed_at'));
    }
};
