<?php

namespace App\Http\Controllers;

use App\Models\AccessGrant;
use App\Models\AccessRequest;
use App\Models\Organization;
use App\Support\Entitlements;
use Illuminate\Http\Request;

/** The firm's side: its client portfolio, asking a client for access, and stepping into one. */
class FirmClientController extends Controller
{
    private function firmId(Request $request): string
    {
        abort_unless(config('erp.use_memberships'), 404);
        $id = $request->user()->currentOrganizationId();
        abort_unless(Organization::whereKey($id)->value('type') === 'firm', 404);

        return $id;
    }

    public function index(Request $request)
    {
        $firm = $this->firmId($request);

        $grants = AccessGrant::where('firm_org_id', $firm)->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->whereHas('client', fn ($q) => $q->where('status', 'active')->when($request->q, fn ($w, $t) => $w->where('name', 'like', '%'.$t.'%')))
            ->with('client')->get()->filter(fn ($g) => $g->allows($request->user()))->sortBy('client.name');

        return view('firm.clients', [
            'grants'   => $grants,
            'allGrants' => $request->user()->can('user.manage') ? AccessGrant::where('firm_org_id', $firm)->whereNull('revoked_at')->with('client')->get()->sortBy('client.name') : collect(),
            'staff'    => \App\Models\User::whereHas('memberships', fn ($q) => $q->where('organization_id', $firm)->where('status', 'active'))->orderBy('name')->get(),
            'requests' => AccessRequest::where('firm_org_id', $firm)->where('status', 'pending')->with('client')->latest()->get(),
            'used'     => Entitlements::used($firm, 'firm.max_clients'),
            'limit'    => Entitlements::limit($firm, 'firm.max_clients'),
        ]);
    }

    public function request(Request $request)
    {
        $firm = $this->firmId($request);
        $data = $request->validate(['code' => 'required|string|max:32', 'message' => 'nullable|string|max:255']);

        if (! Entitlements::hasRoom($firm, 'firm.max_clients')) {
            return back()->withInput()->withErrors(['code' => Entitlements::limitMessage($firm, 'firm.max_clients')]);
        }

        // The same answer for a wrong code and for your own code, so codes cannot be probed.
        $client = Organization::where('connect_code', strtoupper(trim($data['code'])))->where('status', 'active')->first();
        if (! $client || $client->id === $firm) {
            return back()->withInput()->withErrors(['code' => 'No organisation uses that code.']);
        }

        AccessRequest::firstOrCreate(
            ['firm_org_id' => $firm, 'client_org_id' => $client->id, 'status' => 'pending'],
            ['message' => $data['message'] ?? null, 'requested_by' => $request->user()->id],
        );

        return back()->with('success', 'Request sent. The organisation\'s administrators will see it under Accountant access.');
    }

    public function open(Request $request, AccessGrant $grant)
    {
        $firm = $this->firmId($request);
        abort_unless($grant->firm_org_id === $firm && $grant->isUsable() && $grant->allows($request->user()), 404);

        $request->session()->put('grant_id', $grant->id);
        $request->session()->forget('company_id');
        AccessGrant::log($grant, $request->user()->id, null, 'opened');

        return redirect()->route('dashboard');
    }

    /** Which of the firm's people may open this client. Leaving all unticked means everyone with the right. */
    public function staff(Request $request, AccessGrant $grant)
    {
        abort_unless($grant->firm_org_id === $this->firmId($request), 404);
        $data = $request->validate(['users' => 'nullable|array', 'users.*' => ['string', \Illuminate\Validation\Rule::exists('memberships', 'user_id')->where('organization_id', $grant->firm_org_id)]]);
        $grant->update(['assigned_user_ids' => array_values($data['users'] ?? []) ?: null]);

        return back()->with('success', 'Saved.');
    }

    public function leave(Request $request)
    {
        $request->session()->forget(['grant_id', 'company_id']);

        return redirect()->route('clients.index');
    }
}
