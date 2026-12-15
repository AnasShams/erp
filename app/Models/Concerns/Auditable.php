<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

/**
 * Add to any model to record created/updated/deleted events in audit_logs.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (Model $m) => static::writeAudit($m, 'created', $m->getAttributes()));

        static::updated(function (Model $m) {
            $changes = Arr::except($m->getChanges(), ['updated_at']);
            // Each changed field keeps what it was and what it became.
            $diff = collect($changes)->map(fn ($new, $field) => ['from' => $m->getOriginal($field), 'to' => $new])->all();
            if ($diff) {
                static::writeAudit($m, 'updated', $diff);
            }
        });

        static::deleted(fn (Model $m) => static::writeAudit($m, 'deleted', []));
    }

    protected static function writeAudit(Model $m, string $action, array $data): void
    {
        // Users are platform data: outside a company (login, seeding, console) there is no log to write to.
        // Business models cannot be saved without a company at all, so none of their changes are skipped.
        if (! Tenant::has()) {
            return;
        }

        AuditLog::create([
            'user_id'        => Auth::id(),
            'via_org_id'     => Auth::user()?->actingGrant?->firm_org_id,
            'grant_id'       => Auth::user()?->actingGrant?->id,
            'action'         => $action,
            'auditable_type' => class_basename($m),
            'auditable_id'   => $m->getKey(),
            'diff'           => Arr::except($data, ['password', 'remember_token', 'created_at', 'updated_at']),
        ]);
    }
}
