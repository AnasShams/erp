<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use BelongsToCompany;

    protected $fillable = ['user_id', 'action', 'auditable_type', 'auditable_id', 'diff', 'via_org_id', 'grant_id'];

    protected $casts = ['diff' => 'array'];

    /** The accounting firm, when an outside accountant made this change. */
    public function via()
    {
        return $this->belongsTo(Organization::class, 'via_org_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
