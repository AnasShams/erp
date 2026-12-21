<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Plan extends Model
{
    use HasUlids;

    protected $fillable = ['key', 'name', 'sort', 'price_monthly', 'price_yearly'];

    /** key => value for this plan. */
    public function entitlements(): array
    {
        return DB::table('plan_entitlements')->where('plan_id', $this->id)->pluck('value', 'key')->all();
    }

    /** Creates missing plans and missing entitlement rows from config; never overwrites what the platform owner changed. */
    public static function syncDefaults(): void
    {
        foreach (config('erp.plans') as $key => [$name, $sort, $values]) {
            $plan = static::firstOrCreate(['key' => $key], ['name' => $name, 'sort' => $sort]);
            foreach ($values as $k => $v) {
                DB::table('plan_entitlements')->insertOrIgnore(['plan_id' => $plan->id, 'key' => $k, 'value' => $v]);
            }
        }
    }
}
