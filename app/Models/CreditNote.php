<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class CreditNote extends Model
{
    use Auditable, BelongsToCompany;

    protected $fillable = ['number', 'invoice_id', 'credit_date', 'subtotal', 'tax', 'total', 'reason'];

    protected $casts = ['credit_date' => 'date', 'subtotal' => 'decimal:2', 'tax' => 'decimal:2', 'total' => 'decimal:2'];

    public function einvoice()
    {
        return $this->morphOne(EinvoiceDocument::class, 'subject');
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }
}
