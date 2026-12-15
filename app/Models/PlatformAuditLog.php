<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformAuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['platform_user_id', 'action', 'target_type', 'target_id', 'meta', 'ip'];

    protected $casts = ['meta' => 'array', 'created_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(PlatformUser::class, 'platform_user_id');
    }

    public static function record(string $action, ?PlatformUser $user = null, ?Model $target = null, array $meta = []): void
    {
        static::create([
            'platform_user_id' => $user?->id, 'action' => $action,
            'target_type' => $target ? class_basename($target) : null, 'target_id' => $target?->getKey(),
            'meta' => $meta ?: null, 'ip' => request()->ip(),
        ]);
    }
}
