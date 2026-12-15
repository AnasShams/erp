<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class AccessRequest extends Model
{
    use HasUlids;

    protected $fillable = ['firm_org_id', 'client_org_id', 'message', 'requested_by'];

    protected $casts = ['decided_at' => 'datetime'];

    public function firm()
    {
        return $this->belongsTo(Organization::class, 'firm_org_id');
    }

    public function client()
    {
        return $this->belongsTo(Organization::class, 'client_org_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
