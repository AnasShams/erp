<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Models\Role;
use App\Support\Entitlements;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;

/** Picks the organisation and company for this request. Access is re-checked every time, not trusted from the session. */
class SetCompany
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $membership = null;

        if (config('erp.use_memberships')) {
            $memberships = $user->memberships()->where('status', 'active')->whereHas('organization', fn ($q) => $q->where('status', 'active'))
                ->with(['organization', 'role'])->get()->sortBy('organization.name');
            abort_if($memberships->isEmpty(), 403, 'Your account has no active organisation. It may have been suspended; contact support.');

            $membership = $memberships->firstWhere('organization_id', $request->session()->get('organization_id'))
                ?? ($memberships->count() === 1 ? $memberships->first() : null);

            if (! $membership) {
                return redirect()->route('organizations.index'); // several organisations and none chosen yet
            }
            $user->activeOrganizationId = $membership->organization_id;
            view()->share('myOrganizations', $memberships);
        }

        abort_unless(Organization::whereKey($user->currentOrganizationId())->value('status') === 'active', 403, 'This organisation is suspended. Contact support.');

        // Trial or paid period over: a grace period of looking but not changing, then nothing.
        $orgId = $user->currentOrganizationId();
        $access = Entitlements::access($orgId);
        abort_if($access === 'locked', 403, 'This organisation\'s trial or subscription has ended. Contact us to continue; your data is kept.');
        abort_if($access === 'readonly' && ! $request->isMethodSafe(), 403, 'This organisation\'s trial or subscription has ended, so it is read-only for now. Contact us to continue.');
        view()->share('subscription', Entitlements::subscription($orgId));
        view()->share('subscriptionAccess', $access);

        $companies = $user->companies()->orderBy('name')->get();
        $company = $companies->firstWhere('id', $request->session()->get('company_id')) ?? $companies->first();

        abort_unless($company, 403, 'Your account has no company assigned.');
        Tenant::set($company);

        if ($membership) {
            // A company-specific role beats the organisation role.
            $role = $company->pivot->role_id ? Role::findOrFail($company->pivot->role_id) : $membership->role;
            $user->usePermissions($role->permissionList());
        }

        view()->share(['currentCompany' => $company, 'myCompanies' => $companies]);

        return $next($request);
    }
}
