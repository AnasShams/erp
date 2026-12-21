<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\EinvoiceUnit;
use App\Services\Zatca\Einvoicing;
use App\Support\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SendPendingEinvoices extends Command
{
    protected $signature = 'einvoice:send-pending';

    protected $description = 'Send every waiting e-invoice to ZATCA, for all registered companies. Run it every few minutes (a schedule or cron job).';

    public function handle(Einvoicing $einvoicing): int
    {
        foreach (EinvoiceUnit::withoutGlobalScopes()->where('status', 'active')->pluck('company_id') as $id) {
            Tenant::run(Company::findOrFail($id), fn () => $einvoicing->process());
        }

        Cache::put('einvoice.last_run', now()->timestamp, now()->addDay());   // the go-live check reads this to see that something is calling the command

        return self::SUCCESS;
    }
}
