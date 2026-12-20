<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** The company's ZATCA signing unit. Keys and secrets are encrypted at rest; never show them on a page or write them to a log. */
class EinvoiceUnit extends Model
{
    use BelongsToCompany;

    protected $fillable = ['environment', 'common_name', 'serial', 'invoice_types', 'private_key', 'csr', 'compliance_certificate', 'compliance_secret',
        'compliance_request_id', 'production_certificate', 'production_secret', 'status', 'last_icv', 'last_hash'];
    protected $hidden = ['private_key', 'compliance_certificate', 'compliance_secret', 'production_certificate', 'production_secret'];
    protected $casts = ['private_key' => 'encrypted', 'compliance_certificate' => 'encrypted', 'compliance_secret' => 'encrypted',
        'production_certificate' => 'encrypted', 'production_secret' => 'encrypted'];
}
