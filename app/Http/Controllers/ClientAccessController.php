<?php

namespace App\Http\Controllers;

use App\Models\AccessGrant;
use App\Models\AccessRequest;
use App\Models\Company;
use App\Models\Organization;
use App\Support\Entitlements;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The client's side: what an accounting firm has been given, what it asked for, what it did, and the switch to take it back. */
class ClientAccessController extends Controller
{
    public function index(Request $request)
    {
        $org = $request->user()->currentOrganizationId();

        return view('admin.access', [
            'organization' => Organization::findOrFail($org),
            'requests'     => AccessRequest::where('client_org_id', $org)->where('status', 'pending')->with(['firm', 'requester'])->latest()->get(),
            'grants'       => AccessGrant::where('client_org_id', $org)->with('firm')->latest()->get(),
            'companies'    => Company::where('organization_id', $org)->orderBy('name')->get(),
            'activity'     => DB::table('access_log')->where('client_org_id', $org)->leftJoin('users', 'users.id', '=', 'access_log.user_id')
                ->select('access_log.*', 'users.name as user_name')->orderByDesc('access_log.id')->limit(30)->get(),
        ]);
    }

    public function approve(Request $request, AccessRequest $accessRequest)
    {
        $org = $request->user()->currentOrganizationId();
        abort_unless($accessRequest->client_org_id === $org && $accessRequest->status === 'pending', 404);

        $data = $request->validate([
            'templates'   => 'required|array|min:1',
            'templates.*' => Rule::in(array_keys(config('erp.access_templates'))),
            'companies'   => 'required|array|min:1',
            'companies.*' => Rule::exists('companies', 'id')->where('organization_id', $org),
            'expires_at'  => 'nullable|date|after:today',
        ]);

        $firm = $accessRequest->firm;
        if ($firm->status !== 'active' || ! Entitlements::hasRoom($firm->id, 'firm.max_clients')) {
            return back()->with('error', 'That firm cannot take on another client right now.');
        }

        DB::transaction(function () use ($request, $accessRequest, $data, $org) {
            // One live grant per firm and client: a new approval replaces the old one.
            AccessGrant::where('client_org_id', $org)->where('firm_org_id', $accessRequest->firm_org_id)->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'revoked_by' => $request->user()->id]);

            AccessGrant::create([
                'client_org_id' => $org, 'firm_org_id' => $accessRequest->firm_org_id, 'templates' => $data['templates'],
                'permissions' => AccessGrant::permissionsFor($data['templates']), 'company_ids' => array_values($data['companies']),
                'read_only' => $request->boolean('read_only'), 'expires_at' => $data['expires_at'] ?? null, 'created_by' => $request->user()->id,
            ]);
            $accessRequest->forceFill(['status' => 'approved', 'decided_by' => $request->user()->id, 'decided_at' => now()])->save();
        });

        return back()->with('success', __(':name now has access.', ['name' => $firm->name]));
    }

    public function reject(Request $request, AccessRequest $accessRequest)
    {
        abort_unless($accessRequest->client_org_id === $request->user()->currentOrganizationId() && $accessRequest->status === 'pending', 404);
        $accessRequest->forceFill(['status' => 'rejected', 'decided_by' => $request->user()->id, 'decided_at' => now()])->save();

        return back()->with('success', 'Request declined.');
    }

    public function revoke(Request $request, AccessGrant $grant)
    {
        abort_unless($grant->client_org_id === $request->user()->currentOrganizationId(), 404);
        $grant->forceFill(['revoked_at' => $grant->revoked_at ?? now(), 'revoked_by' => $request->user()->id])->save();
        AccessGrant::log($grant, $request->user()->id, null, 'revoked by client');

        return back()->with('success', __('Access for :name ended. It takes effect on their very next click.', ['name' => $grant->firm->name]));
    }

    public function rotateCode(Request $request)
    {
        Organization::findOrFail($request->user()->currentOrganizationId())->forceFill(['connect_code' => Str::upper(Str::random(12))])->save();

        return back()->with('success', 'New connection code created. The old one no longer works.');
    }
}
