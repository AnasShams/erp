<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PeriodClosing extends Model
{
    use BelongsToCompany;

    protected $fillable = ['closed_through', 'note', 'user_id'];

    protected $casts = ['closed_through' => 'date'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** The date through which this company's books are closed, or null. */
    public static function closedThrough(): ?string
    {
        return static::latest('created_at')->latest('id')->first()?->closed_through?->toDateString();
    }
}
