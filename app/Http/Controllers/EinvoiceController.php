<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\EinvoiceUnit;
use App\Services\Zatca\Onboarding;
use App\Support\Tenant;
use DomainException;
use Illuminate\Http\Request;

/** Settings screen for ZATCA registration. The one-time password is never stored or sent back to the page. */
class EinvoiceController extends Controller
{
    public function show()
    {
        $company = Company::findOrFail(Tenant::id());
        $seller = $company->settings['seller'] ?? [];
        $missing = [];
        if (blank($company->settings['vat']['number'] ?? null)) {
            $missing[] = 'VAT number';
        }
        foreach (['crn' => 'commercial registration number', 'street' => 'street', 'building_number' => 'building number', 'additional_number' => 'additional number', 'city' => 'city', 'district' => 'district', 'postal_code' => 'postal code'] as $k => $label) {
            if (blank($seller[$k] ?? null)) {
                $missing[] = $label;
            }
        }

        return view('einvoice.show', ['company' => $company, 'unit' => EinvoiceUnit::first(), 'missing' => $missing]);
    }

    public function begin(Request $request, Onboarding $onboarding)
    {
        $data = $request->validate(['environment' => 'required|in:sandbox,simulation,production', 'otp' => ['required', 'regex:/^\d{6}$/'], 'industry' => 'required|string|max:100'],
            ['otp.regex' => 'The one-time password has 6 digits.']);

        return $this->run(fn () => $onboarding->begin($data['environment'], $data['otp'], $data['industry']), 'Compliance certificate received from ZATCA.');
    }

    public function check(Onboarding $onboarding)
    {
        try {
            $results = $onboarding->check(EinvoiceUnit::firstOrFail());
        } catch (DomainException $e) {
            return back()->withErrors(['einvoice' => $e->getMessage()]);
        }

        return back()->with('results', $results);
    }

    public function complete(Onboarding $onboarding)
    {
        return $this->run(fn () => $onboarding->complete(EinvoiceUnit::firstOrFail()), 'Production certificate received. This company can now send e-invoices.');
    }

    private function run(callable $action, string $done)
    {
        try {
            $action();
        } catch (DomainException $e) {
            return back()->withErrors(['einvoice' => $e->getMessage()]);
        }

        return back()->with('success', $done);
    }
}
