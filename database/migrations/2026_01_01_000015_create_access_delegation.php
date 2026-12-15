<?php

use App\Models\Organization;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Phase 6: accounting firms working inside independent client organisations.
 * A client stays a normal organisation; it grants a firm named permissions on named companies, and can take them back at once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('type')->default('business');   // business | firm
            $table->string('connect_code')->nullable()->unique(); // what a firm enters to ask this organisation for access
        });
        foreach (Organization::whereNull('connect_code')->cursor() as $org) {
            $org->forceFill(['connect_code' => Str::upper(Str::random(12))])->saveQuietly();
        }

        Schema::create('access_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('firm_org_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignUlid('client_org_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('message')->nullable();
            $table->string('status')->default('pending');   // pending | approved | rejected
            $table->foreignUlid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['client_org_id', 'status']);
        });

        Schema::create('access_grants', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('client_org_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignUlid('firm_org_id')->constrained('organizations')->cascadeOnDelete();
            $table->json('templates');
            $table->json('permissions');
            $table->json('company_ids');
            $table->boolean('read_only')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignUlid('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['firm_org_id', 'revoked_at']);
            $table->index(['client_org_id', 'revoked_at']);
        });

        // What each firm person did inside a client, readable by that client.
        Schema::create('access_log', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('grant_id')->constrained('access_grants')->cascadeOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('client_org_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('on_company')->nullable();   // not named company_id: the client organisation reads this table, it is not under company RLS
            $table->string('action');                       // opened | POST /sales ...
            $table->timestamp('created_at')->useCurrent();
            $table->index(['client_org_id', 'id']);
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('via_org_id')->nullable();      // the firm, when an outside accountant made the change
            $table->string('grant_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', fn (Blueprint $t) => $t->dropColumn(['via_org_id', 'grant_id']));
        Schema::dropIfExists('access_log');
        Schema::dropIfExists('access_grants');
        Schema::dropIfExists('access_requests');
        Schema::table('organizations', fn (Blueprint $t) => $t->dropColumn(['type', 'connect_code']));
    }
};
