<?php

use App\Models\Membership;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1, expand step: roles live in the database and a user can belong to many organisations.
 * Nothing is removed; users.organization_id and users.role stay as the "home" values until the contract step.
 * company_user doubles as the company membership: its new role_id overrides the organisation role for one company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->nullable()->constrained()->cascadeOnDelete(); // null = system role
            $table->string('key');
            $table->string('name');
            $table->timestamps();
            $table->unique(['organization_id', 'key']);
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignUlid('role_id')->constrained()->cascadeOnDelete();
            $table->string('permission');
            $table->primary(['role_id', 'permission']);
        });

        Schema::create('memberships', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('role_id')->constrained('roles');
            $table->string('status')->default('active'); // active | disabled
            $table->timestamps();
            $table->unique(['user_id', 'organization_id']);
        });

        Schema::table('company_user', function (Blueprint $table) {
            $table->foreignUlid('role_id')->nullable()->constrained('roles');
        });

        Membership::backfillFromUsers();
    }

    public function down(): void
    {
        Schema::table('company_user', fn (Blueprint $t) => $t->dropConstrainedForeignId('role_id'));
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
    }
};
