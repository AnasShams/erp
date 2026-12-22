<?php

namespace App\Http\Middleware;

use App\Models\AccessGrant;
use App\Models\Company;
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

        // Platform staff under a support grant: read-only, every company of the organisation, no plan checks so a locked account can still be looked at.
        if ($user->supportGrant) {
            $companies = Company::where('organization_id', $user->supportGrant->organization_id)->orderBy('name')->get();
            $company = $companies->firstWhere('id', $request->session()->get('company_id')) ?? $companies->first();
            abort_unless($company, 403, 'This organisation has no company.');
            Tenant::set($company);
            $user->usePermissions(array_values(array_diff(config('erp.access_templates.reports.1'), config('erp.external_forbidden'))));
            view()->share(['currentCompany' => $company, 'myCompanies' => $companies, 'supportGrant' => $user->supportGrant, 'orgType' => 'business']);

            return $next($request);
        }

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

        // A firm person working inside a client: every request re-checks that the grant is still alive, so revoking is immediate.
        $grant = null;
        if ($membership && $request->session()->has('grant_id') && ! $request->routeIs('clients.*')) { // the portfolio itself is the firm's own page
            $grant = $this->usableGrant($user, $request->session()->get('grant_id'));
            if (! $grant) {
                $request->session()->forget(['grant_id', 'company_id']);

                return redirect()->route('clients.index')->with('error', 'Your access to that client has ended.');
            }
            $user->activeOrganizationId = $grant->client_org_id;
            $user->actingGrant = $grant;
        }

        $org = Organization::findOrFail($user->currentOrganizationId());
        abort_unless($org->status === 'active', 403, 'This organisation is suspended. Contact support.');
        view()->share('orgType', $org->type);

        // Trial or paid period over: a grace period of looking but not changing, then nothing.
        $orgId = $user->currentOrganizationId();
        $access = Entitlements::access($orgId);
        $paying = $request->routeIs('subscription.show', 'billing.checkout', 'billing.return', 'billing.receipt');   // an ended trial must still be able to pay
        abort_if($access === 'locked' && ! $paying, 403, 'This organisation\'s trial or subscription has ended. Contact us to continue; your data is kept.');
        abort_if($access === 'readonly' && ! $request->isMethodSafe() && ! $paying, 403, 'This organisation\'s trial or subscription has ended, so it is read-only for now. Contact us to continue.');
        view()->share('subscription', Entitlements::subscription($orgId));
        view()->share('subscriptionAccess', $access);
        view()->share('aiOn', $access === 'full' && Entitlements::can($orgId, 'ai.chat') && filled(config('erp.ai.api_key')));

        $companies = $grant
            ? Company::where('organization_id', $grant->client_org_id)->whereIn('id', $grant->company_ids)->orderBy('name')->get()
            : $user->companies()->orderBy('name')->get();
        $company = $companies->firstWhere('id', $request->session()->get('company_id')) ?? $companies->first();

        abort_unless($company, 403, 'Your account has no company assigned.');
        Tenant::set($company);

        if ($grant) {
            $user->usePermissions($grant->effectivePermissions());
            $request->isMethodSafe() || AccessGrant::log($grant, $user->id, $company->id, $request->method().' /'.$request->path());
        } elseif ($membership) {
            // A company-specific role beats the organisation role.
            $role = $company->pivot->role_id ? Role::findOrFail($company->pivot->role_id) : $membership->role;
            $user->usePermissions($role->permissionList());
        }

        view()->share(['currentCompany' => $company, 'myCompanies' => $companies, 'actingGrant' => $grant]);

        return $next($request);
    }

    /** The grant, only if alive and the user is an active member of the firm with the right to open clients. */
    private function usableGrant($user, string $id): ?AccessGrant
    {
        $grant = AccessGrant::find($id);
        if (! $grant?->isUsable()) {
            return null;
        }
        $firmRole = $user->memberships()->where('status', 'active')->where('organization_id', $grant->firm_org_id)->with('role')->first()?->role;

        return $firmRole && in_array('client.access', $firmRole->permissionList(), true) && $grant->allows($user) ? $grant : null;
    }
}
