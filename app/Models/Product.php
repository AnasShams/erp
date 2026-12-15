<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use Auditable, BelongsToCompany;

    protected $fillable = ['sku', 'name', 'unit', 'cost_price', 'sale_price', 'reorder_level', 'tax_category', 'is_active'];

    protected $casts = [
        'cost_price'    => 'decimal:4',
        'sale_price'    => 'decimal:2',
        'reorder_level' => 'decimal:3',
        'is_active'     => 'boolean',
    ];

    public function stockMoves()
    {
        return $this->hasMany(StockMove::class);
    }

    /** Adds an "on_hand" attribute computed from the stock ledger. */
    public function scopeWithOnHand($q)
    {
        return $q->withSum('stockMoves as on_hand', 'quantity');
    }
}
