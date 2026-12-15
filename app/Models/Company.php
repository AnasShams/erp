<?php

namespace App\Models;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** One set of books, owned by an organisation. Platform data. */
class Company extends Model
{
    use HasUlids;

    protected $fillable = ['organization_id', 'name', 'settings'];

    protected $casts = ['settings' => 'array'];

    /** A new company with the chart of accounts and a warehouse, without which nothing can be posted. */
    public static function provision(Organization $organization, string $name): self
    {
        return DB::transaction(function () use ($organization, $name) {
            $company = $organization->companies()->create(['name' => $name]);

            Tenant::run($company, function () {
                Warehouse::create(['code' => 'MAIN', 'name' => 'Main Warehouse']);

                // The codes are the defaults in config/erp.php, do not renumber them.
                foreach ([
                    ['1000', 'Cash', 'asset'],
                    ['1010', 'Bank', 'asset'],
                    ['1100', 'Accounts Receivable', 'asset'],
                    ['1200', 'Inventory', 'asset'],
                    ['1300', 'VAT Receivable (input)', 'asset'],
                    ['2000', 'Accounts Payable', 'liability'],
                    ['2100', 'VAT Payable (output)', 'liability'],
                    ['3000', "Owner's Equity", 'equity'],
                    ['4000', 'Sales Revenue', 'revenue'],
                    ['5000', 'Cost of Goods Sold', 'expense'],
                    ['5100', 'Inventory Adjustments', 'expense'],
                    ['6000', 'General Expenses', 'expense'],
                ] as [$code, $name, $type]) {
                    Account::create(compact('code', 'name', 'type'));
                }
            });

            return $company;
        });
    }

    public function users()
    {
        return $this->belongsToMany(User::class);
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }
}
