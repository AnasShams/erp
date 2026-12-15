<?php

namespace App\Http\Middleware;

use App\Support\Entitlements;
use Closure;
use Illuminate\Http\Request;

/** Route middleware "feature:module.sales": the organisation's plan must include it. */
class RequireFeature
{
    public function handle(Request $request, Closure $next, string $key)
    {
        abort_unless(
            Entitlements::can($request->user()->currentOrganizationId(), $key),
            403,
            'Your plan does not include this part of the ERP. Ask us to move you to a plan that does.'
        );

        return $next($request);
    }
}
