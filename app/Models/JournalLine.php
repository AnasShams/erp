<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class JournalLine extends Model
{
    use BelongsToCompany;

    protected $fillable = ['journal_entry_id', 'account_id', 'debit', 'credit', 'description'];

    protected $casts = ['debit' => 'decimal:2', 'credit' => 'decimal:2'];

    public function entry()
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }
}
