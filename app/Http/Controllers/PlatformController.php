<?php

namespace App\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\PlatformAuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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

        return view('platform.organization', compact('organization', 'members'));
    }

    public function status(Request $request, Organization $organization)
    {
        $data = $request->validate([
            'status' => 'required|in:active,suspended',
            'reason' => 'required_if:status,suspended|nullable|string|max:255',
        ]);

        $organization->forceFill(['status' => $data['status']])->save();
        PlatformAuditLog::record($data['status'] === 'suspended' ? 'org_suspended' : 'org_activated',
            Auth::guard('platform')->user(), $organization, ['reason' => $data['reason'] ?? null]);

        return back()->with('success', "{$organization->name} is now {$data['status']}.");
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
