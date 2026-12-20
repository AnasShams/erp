<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\EinvoiceUnit;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Tenant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** ZATCA Phase 2, step 4: registration with the (faked) ZATCA sandbox. The real sandbox needs a one-time password from the portal. */
class EinvoiceOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://gw-fatoora.zatca.gov.sa/e-invoicing/developer-portal';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Company::findOrFail(Tenant::id())->update(['settings' => ['vat' => ['rate' => '15', 'number' => '399999999900003'],
            'seller' => ['crn' => '1010010000', 'street' => 'Prince Sultan', 'building_number' => '2322', 'additional_number' => '6514', 'district' => 'Al-Murabba', 'city' => 'Riyadh', 'postal_code' => '23333']]]);
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
    }

    /** A throwaway key and self-signed certificate, shaped like ZATCA's answer (token = base64 of the base64 certificate). */
    private function csidResponse(?string &$keyPem = null): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp256k1']);
        openssl_x509_export(openssl_csr_sign(openssl_csr_new(['commonName' => 'Test CA'], $key, ['digest_alg' => 'sha256']), null, $key, 30, ['digest_alg' => 'sha256']), $pem);
        openssl_pkey_export($key, $keyPem);

        return ['requestID' => 1234567890123, 'dispositionMessage' => 'ISSUED', 'binarySecurityToken' => base64_encode(preg_replace('#-----.*?-----|\s#', '', $pem)), 'secret' => 'sandbox-secret'];
    }

    private function begin(): void
    {
        $this->post('/einvoice/begin', ['environment' => 'sandbox', 'otp' => '654321', 'industry' => 'Trading'])->assertSessionHasNoErrors();
    }

    public function test_compliance_certificate_is_stored_encrypted_and_the_otp_is_not(): void
    {
        Http::fake([self::API.'/compliance' => Http::response($this->csidResponse())]);
        $this->begin();

        Http::assertSent(function (Request $r) {
            $csr = base64_decode($r['csr']);

            return $r->url() === self::API.'/compliance' && $r->header('OTP') === ['654321'] && $r->header('Accept-Version') === ['V2']
                && str_starts_with($csr, '-----BEGIN CERTIFICATE REQUEST-----');
        });
        $unit = EinvoiceUnit::firstOrFail();
        $this->assertSame('compliance', $unit->status);
        $this->assertSame('1234567890123', $unit->compliance_request_id);
        $this->assertSame('sandbox-secret', $unit->compliance_secret);
        $this->assertStringNotContainsString('sandbox-secret', DB::table('einvoice_units')->value('compliance_secret'));
        $this->assertStringNotContainsString('654321', json_encode(DB::table('einvoice_units')->first()));
    }

    public function test_a_refused_request_leaves_nothing_behind_and_says_why(): void
    {
        Http::fake([self::API.'/compliance' => Http::response(['message' => 'Invalid OTP'], 400)]);

        $this->post('/einvoice/begin', ['environment' => 'sandbox', 'otp' => '654321', 'industry' => 'Trading'])
            ->assertSessionHasErrors('einvoice');
        $this->assertStringContainsString('Invalid OTP', session('errors')->first('einvoice'));
        $this->assertSame(0, EinvoiceUnit::count());
    }

    public function test_otp_must_be_six_digits_and_the_company_needs_a_vat_number(): void
    {
        $this->post('/einvoice/begin', ['environment' => 'sandbox', 'otp' => '12', 'industry' => 'Trading'])->assertSessionHasErrors('otp');

        Company::findOrFail(Tenant::id())->update(['settings' => []]);
        Http::fake();
        $this->post('/einvoice/begin', ['environment' => 'sandbox', 'otp' => '654321', 'industry' => 'Trading'])->assertSessionHasErrors('einvoice');
        Http::assertNothingSent();
    }

    public function test_compliance_check_sends_four_signed_samples_and_leaves_the_books_untouched(): void
    {
        Http::fake([self::API.'/compliance' => Http::response($this->csidResponse()), self::API.'/compliance/invoices' => Http::response(
            ['validationResults' => ['status' => 'PASS', 'infoMessages' => [['code' => 'XSD_ZATCA_VALID', 'message' => 'ok']], 'warningMessages' => [], 'errorMessages' => []], 'reportingStatus' => 'REPORTED'])]);
        $this->begin();
        Company::findOrFail(Tenant::id())->update(['settings' => array_replace_recursive(Company::findOrFail(Tenant::id())->settings, ['vat' => ['rate' => '10']])]);   // not a rate ZATCA accepts
        $invoices = Invoice::count();

        $this->post('/einvoice/check')->assertSessionHas('results');
        $results = session('results');

        $this->assertCount(4, $results);
        $this->assertSame('PASS', $results[0]['status']);
        Http::assertSentCount(5);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/compliance/invoices') && $r->hasHeader('Authorization')
            && strlen($r['invoiceHash']) === 44 && str_contains(base64_decode($r['invoice']), '<ds:SignatureValue>'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/compliance/invoices') && str_contains(base64_decode($r['invoice']), '<cbc:Percent>15.00</cbc:Percent>'));
        $this->assertSame('10', Company::findOrFail(Tenant::id())->settings['vat']['rate']);   // the company's own rate is untouched
        $this->assertSame($invoices, Invoice::count());
        $this->assertSame(0, \App\Models\Partner::where('name', 'like', 'Sample%')->count());
    }

    public function test_production_certificate_makes_the_unit_active(): void
    {
        Http::fake([self::API.'/compliance' => Http::response($this->csidResponse()), self::API.'/production/csids' => Http::response($this->csidResponse())]);
        $this->begin();

        $this->post('/einvoice/complete')->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/production/csids') && $r['compliance_request_id'] === '1234567890123');
        $this->assertSame('active', EinvoiceUnit::firstOrFail()->status);
        $this->assertNotNull(EinvoiceUnit::firstOrFail()->production_certificate);
    }

    public function test_the_screen_opens_and_shows_progress(): void
    {
        $this->get('/einvoice')->assertOk()->assertSee('Step 1')->assertDontSee('Still missing');
    }

    public function test_the_screen_names_what_is_missing(): void
    {
        Company::findOrFail(Tenant::id())->update(['settings' => ['vat' => ['rate' => '15', 'number' => null], 'seller' => ['crn' => '1010010000', 'street' => 'Prince Sultan']]]);

        $this->get('/einvoice')->assertSee('Still missing')->assertSee('VAT number, building number, additional number, city, district, postal code');
    }
}
