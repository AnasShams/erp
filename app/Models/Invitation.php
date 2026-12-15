<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** An emailed offer to join an organisation with a role and some companies. Platform data. */
class Invitation extends Model
{
    use HasUlids;

    protected $fillable = ['organization_id', 'email', 'role_key', 'company_ids', 'expires_at', 'invited_by'];

    protected $casts = ['company_ids' => 'array', 'expires_at' => 'datetime', 'accepted_at' => 'datetime', 'revoked_at' => 'datetime'];

    protected static function booted(): void
    {
        // A placeholder until issueToken() sets the real hash; nobody can know a token that hashes to it.
        static::creating(fn (self $i) => $i->token_hash ??= hash('sha256', Str::random(48)));
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function isUsable(): bool
    {
        return ! $this->accepted_at && ! $this->revoked_at && $this->expires_at->isFuture();
    }

    public function status(): string
    {
        return match (true) {
            (bool) $this->accepted_at => 'accepted',
            (bool) $this->revoked_at => 'revoked',
            $this->expires_at->isPast() => 'expired',
            default => 'pending',
        };
    }

    /** Looks an invitation up by the token from the link. Only the hash is stored. */
    public static function findByToken(string $token): ?self
    {
        return static::where('token_hash', hash('sha256', $token))->first();
    }

    /** Gives the invitation a fresh token and expiry and returns the token (the only time it exists in clear). */
    public function issueToken(): string
    {
        $token = Str::random(48);
        $this->forceFill(['token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7)])->save();

        return $token;
    }
}
