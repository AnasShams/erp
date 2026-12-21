<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** What was sent, or will be sent, to ZATCA for one invoice or credit note. Not audited: the XML is large and never edited. */
class EinvoiceDocument extends Model
{
    use BelongsToCompany;

    protected $fillable = ['subject_type', 'subject_id', 'uuid', 'environment', 'icv', 'previous_hash', 'invoice_hash', 'issued_at', 'status', 'xml', 'cleared_xml', 'qr', 'response', 'attempts', 'submitted_at'];
    protected $casts = ['issued_at' => 'datetime', 'submitted_at' => 'datetime', 'response' => 'array'];

    public function subject()
    {
        return $this->morphTo();
    }
}
