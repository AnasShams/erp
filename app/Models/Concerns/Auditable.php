<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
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
            $changes = $m->getChanges();
            unset($changes['updated_at']);
            if ($changes) {
                static::writeAudit($m, 'updated', $changes);
            }
        });

        static::deleted(fn (Model $m) => static::writeAudit($m, 'deleted', []));
    }

    protected static function writeAudit(Model $m, string $action, array $data): void
    {
        AuditLog::create([
            'user_id'        => Auth::id(),
            'action'         => $action,
            'auditable_type' => class_basename($m),
            'auditable_id'   => $m->getKey(),
            'diff'           => Arr::except($data, ['password', 'remember_token', 'created_at', 'updated_at']),
        ]);
    }
}
