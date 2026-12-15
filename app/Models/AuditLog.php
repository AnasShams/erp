<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use BelongsToCompany;

    protected $fillable = ['user_id', 'action', 'auditable_type', 'auditable_id', 'diff'];

    protected $casts = ['diff' => 'array'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
