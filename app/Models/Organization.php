<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** The paying customer. Platform data. */
class Organization extends Model
{
    use HasUlids;

    protected $fillable = ['name'];

    protected static function booted(): void
    {
        // Every organisation starts on a trial; no code path can create one without a subscription.
        static::created(fn (self $org) => Subscription::startTrial($org));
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
