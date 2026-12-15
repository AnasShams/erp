<?php

use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 4: plans are rows, entitlements are rows, and every organisation has one subscription. No payment provider yet. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('key')->unique();
            $table->string('name');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('plan_entitlements', function (Blueprint $table) {
            $table->foreignUlid('plan_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->string('value'); // "true"/"false", a number, or "unlimited"
            $table->primary(['plan_id', 'key']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignUlid('plan_id')->constrained('plans');
            $table->string('status');                       // trialing | active | cancelled
            $table->string('billing_cycle')->default('monthly'); // monthly | annual (informational until a provider is added)
            $table->timestamp('ends_at')->nullable();       // end of the trial or paid period; null = no end
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('subscription_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('type');                         // trial_started, plan_changed, status_changed, period_changed
            $table->json('meta')->nullable();
            $table->foreignUlid('platform_user_id')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index('organization_id');
        });

        Plan::syncDefaults();

        // Organisations that already exist keep working: active on the Business plan, no end date.
        foreach (Organization::cursor() as $org) {
            Subscription::create([
                'organization_id' => $org->id, 'plan_id' => Plan::where('key', 'business')->value('id'),
                'status' => 'active', 'ends_at' => null,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_events');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plan_entitlements');
        Schema::dropIfExists('plans');
    }
};
