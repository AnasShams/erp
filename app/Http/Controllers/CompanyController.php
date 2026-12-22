<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Organization;
use App\Models\User;
use App\Support\Entitlements;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    /** Companies of the admin's own organisation, with who may open each. */
    public function index(Request $request)
    {
        $organizationId = $request->user()->currentOrganizationId();

        return view('admin.companies', [
            'companies' => Company::where('organization_id', $organizationId)->with('users')->orderBy('name')->get(),
            'users'     => User::whereHas('memberships', fn ($q) => $q->where('organization_id', $organizationId))->orderBy('name')->get(),
        ]);
    }

    /** VAT registration of one company: the rate charged on new invoices and bills (0 = not charging VAT). */
    public function tax(Request $request, Company $company)
    {
        abort_unless($company->organization_id === $request->user()->currentOrganizationId(), 404);
        $data = $request->validate(['vat_rate' => 'required|numeric|between:0,100', 'vat_number' => ['nullable', 'regex:/^3\d{13}3$/']], ['vat_number.regex' => 'A Saudi VAT number has 15 digits, starting and ending with 3.']);

        $company->update(['settings' => array_replace($company->settings ?? [], ['vat' => ['rate' => $data['vat_rate'], 'number' => $data['vat_number'] ?? null]])]);

        return back()->with('success', __('VAT for :name saved. It applies to documents created from now on.', ['name' => $company->name]));
    }

    /** Seller details printed on every e-invoice (ZATCA rules BR-KSA-08, -09, -37, -66). */
    public function seller(Request $request, Company $company)
    {
        abort_unless($company->organization_id === $request->user()->currentOrganizationId(), 404);
        $data = $request->validate([
            'crn' => ['nullable', 'regex:/^\d{10}$/'], 'street' => 'nullable|string|max:255', 'building_number' => ['nullable', 'regex:/^\d{4}$/'],
            'district' => 'nullable|string|max:255', 'city' => 'nullable|string|max:255', 'postal_code' => ['nullable', 'regex:/^\d{5}$/'], 'additional_number' => ['nullable', 'regex:/^\d{4}$/'],
        ], ['crn.regex' => 'A commercial registration number has 10 digits.', 'additional_number.regex' => 'The additional number has 4 digits.', 'building_number.regex' => 'A Saudi building number has 4 digits.', 'postal_code.regex' => 'A Saudi postal code has 5 digits.']);

        $company->update(['settings' => array_replace($company->settings ?? [], ['seller' => $data])]);

        return back()->with('success', __('Seller details for :name saved.', ['name' => $company->name]));
    }

    /** Where customers pay and on what terms: printed on customer invoices. The IBAN is checked (country, length shape, mod-97), so a typo cannot reach an invoice. */
    public function bank(Request $request, Company $company)
    {
        abort_unless($company->organization_id === $request->user()->currentOrganizationId(), 404);
        $request->merge(['iban' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('iban')))]);
        $data = $request->validate([
            'bank_name' => 'nullable|string|max:100', 'account_name' => 'nullable|string|max:150', 'payment_terms' => 'nullable|string|max:300',
            'iban' => ['nullable', function ($attr, $v, $fail) {
                // Move the first four characters to the end, turn letters into numbers (A=10), and the whole number must leave 1 when divided by 97.
                $ok = preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $v) === 1;
                if ($ok) {
                    $n = '';
                    foreach (str_split(substr($v, 4).substr($v, 0, 4)) as $c) {
                        $n .= ctype_alpha($c) ? ord($c) - 55 : $c;
                    }
                    $rest = 0;
                    foreach (str_split($n, 7) as $chunk) {
                        $rest = (int) ($rest.$chunk) % 97;
                    }
                    $ok = $rest === 1;
                }
                $ok || $fail('This IBAN does not look right. Check it against your bank letter.');
            }],
        ]);

        $company->update(['settings' => array_replace($company->settings ?? [], ['bank' => $data])]);

        return back()->with('success', __('Bank details for :name saved.', ['name' => $company->name]));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255',
                Rule::unique('companies', 'name')->where('organization_id', $request->user()->currentOrganizationId())],
        ]);

        $orgId = $request->user()->currentOrganizationId();
        if (! Entitlements::hasRoom($orgId, 'max_companies')) {
            return back()->withInput()->withErrors(['name' => Entitlements::limitMessage($orgId, 'max_companies')]);
        }

        $company = Company::provision(Organization::findOrFail($orgId), $data['name']);
        $company->users()->attach($request->user()->id);

        return back()->with('success', __('Company :name created with a chart of accounts and a main warehouse.', ['name' => $company->name]));
    }

    public function access(Request $request, Company $company)
    {
        $admin = $request->user();
        abort_unless($company->organization_id === $admin->currentOrganizationId(), 404);

        $data = $request->validate([
            'users'   => 'array',
            'users.*' => [Rule::exists('memberships', 'user_id')->where('organization_id', $admin->currentOrganizationId())->where('status', 'active')],
        ]);

        // The admin doing the change always keeps access, so a company cannot be orphaned.
        $company->users()->sync(array_unique([...($data['users'] ?? []), $admin->id]));

        return back()->with('success', __('Access to :name saved.', ['name' => $company->name]));
    }

    public function switch(Request $request)
    {
        $data = $request->validate(['company_id' => 'required|string']);

        $grant = $request->user()->actingGrant;
        abort_unless($grant ? in_array($data['company_id'], $grant->company_ids, true) : $request->user()->companies()->whereKey($data['company_id'])->exists(), 403);
        $request->session()->put('company_id', $data['company_id']);

        return redirect()->route('dashboard');
    }
}
