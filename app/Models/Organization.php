<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** The paying customer. Platform data. */
class Organization extends Model
{
    use HasUlids;

    protected $fillable = ['name', 'type'];

    protected static function booted(): void
    {
        static::creating(fn (self $org) => $org->connect_code ??= Str::upper(Str::random(12)));

        // Every organisation starts on a trial; no code path can create one without a subscription.
        static::created(fn (self $org) => Subscription::startTrial($org));
    }

    public function supportGrants()
    {
        return $this->hasMany(SupportGrant::class);
    }

    public function subscription()
    {
        return $this->hasOne(Subscription::class);
    }

    public function memberships()
    {
        return $this->hasMany(Membership::class);
    }

    public function companies()
    {
        return $this->hasMany(Company::class);
    }
}
