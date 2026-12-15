<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\PlatformAuditLog;
use App\Models\SupportGrant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** The organisation decides when our staff may look; staff cannot open anything without a live grant. */
class SupportController extends Controller
{
    public function index(Request $request)
    {
        $org = $request->user()->currentOrganizationId();

        return view('admin.support', [
            'grants'   => SupportGrant::where('organization_id', $org)->latest()->limit(20)->get(),
            'activity' => DB::table('support_access_log')->where('organization_id', $org)->leftJoin('platform_users', 'platform_users.id', '=', 'platform_user_id')
                ->select('support_access_log.*', 'platform_users.name as staff')->orderByDesc('support_access_log.id')->limit(50)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['hours' => 'required|integer|between:1,168', 'note' => 'nullable|string|max:200']);
        SupportGrant::create([
            'organization_id' => $request->user()->currentOrganizationId(), 'created_by' => $request->user()->id,
            'note' => $data['note'] ?? null, 'expires_at' => now()->addHours((int) $data['hours']),
        ]);

        return back()->with('success', 'Support access is open. It closes by itself, or you can close it earlier.');
    }

    public function revoke(Request $request, SupportGrant $grant)
    {
        abort_unless($grant->organization_id === $request->user()->currentOrganizationId(), 404);
        $grant->forceFill(['revoked_at' => $grant->revoked_at ?? now()])->save();

        return back()->with('success', 'Support access closed.');
    }

    public function enter(Request $request, Organization $organization, SupportGrant $grant)
    {
        abort_unless($grant->organization_id === $organization->id && $grant->isLive(), 404);

        $staff = Auth::guard('platform')->user();
        $request->session()->put('support_grant_id', $grant->id);
        $request->session()->forget('company_id');
        $grant->log($staff->id, 'entered');
        PlatformAuditLog::record('support_enter', $staff, $organization, ['grant' => $grant->id]);

        return redirect()->route('dashboard');
    }

    public function exit(Request $request)
    {
        $request->session()->forget(['support_grant_id', 'company_id']);

        return redirect()->route('platform.organizations');
    }
}
