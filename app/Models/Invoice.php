<?php

namespace App\Models;

use App\Support\Money;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use Auditable, BelongsToCompany;

    protected $fillable = [
        'number', 'type', 'partner_id', 'sales_order_id', 'purchase_order_id',
        'invoice_date', 'due_date', 'total', 'paid', 'status',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date'     => 'date',
        'total'        => 'decimal:2',
        'paid'         => 'decimal:2',
    ];

    public function partner()
    {
        return $this->belongsTo(Partner::class);
    }

    public function salesOrder()
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function getBalanceAttribute(): string
    {
        return Money::sub($this->total, $this->paid);
    }

    /** "posted" with some money received shows as "partial". */
    public function getDisplayStatusAttribute(): string
    {
        return $this->status === 'posted' && Money::cmp($this->paid, 0) > 0 ? 'partial' : $this->status;
    }
}
