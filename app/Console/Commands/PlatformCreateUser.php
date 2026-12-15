<?php

namespace App\Console\Commands;

use App\Models\PlatformAuditLog;
use App\Models\PlatformUser;
use Illuminate\Console\Command;

class PlatformCreateUser extends Command
{
    protected $signature = 'platform:create-user {email} {--name=Platform Owner} {--role=owner : owner, admin or support}';

    protected $description = 'Create a platform account. The authenticator is set up at first sign-in.';

    public function handle(): int
    {
        $error = static::make(strtolower($this->argument('email')), $this->option('name'), $this->option('role'), (string) $this->secret('Password (at least 12 characters)'));
        $error ? $this->error($error) : $this->info('Created. Sign in at /platform/login; you will be asked to set up the authenticator.');

        return $error ? self::FAILURE : self::SUCCESS;
    }

    /** Shared with platform:bootstrap. Returns an error message, or null when the account was created. */
    public static function make(string $email, string $name, string $role, string $password): ?string
    {
        if (! in_array($role, ['owner', 'admin', 'support'], true) || strlen($password) < 12 || PlatformUser::where('email', $email)->exists()) {
            return 'Role must be owner, admin or support; the password at least 12 characters; and the email new.';
        }

        $user = PlatformUser::create(['name' => $name, 'email' => $email, 'password' => $password, 'role' => $role, 'is_active' => true]);
        PlatformAuditLog::record('platform_user_created', null, $user, ['role' => $role]);

        return null;
    }
}
