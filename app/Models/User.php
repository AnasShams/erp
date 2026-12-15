<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, HasUlids, Notifiable, Auditable;

    protected $fillable = ['organization_id', 'name', 'email', 'password', 'role', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    /** Set per request by SetCompany: the organisation the user is working in, and (when memberships are on) their permissions there. */
    public ?string $activeOrganizationId = null;

    /** Set while a firm person is working inside a client organisation. */
    public ?AccessGrant $actingGrant = null;

    /** Set for the stand-in user of a platform staff member working under a support grant. */
    public ?SupportGrant $supportGrant = null;

    private ?array $activePermissions = null;

    protected static function booted(): void
    {
        // Keeps the membership in step with the home organisation and role, so both models agree during the migration.
        static::saved(function (User $user) {
            if (($user->wasRecentlyCreated || $user->wasChanged(['organization_id', 'role'])) && array_key_exists($user->role, config('erp.roles'))) {
                Membership::assign($user, $user->organization_id, $user->role);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'is_active'         => 'boolean',
        ];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function memberships()
    {
        return $this->hasMany(Membership::class);
    }

    public function currentOrganizationId(): string
    {
        return $this->activeOrganizationId ?? $this->organization_id;
    }

    /** Companies this user may open, always limited to the organisation they are working in. */
    public function companies()
    {
        return $this->belongsToMany(Company::class)->withPivot('role_id')->where('companies.organization_id', $this->currentOrganizationId());
    }

    public function usePermissions(array $permissions): void
    {
        $this->activePermissions = $permissions;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** Permissions come from the role, see config/erp.php. Disabled accounts have none. */
    public function hasPermission(string $permission): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return in_array($permission, $this->activePermissions ?? config("erp.permissions.{$this->role}", []), true);
    }
}
