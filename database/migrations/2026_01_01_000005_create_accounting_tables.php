<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->unique(['company_id', 'id']);
            $table->string('code');
            $table->unique(['company_id', 'code']);
            $table->string('name');
            $table->string('type'); // asset | liability | equity | revenue | expense
            $table->timestamps();
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->unique(['company_id', 'id']);
            $table->string('number');
            $table->unique(['company_id', 'number']);
            $table->date('date');
            $table->string('memo');
            $table->nullableUlidMorphs('source');      // the document that produced this entry
            $table->ulid('user_id')->nullable(); // no FK: users are platform data
            $table->timestamps();
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->unique(['company_id', 'id']);
            $table->ulid('journal_entry_id');
            $table->foreign(['company_id', 'journal_entry_id'])->references(['company_id', 'id'])->on('journal_entries')->cascadeOnDelete();
            $table->ulid('account_id');
            $table->foreign(['company_id', 'account_id'])->references(['company_id', 'id'])->on('accounts');
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->string('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('accounts');
    }
};
