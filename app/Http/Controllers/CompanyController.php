<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    /** Companies of the admin's own organisation, with who may open each. */
    public function index(Request $request)
    {
        $organizationId = $request->user()->organization_id;

        return view('admin.companies', [
            'companies' => Company::where('organization_id', $organizationId)->with('users')->orderBy('name')->get(),
            'users'     => User::where('organization_id', $organizationId)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255',
                Rule::unique('companies', 'name')->where('organization_id', $request->user()->organization_id)],
        ]);

        $company = Company::provision($request->user()->organization, $data['name']);
        $company->users()->attach($request->user()->id);

        return back()->with('success', "Company {$company->name} created with a chart of accounts and a main warehouse.");
    }

    public function access(Request $request, Company $company)
    {
        $admin = $request->user();
        abort_unless($company->organization_id === $admin->organization_id, 404);

        $data = $request->validate([
            'users'   => 'array',
            'users.*' => [Rule::exists('users', 'id')->where('organization_id', $admin->organization_id)],
        ]);

        // The admin doing the change always keeps access, so a company cannot be orphaned.
        $company->users()->sync(array_unique([...($data['users'] ?? []), $admin->id]));

        return back()->with('success', "Access to {$company->name} saved.");
    }

    public function switch(Request $request)
    {
        $data = $request->validate(['company_id' => 'required|string']);

        abort_unless($request->user()->companies()->whereKey($data['company_id'])->exists(), 403);
        $request->session()->put('company_id', $data['company_id']);

        return redirect()->route('dashboard');
    }
}
