<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 7: platform staff can look inside an organisation only while that organisation has an open, time-boxed grant. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_grants', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'expires_at']);
        });

        // Every page the support person opened; the organisation reads it.
        Schema::create('support_access_log', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('grant_id')->constrained('support_grants')->cascadeOnDelete();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('platform_user_id')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->string('action');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['organization_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_access_log');
        Schema::dropIfExists('support_grants');
    }
};
