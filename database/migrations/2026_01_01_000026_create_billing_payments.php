<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A plan with no price is not for sale online ("contact us").
        Schema::table('plans', function (Blueprint $t) {
            $t->decimal('price_monthly', 12, 2)->nullable();
            $t->decimal('price_yearly', 12, 2)->nullable();
        });

        Schema::create('billing_payments', function (Blueprint $t) {
            $t->ulid('id')->primary();
            $t->ulid('organization_id')->index();
            $t->ulid('plan_id');
            $t->string('billing_cycle', 10);                    // monthly | yearly
            $t->decimal('amount', 12, 2);
            $t->string('currency', 3);
            $t->string('status', 10)->default('pending');       // pending | paid | failed
            $t->string('tap_charge_id')->nullable()->unique();
            $t->string('tap_status', 20)->nullable();
            $t->string('message')->nullable();
            $t->ulid('created_by')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('period_ends_at')->nullable();        // where the subscription ends after this payment
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_payments');
        Schema::table('plans', fn (Blueprint $t) => $t->dropColumn(['price_monthly', 'price_yearly']));
    }
};
