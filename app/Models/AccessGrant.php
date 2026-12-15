<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** What a client organisation lets a firm do: which permissions, on which companies, read-only or not, until when. */
class AccessGrant extends Model
{
    use HasUlids;

    protected $fillable = ['client_org_id', 'firm_org_id', 'templates', 'permissions', 'company_ids', 'read_only', 'expires_at', 'created_by', 'assigned_user_ids'];

    protected $casts = ['templates' => 'array', 'assigned_user_ids' => 'array', 'permissions' => 'array', 'company_ids' => 'array', 'read_only' => 'boolean', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function client()
    {
        return $this->belongsTo(Organization::class, 'client_org_id');
    }

    public function firm()
    {
        return $this->belongsTo(Organization::class, 'firm_org_id');
    }

    /** Not revoked, not expired, and both organisations still active. Checked on every request, never cached. */
    public function isUsable(): bool
    {
        return ! $this->revoked_at
            && (! $this->expires_at || $this->expires_at->isFuture())
            && Organization::whereIn('id', [$this->client_org_id, $this->firm_org_id])->where('status', 'active')->count() === 2;
    }

    public function status(): string
    {
        return match (true) {
            (bool) $this->revoked_at => 'revoked',
            $this->expires_at && $this->expires_at->isPast() => 'expired',
            default => 'active',
        };
    }

    /** Whether this firm person may open the client: everyone with the right if none are named, else only those named. */
    public function allows(User $user): bool
    {
        return empty($this->assigned_user_ids) || in_array($user->id, $this->assigned_user_ids, true);
    }

    /** The grant's permissions, minus anything an outsider may never hold, minus every change if read-only. */
    public function effectivePermissions(): array
    {
        $perms = array_diff($this->permissions, config('erp.external_forbidden'));
        if ($this->read_only) {
            $perms = array_filter($perms, fn ($p) => str_ends_with($p, '.view') || str_contains($p, '.view_'));
        }

        return array_values($perms);
    }

    /** Builds the permission list from the chosen templates. */
    public static function permissionsFor(array $templates): array
    {
        return array_values(array_unique(array_merge(...array_map(fn ($t) => config("erp.access_templates.{$t}.1"), $templates))));
    }

    public static function log(self $grant, ?string $userId, ?string $companyId, string $action): void
    {
        DB::table('access_log')->insert([
            'grant_id' => $grant->id, 'user_id' => $userId, 'client_org_id' => $grant->client_org_id,
            'on_company' => $companyId, 'action' => $action, 'created_at' => now(),
        ]);
    }
}
