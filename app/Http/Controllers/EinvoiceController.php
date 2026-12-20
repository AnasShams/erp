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
        $ready = filled($company->settings['vat']['number'] ?? null) && collect(['crn', 'street', 'building_number', 'additional_number', 'city', 'district', 'postal_code'])->every(fn ($k) => filled($seller[$k] ?? null));

        return view('einvoice.show', ['company' => $company, 'unit' => EinvoiceUnit::first(), 'ready' => $ready]);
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
