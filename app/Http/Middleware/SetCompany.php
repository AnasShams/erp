<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;

/** Picks the company for this request. Access is re-checked every time, not trusted from the session. */
class SetCompany
{
    public function handle(Request $request, Closure $next)
    {
        $companies = $request->user()->companies()->orderBy('name')->get();
        $company = $companies->firstWhere('id', $request->session()->get('company_id')) ?? $companies->first();

        abort_unless($company, 403, 'Your account has no company assigned.');
        Tenant::set($company);

        view()->share(['currentCompany' => $company, 'myCompanies' => $companies]);

        return $next($request);
    }
}
