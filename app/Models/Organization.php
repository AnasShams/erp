<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** The paying customer. Platform data. */
class Organization extends Model
{
    use HasUlids;

    protected $fillable = ['name'];

    public function memberships()
    {
        return $this->hasMany(Membership::class);
    }

    public function companies()
    {
        return $this->hasMany(Company::class);
    }
}
