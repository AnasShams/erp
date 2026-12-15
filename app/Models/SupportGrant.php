<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class SupportGrant extends Model
{
    use HasUlids;

    protected $fillable = ['organization_id', 'created_by', 'note', 'expires_at'];

    protected $casts = ['expires_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function isLive(): bool
    {
        return ! $this->revoked_at && $this->expires_at->isFuture();
    }

    public function scopeLive($q)
    {
        return $q->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function log(?string $platformUserId, string $action): void
    {
        DB::table('support_access_log')->insert([
            'grant_id' => $this->id, 'organization_id' => $this->organization_id,
            'platform_user_id' => $platformUserId, 'action' => $action, 'created_at' => now(),
        ]);
    }
}
