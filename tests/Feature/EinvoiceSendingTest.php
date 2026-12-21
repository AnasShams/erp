<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\EinvoiceDocument;
use App\Models\EinvoiceUnit;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InvoiceService;
use App\Services\Numbering;
use App\Services\SalesService;
use App\Services\Zatca\Einvoicing;
use App\Support\Tenant;
use Database\Seeders\DatabaseSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** ZATCA Phase 2, step 5: queueing, signing in order, sending, retrying, locking. ZATCA's answers are faked. */
class EinvoiceSendingTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://gw-fatoora.zatca.gov.sa/e-invoicing/developer-portal';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Company::findOrFail(Tenant::id())->update(['settings' => ['vat' => ['rate' => '15', 'number' => '399999999900003'],
            'seller' => ['crn' => '1010010000', 'street' => 'Prince Sultan', 'building_number' => '2322', 'additional_number' => '6514', 'district' => 'Al-Murabba', 'city' => 'Riyadh', 'postal_code' => '23333']]]);
        $this->activate();
    }

    private function activate(): void
    {
        $this->register(new EinvoiceUnit, 'sandbox');
    }

    private function register(EinvoiceUnit $unit, string $environment): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp256k1']);
        openssl_x509_export(openssl_csr_sign(openssl_csr_new(['commonName' => 'Test CA'], $key, ['digest_alg' => 'sha256']), null, $key, 30, ['digest_alg' => 'sha256']), $pem);
        openssl_pkey_export($key, $keyPem);
        $unit->forceFill(['environment' => $environment, 'common_name' => 'T', 'serial' => '1-A|2-B|3-C', 'private_key' => $keyPem, 'status' => 'active',
            'production_certificate' => base64_encode(preg_replace('#-----.*?-----|\s#', '', $pem)), 'production_secret' => 's'])->save();
    }

    private function business(): Partner
    {
        $p = Partner::where('type', 'customer')->firstOrFail();
        $p->update(['is_business' => true, 'vat_number' => '399999999800003', 'street' => 'King Fahd Rd', 'building_number' => '1234', 'additional_number' => '5678',
            'district' => 'Olaya', 'region' => 'Riyadh Region', 'city' => 'Riyadh', 'postal_code' => '12214', 'country' => 'SA']);

        return $p;
    }

    private function invoice(Partner $partner): Invoice
    {
        $order = SalesOrder::create(['number' => Numbering::next('SO'), 'partner_id' => $partner->id, 'warehouse_id' => Warehouse::where('code', 'MAIN')->first()->id,
            'order_date' => now()->toDateString(), 'status' => 'delivered', 'total' => '100.00']);
        $order->lines()->create(['product_id' => \App\Models\Product::where('sku', 'MOU-001')->first()->id, 'quantity' => 1, 'unit_price' => 100, 'unit_cost' => 0, 'line_total' => 100]);

        return app(SalesService::class)->invoice($order);
    }

    private function cleared(): array
    {
        return ['validationResults' => ['status' => 'PASS', 'infoMessages' => [], 'warningMessages' => [], 'errorMessages' => []], 'clearanceStatus' => 'CLEARED', 'clearedInvoice' => base64_encode('<Invoice>stamped</Invoice>')];
    }

    private function reported(): array
    {
        return ['validationResults' => ['status' => 'PASS', 'infoMessages' => [], 'warningMessages' => [], 'errorMessages' => []], 'reportingStatus' => 'REPORTED'];
    }

    public function test_a_business_invoice_is_signed_sent_for_clearance_and_stored_as_cleared(): void
    {
        Http::fake([self::API.'/invoices/clearance/single' => Http::response($this->cleared())]);
        $invoice = $this->invoice($this->business());
        $this->assertSame('pending', $invoice->einvoice->status);

        app(Einvoicing::class)->process();

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/invoices/clearance/single') && $r->header('Clearance-Status') === ['1']
            && $r['uuid'] === $invoice->einvoice->uuid && strlen($r['invoiceHash']) === 44);
        $e = $invoice->einvoice->fresh();
        $this->assertSame('cleared', $e->status);
        $this->assertSame(1, (int) $e->icv);
        $this->assertSame('<Invoice>stamped</Invoice>', $e->cleared_xml);
        $this->assertSame($e->invoice_hash, EinvoiceUnit::first()->last_hash);
    }

    public function test_simplified_invoices_are_reported_and_the_chain_follows_sending_order(): void
    {
        Http::fake([self::API.'/invoices/clearance/single' => Http::response($this->cleared()), self::API.'/invoices/reporting/single' => Http::response($this->reported())]);
        $a = $this->invoice($this->business());
        $b = $this->invoice(Partner::where('type', 'customer')->where('is_business', false)->firstOrFail());
        $note = app(InvoiceService::class)->credit($a, '40.00', 'Returned');

        app(Einvoicing::class)->process();

        $this->assertSame('cleared', $a->einvoice->fresh()->status);
        $this->assertSame('reported', $b->einvoice->fresh()->status);
        $this->assertSame('cleared', $note->einvoice->fresh()->status);                          // a credit note follows its invoice's type
        $this->assertStringContainsString('<cbc:InvoiceTypeCode name="0100000">381<', $note->einvoice->fresh()->xml);
        $this->assertSame([1, 2, 3], EinvoiceDocument::orderBy('icv')->pluck('icv')->map(fn ($i) => (int) $i)->all());
        $this->assertStringContainsString($a->einvoice->fresh()->invoice_hash, $b->einvoice->fresh()->xml);   // previous invoice hash of the second is the first's hash
        $this->assertStringContainsString($b->einvoice->fresh()->invoice_hash, $note->einvoice->fresh()->xml);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/invoices/reporting/single') && ! $r->hasHeader('Clearance-Status'));
    }

    public function test_when_zatca_cannot_be_reached_the_document_waits_and_keeps_its_number(): void
    {
        $down = true;
        Http::fake(function () use (&$down) {
            return $down ? throw new ConnectionException('down') : Http::response($this->cleared());
        });
        $invoice = $this->invoice($this->business());
        app(Einvoicing::class)->process();

        $e = $invoice->einvoice->fresh();
        $this->assertSame('pending', $e->status);
        $this->assertSame(1, $e->attempts);
        $hash = $e->invoice_hash;

        $down = false;
        app(Einvoicing::class)->process();

        $e = $e->fresh();
        $this->assertSame('cleared', $e->status);
        $this->assertSame($hash, $e->invoice_hash);          // the same signed document was sent, not a new one
        $this->assertSame(1, EinvoiceUnit::first()->last_icv);
    }

    public function test_a_rejected_document_shows_zatcas_reason_and_can_be_sent_again_under_a_new_number(): void
    {
        Http::fake([self::API.'/invoices/clearance/single' => Http::sequence()
            ->push(['validationResults' => ['status' => 'ERROR', 'errorMessages' => [['code' => 'BR-KSA-XX', 'message' => 'bad']]], 'clearanceStatus' => 'NOT_CLEARED'], 400)
            ->push($this->cleared())]);
        $invoice = $this->invoice($this->business());
        app(Einvoicing::class)->process();

        $e = $invoice->einvoice->fresh();
        $this->assertSame('rejected', $e->status);
        $this->assertStringContainsString('BR-KSA-XX', $e->response['messages'][0]);

        $oldUuid = $e->uuid;
        app(Einvoicing::class)->retry($e);
        app(Einvoicing::class)->process();

        $e = $e->fresh();
        $this->assertSame('cleared', $e->status);
        $this->assertNotSame($oldUuid, $e->uuid);
        $this->assertSame(2, (int) $e->icv);
    }

    public function test_a_document_that_cannot_be_built_is_blocked_without_using_a_number_and_goes_out_once_fixed(): void
    {
        Http::fake([self::API.'/invoices/clearance/single' => Http::response($this->cleared())]);
        $partner = $this->business();
        $partner->update(['street' => null]);
        $invoice = $this->invoice($partner);

        app(Einvoicing::class)->process();

        $e = $invoice->einvoice->fresh();
        $this->assertSame('blocked', $e->status);
        $this->assertStringContainsString('street', $e->response['messages'][0]);
        $this->assertSame(0, EinvoiceUnit::first()->last_icv);
        Http::assertNothingSent();

        $partner->update(['street' => 'King Fahd Rd']);
        app(Einvoicing::class)->retry($e);
        app(Einvoicing::class)->process();

        $this->assertSame('cleared', $e->fresh()->status);
    }

    public function test_a_vat_rate_zatca_does_not_accept_blocks_the_document(): void
    {
        Company::findOrFail(Tenant::id())->update(['settings' => array_replace_recursive(Company::findOrFail(Tenant::id())->settings, ['vat' => ['rate' => '10']])]);
        Http::fake();
        $invoice = $this->invoice($this->business());

        app(Einvoicing::class)->process();

        $this->assertSame('blocked', $invoice->einvoice->fresh()->status);
        $this->assertStringContainsString('5% or 15%', $invoice->einvoice->fresh()->response['messages'][0]);
    }

    public function test_a_signed_invoice_cannot_be_voided_but_an_unsent_blocked_one_can(): void
    {
        Http::fake([self::API.'/invoices/clearance/single' => Http::response($this->cleared())]);
        $signed = $this->invoice($this->business());
        app(Einvoicing::class)->process();

        try {
            app(InvoiceService::class)->void($signed->fresh());
            $this->fail('A cleared invoice must not be voided.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('credit note', $e->getMessage());
        }

        $partner = Partner::where('type', 'customer')->where('is_business', false)->firstOrFail();
        $partner->update(['is_business' => true]);     // business without details: blocked
        $blocked = $this->invoice($partner);
        app(Einvoicing::class)->process();
        $this->assertSame('blocked', $blocked->einvoice->fresh()->status);

        app(InvoiceService::class)->void($blocked->fresh());

        $this->assertSame('cancelled', $blocked->fresh()->status);
        $this->assertNull($blocked->fresh()->einvoice);
    }

    public function test_nothing_is_queued_for_a_company_that_is_not_registered(): void
    {
        EinvoiceUnit::query()->update(['status' => 'compliance']);

        $invoice = $this->invoice($this->business());

        $this->assertNull($invoice->einvoice);
        $this->assertSame(0, EinvoiceDocument::count());
    }

    public function test_invoice_page_shows_the_status_and_print_warns_until_a_standard_invoice_is_cleared(): void
    {
        $down = true;
        Http::fake(function () use (&$down) {
            return $down ? throw new ConnectionException('down') : Http::response($this->cleared());
        });
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        $invoice = $this->invoice($this->business());

        $this->get("/invoices/{$invoice->id}")->assertOk()->assertSee('ZATCA e-invoice')->assertSee('pending');
        $this->get("/invoices/{$invoice->id}/print")->assertSee('Not accepted by ZATCA yet');

        $down = false;
        app(Einvoicing::class)->process();

        $this->get("/invoices/{$invoice->id}/print")->assertDontSee('Not accepted by ZATCA yet');
    }

    public function test_the_send_command_processes_every_registered_company(): void
    {
        Http::fake([self::API.'/invoices/clearance/single' => Http::response($this->cleared())]);
        $invoice = $this->invoice($this->business());

        $this->artisan('einvoice:send-pending')->assertSuccessful();

        $this->assertSame('cleared', $invoice->einvoice->fresh()->status);
    }

    public function test_the_dashboard_warns_about_documents_waiting_too_long(): void
    {
        Http::fake(fn () => throw new ConnectionException('down'));
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        $invoice = $this->invoice($this->business());
        $invoice->einvoice->update(['issued_at' => now()->subHours(21)]);

        $this->get(route('dashboard'))->assertSee('not yet accepted by ZATCA')->assertSee('have waited more than 20 hours');
    }

    public function test_renewing_replaces_the_certificate_and_keeps_the_chain(): void
    {
        $unit = EinvoiceUnit::first();
        $unit->update(['last_icv' => 7, 'last_hash' => 'abc']);
        Http::fake([self::API.'/production/csids' => Http::response(['binarySecurityToken' => 'NEWTOKEN', 'secret' => 'newsecret', 'requestID' => 5])]);

        app(\App\Services\Zatca\Onboarding::class)->renew($unit, '654321', 'Trading');

        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && $r->header('OTP') === ['654321'] && ! empty($r['csr']));
        $unit = $unit->fresh();
        $this->assertSame('NEWTOKEN', $unit->production_certificate);
        $this->assertSame('active', $unit->status);
        $this->assertSame(7, $unit->last_icv);
    }

    public function test_a_refused_renewal_changes_nothing(): void
    {
        $before = EinvoiceUnit::first()->production_certificate;
        Http::fake([self::API.'/production/csids' => Http::response(['errors' => [['code' => 'Invalid-OTP', 'message' => 'The provided OTP is invalid']]], 400)]);

        try {
            app(\App\Services\Zatca\Onboarding::class)->renew(EinvoiceUnit::first(), '654321', 'Trading');
            $this->fail('Should have been refused.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Invalid-OTP', $e->getMessage());
        }
        $this->assertSame($before, EinvoiceUnit::first()->production_certificate);
    }

    public function test_moving_to_the_next_environment_restarts_the_chain_and_keeps_old_documents_apart(): void
    {
        Http::fake([self::API.'/invoices/clearance/single' => Http::response($this->cleared())]);
        $old = $this->invoice($this->business());
        app(Einvoicing::class)->process();
        $this->assertSame(1, (int) $old->einvoice->fresh()->icv);

        app(\App\Services\Zatca\Onboarding::class)->restart(EinvoiceUnit::first());
        $unit = EinvoiceUnit::first();
        $this->assertSame('new', $unit->status);
        $this->assertSame(0, $unit->last_icv);
        $this->assertNull($unit->private_key);

        $this->register($unit, 'simulation');                      // registered again, this time in simulation
        Http::fake(['https://gw-fatoora.zatca.gov.sa/e-invoicing/simulation/invoices/clearance/single' => Http::response($this->cleared())]);
        $new = $this->invoice($this->business());
        app(Einvoicing::class)->process();

        $this->assertSame('simulation', $new->einvoice->fresh()->environment);
        $this->assertSame(1, (int) $new->einvoice->fresh()->icv);   // same number as the sandbox document, different environment
        $this->assertSame('cleared', $new->einvoice->fresh()->status);
    }

    public function test_registering_again_in_the_same_environment_does_not_clash_with_the_old_counter(): void
    {
        Http::fake([self::API.'/invoices/clearance/single' => Http::response($this->cleared())]);
        $old = $this->invoice($this->business());
        app(Einvoicing::class)->process();

        app(\App\Services\Zatca\Onboarding::class)->restart(EinvoiceUnit::first());
        Http::fake([self::API.'/compliance' => Http::response(['binarySecurityToken' => base64_encode('x'), 'secret' => 's', 'requestID' => 9])]);
        app(\App\Services\Zatca\Onboarding::class)->begin('sandbox', '654321', 'Trading');
        $this->register(EinvoiceUnit::first(), 'sandbox');

        Http::fake([self::API.'/invoices/clearance/single' => Http::response($this->cleared())]);
        $new = $this->invoice($this->business());
        app(Einvoicing::class)->process();

        $this->assertSame('cleared', $new->einvoice->fresh()->status);
        $this->assertSame(1, (int) $new->einvoice->fresh()->icv);
        $this->assertSame(1, (int) $old->einvoice->fresh()->icv);
        $this->assertNotSame($old->einvoice->fresh()->environment, $new->einvoice->fresh()->environment);
    }

    public function test_starting_over_is_refused_in_production_and_while_documents_wait(): void
    {
        $down = true;
        Http::fake(fn () => $down ? throw new ConnectionException('down') : Http::response($this->cleared()));
        $this->invoice($this->business());
        app(Einvoicing::class)->process();                          // stays pending

        try {
            app(\App\Services\Zatca\Onboarding::class)->restart(EinvoiceUnit::first());
            $this->fail('Waiting documents must block a restart.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('still waiting', $e->getMessage());
        }

        EinvoiceUnit::first()->update(['environment' => 'production']);
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('never reset');
        app(\App\Services\Zatca\Onboarding::class)->restart(EinvoiceUnit::first());
    }

    public function test_the_certificate_expiry_is_read_and_the_go_live_check_says_what_is_left(): void
    {
        $this->assertNotNull(\App\Services\Zatca\Onboarding::expiry(EinvoiceUnit::first()->production_certificate));
        $this->assertNull(\App\Services\Zatca\Onboarding::expiry('not a certificate'));

        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        $this->get(route('einvoice.show'))->assertOk()->assertSee('Go-live check')->assertSee('Registered in production')
            ->assertSee('Invoices sent here are tests')->assertSee('Renew the certificate')->assertSee('Register in the next environment');
    }
}
