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
        'invoice_date', 'due_date', 'subtotal', 'tax', 'tax_rate', 'zero_rated_net', 'exempt_net', 'total', 'paid', 'credited', 'status',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date'     => 'date',
        'total'        => 'decimal:2',
        'paid'         => 'decimal:2',
        'subtotal'     => 'decimal:2',
        'tax'          => 'decimal:2',
        'credited'     => 'decimal:2',
    ];

    public function einvoice()
    {
        return $this->morphOne(EinvoiceDocument::class, 'subject');
    }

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
        return Money::sub(Money::sub($this->total, $this->paid), $this->credited);
    }

    /** Status follows the numbers: open while something is owed, otherwise paid (or credited if nothing was ever paid). */
    public function settle(): void
    {
        $this->status = Money::cmp($this->balance, 0) > 0 ? 'posted' : (Money::cmp($this->paid, 0) > 0 ? 'paid' : 'credited');
        $this->save();
    }

    public function creditNotes()
    {
        return $this->hasMany(CreditNote::class);
    }

    /** "posted" with some money received shows as "partial". */
    public function getDisplayStatusAttribute(): string
    {
        return $this->status === 'posted' && Money::cmp($this->paid, 0) > 0 ? 'partial' : $this->status;
    }
}
