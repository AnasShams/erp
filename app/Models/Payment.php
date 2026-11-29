<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = ['invoice_id', 'payment_date', 'amount', 'method', 'reference', 'reversed_at'];

    protected $casts = ['payment_date' => 'date', 'amount' => 'decimal:2', 'reversed_at' => 'datetime'];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }
}
