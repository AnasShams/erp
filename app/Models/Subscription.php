<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** One per organisation. The only date that matters is ends_at; what happens after it is computed, never stored. */
class Subscription extends Model
{
    use HasUlids;

    protected $fillable = ['organization_id', 'plan_id', 'status', 'billing_cycle', 'ends_at', 'cancelled_at'];

    protected $casts = ['ends_at' => 'datetime', 'cancelled_at' => 'datetime'];

    protected static function booted(): void
    {
        static::saved(fn () => \App\Support\Entitlements::flush());
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    /** full: everything. readonly: look but not change (grace after the end). locked: nothing. */
    public function access(): string
    {
        if (! $this->ends_at || now()->lte($this->ends_at)) {
            return 'full';
        }

        return now()->lte($this->ends_at->copy()->addDays(config('erp.trial.grace_days'))) ? 'readonly' : 'locked';
    }

    public static function startTrial(Organization $org): self
    {
        $sub = static::create([
            'organization_id' => $org->id, 'plan_id' => Plan::where('key', $org->type === 'firm' ? 'firm' : config('erp.trial.plan'))->firstOrFail()->id,
            'status' => 'trialing', 'ends_at' => now()->addDays(config('erp.trial.days')),
        ]);
        static::log($org->id, 'trial_started', ['plan' => $org->type === 'firm' ? 'firm' : config('erp.trial.plan'), 'days' => config('erp.trial.days')]);

        return $sub;
    }

    public static function log(string $organizationId, string $type, array $meta = [], ?string $platformUserId = null): void
    {
        DB::table('subscription_events')->insert([
            'organization_id' => $organizationId, 'type' => $type, 'meta' => json_encode($meta),
            'platform_user_id' => $platformUserId, 'created_at' => now(),
        ]);
    }
}
