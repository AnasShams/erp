<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class JournalEntry extends Model
{
    use Auditable, BelongsToCompany;

    protected $fillable = ['number', 'date', 'memo', 'source_type', 'source_id', 'user_id', 'reversal_of_id'];

    protected $casts = ['date' => 'date'];

    public function lines()
    {
        return $this->hasMany(JournalLine::class);
    }

    public function source()
    {
        return $this->morphTo();
    }

    /** The entry that cancels this one, if any. */
    public function reversal()
    {
        return $this->hasOne(JournalEntry::class, 'reversal_of_id');
    }

    /** For a reversal entry: the entry it cancels. */
    public function original()
    {
        return $this->belongsTo(JournalEntry::class, 'reversal_of_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
