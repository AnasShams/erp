<?php

namespace App\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\Subscription;
use App\Support\Entitlements;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** The owner's view of the whole product: who the customers are, and the switch to suspend one. Metadata only, never business records. */
class PlatformController extends Controller
{
    public function organizations(Request $request)
    {
        $orgs = Organization::query()
            ->when($request->q, fn ($q, $term) => $q->where('name', 'like', '%'.$term.'%'))
            ->withCount(['companies', 'memberships'])
            ->orderBy('name')->paginate(25)->withQueryString();

        return view('platform.organizations', compact('orgs'));
    }

    public function organization(Organization $organization)
    {
        $organization->load(['companies' => fn ($q) => $q->withCount('users')->orderBy('name')]);
        $members = Membership::where('organization_id', $organization->id)->with(['user', 'role'])->get()->sortBy('user.name');

        return view('platform.organization', [
            'organization' => $organization, 'members' => $members, 'plans' => Plan::orderBy('sort')->get(),
            'subscription' => $organization->subscription?->load('plan'),
            'payments' => \App\Models\BillingPayment::where('organization_id', $organization->id)->with('plan')->latest()->limit(20)->get(),
            'supportGrants' => $organization->supportGrants()->live()->latest()->get(),
            'events' => DB::table('subscription_events')->where('organization_id', $organization->id)->latest('id')->limit(20)->get(),
            'usage' => collect(['max_users', 'max_companies'])->mapWithKeys(fn ($k) => [config("erp.entitlements.{$k}.0") => Entitlements::used($organization->id, $k).' of '.(Entitlements::limit($organization->id, $k) ?? 'unlimited')]),
        ]);
    }

    public function status(Request $request, Organization $organization)
    {
        $data = $request->validate([
            'status' => 'required|in:active,suspended',
            'reason' => 'required_if:status,suspended|nullable|string|max:255',
        ]);

        $organization->forceFill(['status' => __($data['status'])])->save();
        PlatformAuditLog::record($data['status'] === 'suspended' ? 'org_suspended' : 'org_activated',
            Auth::guard('platform')->user(), $organization, ['reason' => $data['reason'] ?? null]);

        return back()->with('success', __(':name is now :status.', ['name' => $organization->name, 'status' => $data['status']]));
    }

    /** Change plan, status or end date by hand (until a payment provider does it). Every change is written to the history. */
    public function subscription(Request $request, Organization $organization)
    {
        $data = $request->validate([
            'plan_id'       => 'required|exists:plans,id',
            'status'        => 'required|in:trialing,active,cancelled',
            'billing_cycle' => 'required|in:monthly,annual',
            'ends_at'       => 'nullable|date',
        ]);
        $sub = $organization->subscription;
        $before = $sub->only(['plan_id', 'status', 'billing_cycle', 'ends_at']);

        $sub->fill($data + ['ends_at' => null]);
        $sub->cancelled_at = $data['status'] === 'cancelled' ? ($sub->cancelled_at ?? now()) : null;
        $sub->save();

        $actor = Auth::guard('platform')->user();
        Subscription::log($organization->id, 'subscription_changed', ['before' => $before, 'after' => $sub->only(['plan_id', 'status', 'billing_cycle', 'ends_at'])], $actor->id);
        PlatformAuditLog::record('subscription_changed', $actor, $organization);

        return back()->with('success', 'Subscription saved.');
    }

    public function plans()
    {
        return view('platform.plans', ['plans' => Plan::orderBy('sort')->get()]);
    }

    public function updatePlan(Request $request, Plan $plan)
    {
        $prices = $request->validate(['price_monthly' => 'nullable|numeric|min:0.5|max:99999999', 'price_yearly' => 'nullable|numeric|min:0.5|max:99999999']);
        $plan->update(['price_monthly' => $prices['price_monthly'] ?? null, 'price_yearly' => $prices['price_yearly'] ?? null]);
        $values = [];
        foreach (config('erp.entitlements') as $key => [$label, $type]) {
            $input = $request->input('e.'.str_replace('.', '_', $key));
            if ($type === 'bool') {
                $values[$key] = $input ? 'true' : 'false';
            } else {
                $request->validate(['e.'.str_replace('.', '_', $key) => ['required', 'regex:/^(unlimited|\d+)$/']]);
                $values[$key] = $input;
            }
        }
        foreach ($values as $key => $value) {
            DB::table('plan_entitlements')->updateOrInsert(['plan_id' => $plan->id, 'key' => $key], ['value' => $value]);
        }
        Entitlements::flush();
        PlatformAuditLog::record('plan_changed', Auth::guard('platform')->user(), $plan, $values);

        return back()->with('success', __(':name saved. It applies to everyone on this plan from their next request.', ['name' => $plan->name]));
    }

    public function users(Request $request)
    {
        $users = User::query()
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('email', 'like', '%'.$t.'%')->orWhere('name', 'like', '%'.$t.'%')))
            ->with(['memberships.organization', 'memberships.role'])
            ->orderBy('email')->paginate(25)->withQueryString();

        return view('platform.users', compact('users'));
    }

    public function audit()
    {
        return view('platform.audit', ['logs' => PlatformAuditLog::with('user')->latest('id')->paginate(30)]);
    }
}
