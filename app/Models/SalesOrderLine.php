<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SalesOrderLine extends Model
{
    use BelongsToCompany;

    protected $fillable = ['sales_order_id', 'product_id', 'quantity', 'unit_price', 'unit_cost', 'line_total'];

    protected $casts = ['quantity' => 'decimal:3', 'unit_price' => 'decimal:2', 'unit_cost' => 'decimal:4', 'line_total' => 'decimal:2'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
