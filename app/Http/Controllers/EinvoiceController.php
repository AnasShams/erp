<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\EinvoiceDocument;
use App\Models\EinvoiceUnit;
use App\Services\Zatca\Einvoicing;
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

        return view('einvoice.show', ['company' => $company, 'unit' => EinvoiceUnit::first(), 'missing' => $missing,
            'attention' => EinvoiceDocument::whereNotIn('status', ['cleared', 'reported'])->with('subject')->orderBy('created_at')->get(),
            'sent' => EinvoiceDocument::whereIn('status', ['cleared', 'reported'])->count()]);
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

    /** Sends everything waiting, now. */
    public function send(Einvoicing $einvoicing)
    {
        return $this->run(fn () => $einvoicing->process(), 'Waiting documents were sent to ZATCA. See the list below for what is still open.');
    }

    public function retry(EinvoiceDocument $document, Einvoicing $einvoicing)
    {
        return $this->run(fn () => $einvoicing->retry($document), 'Queued again. It will be sent in a moment.');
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
