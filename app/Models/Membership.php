<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** A user's place in one organisation, with the role they hold there. */
class Membership extends Model
{
    use HasUlids;

    protected $fillable = ['user_id', 'organization_id', 'role_id', 'status'];

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    /** One membership per existing user, in their home organisation with their current role. Returns how many were added. */
    public static function backfillFromUsers(): int
    {
        Role::syncSystemRoles();
        $added = 0;

        foreach (User::whereDoesntHave('memberships')->whereNotNull('organization_id')->cursor() as $user) {
            if (array_key_exists($user->role, config('erp.roles'))) {
                static::assign($user, $user->organization_id, $user->role);
                $added++;
            }
        }

        return $added;
    }

    /** Gives (or changes) the user's role in an organisation using a system role key. */
    public static function assign(User $user, string $organizationId, string $roleKey): self
    {
        return static::updateOrCreate(
            ['user_id' => $user->id, 'organization_id' => $organizationId],
            ['role_id' => Role::system($roleKey)->id],
        );
    }
}
