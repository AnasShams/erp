<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMove extends Model
{
    protected $fillable = [
        'product_id', 'warehouse_id', 'quantity', 'unit_cost', 'type',
        'reference_type', 'reference_id', 'note', 'user_id',
    ];

    protected $casts = ['quantity' => 'decimal:3', 'unit_cost' => 'decimal:2'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reference()
    {
        return $this->morphTo();
    }
}
