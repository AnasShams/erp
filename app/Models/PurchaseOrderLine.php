<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrderLine extends Model
{
    use BelongsToCompany;

    protected $fillable = ['purchase_order_id', 'product_id', 'quantity', 'unit_cost', 'line_total'];

    protected $casts = ['quantity' => 'decimal:3', 'unit_cost' => 'decimal:2', 'line_total' => 'decimal:2'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
