<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** A named set of permissions. organization_id null = system role, seeded from config/erp.php. */
class Role extends Model
{
    use HasUlids;

    protected $fillable = ['organization_id', 'key', 'name'];

    public function permissionList(): array
    {
        return DB::table('role_permissions')->where('role_id', $this->id)->pluck('permission')->all();
    }

    /** The system role for a key such as "sales". */
    public static function system(string $key): self
    {
        return static::whereNull('organization_id')->where('key', $key)->firstOrFail();
    }

    /** Makes the database copy of the system roles match config/erp.php. Safe to run again. */
    public static function syncSystemRoles(): void
    {
        foreach (config('erp.roles') as $key => $name) {
            $role = static::updateOrCreate(['organization_id' => null, 'key' => $key], ['name' => $name]);
            DB::table('role_permissions')->where('role_id', $role->id)->delete();
            DB::table('role_permissions')->insert(
                array_map(fn ($p) => ['role_id' => $role->id, 'permission' => $p], array_values(array_unique(config("erp.permissions.{$key}", []))))
            );
        }
    }
}
