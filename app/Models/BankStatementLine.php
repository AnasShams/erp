<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class BankStatementLine extends Model
{
    use BelongsToCompany;

    protected $fillable = ['batch', 'line_date', 'description', 'amount', 'journal_line_id', 'matched_at'];

    protected $casts = ['line_date' => 'date', 'amount' => 'decimal:2', 'matched_at' => 'datetime'];

    public function journalLine()
    {
        return $this->belongsTo(JournalLine::class);
    }
}
