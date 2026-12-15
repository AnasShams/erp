<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The firm decides which of its own people may open a client; empty means everyone who may open clients. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('access_grants', fn (Blueprint $t) => $t->json('assigned_user_ids')->nullable());
    }

    public function down(): void
    {
        Schema::table('access_grants', fn (Blueprint $t) => $t->dropColumn('assigned_user_ids'));
    }
};
