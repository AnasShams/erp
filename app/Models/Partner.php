<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Partner extends Model
{
    use Auditable, BelongsToCompany;

    protected $fillable = ['name', 'type', 'email', 'phone', 'address', 'is_active', 'is_business', 'vat_number', 'id_scheme', 'id_number', 'street', 'building_number', 'district', 'city', 'postal_code', 'country', 'additional_number', 'region'];

    protected $casts = ['is_active' => 'boolean', 'is_business' => 'boolean'];

    public function salesOrders()
    {
        return $this->hasMany(SalesOrder::class);
    }

    public function purchaseOrders()
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function scopeCustomers($q)
    {
        return $q->whereIn('type', ['customer', 'both'])->where('is_active', true)->orderBy('name');
    }

    public function scopeSuppliers($q)
    {
        return $q->whereIn('type', ['supplier', 'both'])->where('is_active', true)->orderBy('name');
    }
}
