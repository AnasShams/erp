<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Phase 2: invitations, the owner role, and existing (admin-created) accounts count as verified. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('role_key');
            $table->json('company_ids');
            $table->string('token_hash', 64)->unique(); // only the hash is stored; the link in the email is the only copy of the token
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignUlid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['organization_id', 'email']);
        });

        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
        Role::syncSystemRoles();
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
    }
};
