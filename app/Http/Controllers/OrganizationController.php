<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class OrganizationController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(config('erp.use_memberships'), 404);

        return view('auth.organizations', [
            'memberships' => $request->user()->memberships()->where('status', 'active')->whereHas('organization', fn ($q) => $q->where('status', 'active'))->with('organization')->get()->sortBy('organization.name'),
        ]);
    }

    public function switch(Request $request)
    {
        abort_unless(config('erp.use_memberships'), 404);
        $data = $request->validate(['organization_id' => 'required|string']);

        abort_unless($request->user()->memberships()->where('status', 'active')->where('organization_id', $data['organization_id'])->whereHas('organization', fn ($q) => $q->where('status', 'active'))->exists(), 403);
        $request->session()->put('organization_id', $data['organization_id']);
        $request->session()->forget('company_id'); // a company of the old organisation means nothing here

        return redirect()->route('dashboard');
    }
}
