<?php

namespace App\Providers;

use App\Support\Tenant;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // A queued job gets its company back (or none) before it runs.
        Context::hydrated(fn () => Tenant::applyToDatabase());

        // Makes can:sales.create, @can('sales.create') and $user->can('sales.create') all read config/erp.php
        Gate::before(fn ($user, string $ability) => $user->hasPermission($ability));
    }
}
