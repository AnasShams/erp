<?php

namespace App\Console\Commands;

use App\Models\PlatformUser;
use Illuminate\Console\Command;

/** For hosts without a shell: creates the first owner from PLATFORM_OWNER_EMAIL / PLATFORM_OWNER_PASSWORD, only while none exists. */
class PlatformBootstrap extends Command
{
    protected $signature = 'platform:bootstrap';

    protected $description = 'Create the first platform owner from environment variables (does nothing if one exists).';

    public function handle(): int
    {
        $email = config('erp.platform_owner.email');
        $password = config('erp.platform_owner.password');

        if (! $email || ! $password || PlatformUser::exists()) {
            return self::SUCCESS;
        }

        $error = PlatformCreateUser::make(strtolower($email), 'Platform Owner', 'owner', $password);
        $error ? $this->error($error) : $this->info('First platform owner created.');

        return $error ? self::FAILURE : self::SUCCESS;
    }
}
