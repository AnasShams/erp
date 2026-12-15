<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->unique(['company_id', 'id']);
            $table->ulid('user_id')->nullable(); // no FK: users are platform data
            $table->string('action');
            $table->string('auditable_type');
            $table->ulid('auditable_id')->nullable();
            $table->json('diff')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'auditable_type', 'auditable_id']);
        });

        // Gap-free document numbers (SO-000001, PO-000001 ...), one row per prefix.
        Schema::create('sequences', function (Blueprint $table) {
            $table->foreignUlid('company_id')->constrained();
            $table->string('name');
            $table->primary(['company_id', 'name']);
            $table->unsignedBigInteger('next_number')->default(1);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sequences');
        Schema::dropIfExists('audit_logs');
    }
};
