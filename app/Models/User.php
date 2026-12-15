<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, HasUlids, Notifiable, Auditable;

    protected $fillable = ['organization_id', 'name', 'email', 'password', 'role', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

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

    /** Companies this user may open, always limited to their own organisation. */
    public function companies()
    {
        return $this->belongsToMany(Company::class)->where('companies.organization_id', $this->organization_id);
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

        return in_array($permission, config("erp.permissions.{$this->role}", []), true);
    }
}
