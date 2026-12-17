<?php

use App\Models\Plan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The AI assistant: one row per message, so a plan can limit messages per month. Holds no message text. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->ulid('user_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['organization_id', 'created_at']);
        });

        Plan::syncDefaults(); // adds the two new entitlement rows to existing plans without touching other values
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage');
    }
};
