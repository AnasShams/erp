<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** One attempt to pay for a plan. The subscription changes only when this becomes paid. */
class BillingPayment extends Model
{
    use HasUlids;

    protected $fillable = ['organization_id', 'plan_id', 'billing_cycle', 'amount', 'currency', 'status', 'tap_charge_id', 'tap_status', 'message', 'created_by', 'paid_at', 'period_ends_at', 'receipt_number'];

    protected $casts = ['paid_at' => 'datetime', 'period_ends_at' => 'datetime'];

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }
}
