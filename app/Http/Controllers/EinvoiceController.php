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
use Illuminate\Support\Facades\Cache;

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

        $unit = EinvoiceUnit::first();
        $docs = EinvoiceDocument::where('environment', $unit?->environment ?? 'sandbox');
        $attention = (clone $docs)->whereNotIn('status', ['cleared', 'reported'])->with('subject')->orderBy('created_at')->get();
        $sent = (clone $docs)->whereIn('status', ['cleared', 'reported'])->count();
        $expires = Onboarding::expiry($unit?->production_certificate);

        return view('einvoice.show', ['company' => $company, 'unit' => $unit, 'missing' => $missing, 'attention' => $attention, 'sent' => $sent, 'expires' => $expires,
            'checks' => $unit?->status === 'active' ? $this->goLive($unit, $company, $missing, $attention, $sent, $expires) : []]);
    }

    /** @return array<int,array{0:string,1:bool,2:string}> label, passed, what to do when it did not */
    private function goLive(EinvoiceUnit $unit, Company $company, array $missing, $attention, int $sent, $expires): array
    {
        $ran = Cache::get('einvoice.last_run');

        return [
            ['Company VAT number and seller details are complete', ! $missing, 'Fill in: '.implode(', ', $missing).'.'],
            ['VAT rate is 5% or 15%', in_array((string) ($company->settings['vat']['rate'] ?? ''), ['5', '15', '5.00', '15.00'], true), 'ZATCA accepts only these two standard rates. Change it under Companies.'],
            ['Registered in production', $unit->environment === 'production', 'This company is registered in '.$unit->environment.'. Invoices sent here are tests and have no legal effect. Move on with "Register in the next environment" below, then use a real Fatoora one-time password for production.'],
            ['Certificate valid for at least 30 more days', $expires && $expires->gt(now()->addDays(30)), $expires ? 'It expires on '.$expires->format('j M Y').'. Renew it below.' : 'The expiry date could not be read.'],
            ['No document waiting, blocked or rejected', $attention->isEmpty(), 'Open the list below and send the documents again or fix their data.'],
            ['At least one document accepted by ZATCA in this environment', $sent > 0, 'Issue a test invoice and check it shows Cleared or Reported.'],
            ['Waiting documents are sent automatically every few minutes', $ran && now()->timestamp - $ran < 900, 'The sending job has not run in the last 15 minutes. It runs on its own where the host starts the scheduler (php artisan schedule:work, or a cron job every minute running php artisan schedule:run).'],
        ];
    }

    public function renew(Request $request, Onboarding $onboarding)
    {
        $data = $request->validate(['otp' => ['required', 'regex:/^\d{6}$/'], 'industry' => 'required|string|max:100'], ['otp.regex' => 'The one-time password has 6 digits.']);

        return $this->run(fn () => $onboarding->renew(EinvoiceUnit::firstOrFail(), $data['otp'], $data['industry']), 'Certificate renewed. Sending carries on with the new one.');
    }

    public function restart(Onboarding $onboarding)
    {
        return $this->run(fn () => $onboarding->restart(EinvoiceUnit::firstOrFail()), 'Registration cleared. Choose the next environment below and get a new compliance certificate.');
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
            return back()->withErrors(['einvoice' => __($e->getMessage())]);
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
            return back()->withErrors(['einvoice' => __($e->getMessage())]);
        }

        return back()->with('success', $done);
    }
}
