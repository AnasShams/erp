<?php

namespace App\Models\Concerns;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Every business model: ULID key, only sees and writes the current company's rows. */
trait BelongsToCompany
{
    use HasUlids;

    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', fn (Builder $q) => $q->where($q->getModel()->qualifyColumn('company_id'), Tenant::id()));
        static::creating(function (Model $m) {
            $m->company_id = Tenant::id();
        });
    }
}
