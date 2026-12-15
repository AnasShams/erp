<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 3: the platform owner's own accounts, a trail of what they do, and organisation suspension. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_users', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');                       // owner | admin | support
            $table->text('mfa_secret')->nullable();       // encrypted
            $table->timestamp('mfa_confirmed_at')->nullable();
            $table->unsignedBigInteger('mfa_last_step')->default(0); // a code can be used once
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('platform_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('platform_user_id')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->string('action');                     // login, login_failed, mfa_enrolled, org_suspended, ...
            $table->string('target_type')->nullable();
            $table->string('target_id')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index('action');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->string('status')->default('active');  // active | suspended
        });
    }

    public function down(): void
    {
        Schema::table('organizations', fn (Blueprint $t) => $t->dropColumn('status'));
        Schema::dropIfExists('platform_audit_logs');
        Schema::dropIfExists('platform_users');
    }
};
