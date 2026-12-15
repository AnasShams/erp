<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrder extends Model
{
    use Auditable, BelongsToCompany;

    protected $fillable = ['number', 'partner_id', 'warehouse_id', 'order_date', 'status', 'notes', 'total', 'user_id'];

    protected $casts = ['order_date' => 'date', 'total' => 'decimal:2'];

    public function partner()
    {
        return $this->belongsTo(Partner::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function lines()
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }

    public function invoice()
    {
        return $this->hasOne(Invoice::class)->where('status', '!=', 'cancelled');
    }
}
