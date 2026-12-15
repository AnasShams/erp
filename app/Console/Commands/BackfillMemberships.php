<?php

namespace App\Console\Commands;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillMemberships extends Command
{
    protected $signature = 'erp:backfill-memberships {--dry-run : show what would change, then roll back}';

    protected $description = 'Create a membership for every user without one (home organisation, current role). Safe to repeat.';

    public function handle(): int
    {
        DB::beginTransaction();
        $added = Membership::backfillFromUsers();
        $without = User::whereDoesntHave('memberships')->count();

        $this->info("Memberships to add: {$added}. Users still without a membership: {$without}.");

        if ($this->option('dry-run') || $without > 0) {
            DB::rollBack();
            $this->warn($this->option('dry-run') ? 'Dry run, nothing saved.' : 'Not saved: some users have an unknown role.');

            return $without > 0 ? self::FAILURE : self::SUCCESS;
        }

        DB::commit();

        return self::SUCCESS;
    }
}
