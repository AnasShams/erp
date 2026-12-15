<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Staff of the product owner. Separate from tenant users: other table, other guard, never inside a tenant. */
class PlatformUser extends Authenticatable
{
    use HasUlids;

    protected $fillable = ['name', 'email', 'password', 'role', 'is_active'];

    protected $hidden = ['password', 'remember_token', 'mfa_secret'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'mfa_secret' => 'encrypted', 'mfa_confirmed_at' => 'datetime', 'is_active' => 'boolean', 'last_login_at' => 'datetime'];
    }

    /** owner and admin may change things; support only looks. */
    public function canManage(): bool
    {
        return in_array($this->role, ['owner', 'admin'], true);
    }

    /** Keeps the tenant Gate::before hook from ever treating platform staff as tenant users. */
    public function hasPermission(string $permission): bool
    {
        return false;
    }
}
