<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InvoiceService;
use App\Services\Numbering;
use App\Services\SalesService;
use App\Support\Tenant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phase 8, second slice: profit and loss, balance sheet, ageing, printable invoices. */
class ReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Company::findOrFail(Tenant::id())->update(['settings' => ['vat' => ['rate' => '15', 'number' => '300111222333444']]]);
    }

    private function sale(): Invoice
    {
        $order = SalesOrder::create(['number' => Numbering::next('SO'), 'partner_id' => Partner::whereIn('type', ['customer', 'both'])->first()->id,
            'warehouse_id' => Warehouse::where('code', 'MAIN')->first()->id, 'order_date' => now()->toDateString(), 'status' => 'draft', 'total' => '200.00']);
        $order->lines()->create(['product_id' => Product::where('sku', 'MOU-001')->first()->id, 'quantity' => 2, 'unit_price' => '100.00', 'line_total' => '200.00']);
        $svc = app(SalesService::class);
        $svc->confirm($order);
        $svc->deliver($order);

        return $svc->invoice($order);
    }

    public function test_profit_and_loss_and_balance_sheet_agree_with_the_books(): void
    {
        $this->sale();
        $accountant = User::where('role', 'accountant')->firstOrFail();

        $this->actingAs($accountant)->get('/accounting/profit-loss')->assertOk()->assertSee('Sales Revenue')->assertSee('200.00')->assertSee('Cost of Goods Sold');
        $this->get('/accounting/balance-sheet')->assertOk()->assertSee('Total assets')->assertSee('VAT Payable')->assertDontSee('Out of balance');
    }

    public function test_vat_report_includes_documents_dated_on_the_boundary_days(): void
    {
        $this->sale();
        $today = now()->toDateString();
        $this->actingAs(User::where('role', 'accountant')->firstOrFail())->get("/accounting/vat?from={$today}&to={$today}")->assertOk()->assertSee('30.00');
    }

    public function test_ageing_buckets_by_days_past_due_and_respects_permissions(): void
    {
        $invoice = $this->sale();
        $invoice->update(['due_date' => now()->subDays(45)->toDateString()]);
        $accountant = User::where('role', 'accountant')->firstOrFail();

        $this->actingAs($accountant)->get('/accounting/ageing')->assertOk()->assertSeeInOrder(['31 to 60', '230.00']);
        $this->get('/accounting/ageing?type=vendor')->assertOk()->assertSee('Nothing is owed');

        $this->actingAs(User::where('role', 'sales')->firstOrFail())->get('/accounting/ageing?type=vendor')->assertForbidden();
        $this->actingAs(User::where('role', 'warehouse')->firstOrFail())->get('/accounting/ageing')->assertForbidden();
    }

    public function test_printed_invoice_is_in_english_and_arabic_whatever_language_the_viewer_uses(): void
    {
        $invoice = $this->sale();
        $this->actingAs(User::where('role', 'accountant')->firstOrFail());

        foreach ([null, 'ar'] as $locale) {
            $page = $locale ? $this->withUnencryptedCookie('locale', $locale) : $this;
            $page->get("/invoices/{$invoice->id}/print")->assertOk()->assertSee('Tax invoice / <bdi>فاتورة ضريبية</bdi>', false)->assertSee('Balance due / ')->assertSee('dir="ltr"', false);
        }
    }

    public function test_printed_invoice_has_seller_and_buyer_blocks_with_addresses_and_vat_numbers(): void
    {
        $invoice = $this->sale();
        $company = \App\Models\Company::findOrFail(\App\Support\Tenant::id());
        $company->update(['settings' => array_replace($company->settings ?? [], ['seller' => ['crn' => '1010123456', 'street' => 'King Fahd Road', 'building_number' => '1234', 'district' => 'Olaya', 'city' => 'Riyadh', 'postal_code' => '12211', 'additional_number' => '5678']])]);
        $invoice->partner->update(['vat_number' => '399999999900003', 'street' => 'Prince Sultan St', 'building_number' => '4321', 'city' => 'Jeddah', 'postal_code' => '23442']);

        $this->actingAs(User::where('role', 'accountant')->firstOrFail())->get("/invoices/{$invoice->id}/print")->assertOk()
            ->assertSeeInOrder(['Seller', '1234 King Fahd Road', 'Olaya', 'Riyadh 12211', 'Additional no. 5678', '300111222333444', '1010123456', 'Buyer', '4321 Prince Sultan St', 'Jeddah 23442', '399999999900003'])
            ->assertSee('Date of issue / <bdi>تاريخ الإصدار</bdi>', false);
    }

    public function test_bank_details_are_checked_and_printed_on_customer_invoices_only(): void
    {
        $invoice = $this->sale();
        $company = \App\Models\Company::findOrFail(\App\Support\Tenant::id());
        $admin = User::where('role', 'admin')->firstOrFail();

        $this->actingAs($admin)->put("/companies/{$company->id}/bank", ['iban' => 'SA03 8000 0000 6080 1016 7518'])->assertSessionHasErrors('iban');   // last digit wrong
        $this->assertArrayNotHasKey('bank', $company->fresh()->settings ?? []);

        $this->put("/companies/{$company->id}/bank", ['bank_name' => 'Al Rajhi Bank', 'account_name' => 'Demo Co', 'iban' => 'sa03 8000 0000 6080 1016 7519', 'payment_terms' => 'Net 30 days'])->assertSessionHasNoErrors();
        $this->assertSame('SA0380000000608010167519', $company->fresh()->settings['bank']['iban']);

        $this->actingAs(User::where('role', 'accountant')->firstOrFail())->get("/invoices/{$invoice->id}/print")->assertOk()
            ->assertSee('Payment details')->assertSee('Al Rajhi Bank')->assertSee('SA03 8000 0000 6080 1016 7519')->assertSee('Net 30 days');
        $this->get("/invoices/{$invoice->id}/pdf")->assertOk();
    }

    public function test_invoice_can_be_downloaded_as_a_pdf_by_those_who_can_see_it(): void
    {
        $invoice = $this->sale();

        $r = $this->actingAs(User::where('role', 'accountant')->firstOrFail())->get("/invoices/{$invoice->id}/pdf");
        $r->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $r->getContent());
        $this->assertStringContainsString('.pdf', $r->headers->get('Content-Disposition'));

        $this->actingAs(User::where('role', 'purchasing')->firstOrFail())->get("/invoices/{$invoice->id}/pdf")->assertForbidden();
    }

    public function test_printable_invoice_shows_lines_vat_and_company_vat_number(): void
    {
        $invoice = $this->sale();
        app(InvoiceService::class)->credit($invoice, '100.00', 'Damaged');
        $this->actingAs(User::where('role', 'accountant')->firstOrFail())->get("/invoices/{$invoice->id}/print")
            ->assertOk()->assertSee('Tax invoice')->assertSee('300111222333444')->assertSee('230.00')->assertSee('Damaged');

        $this->actingAs(User::where('role', 'purchasing')->firstOrFail())->get("/invoices/{$invoice->id}/print")->assertForbidden();
    }

    public function test_zatca_qr_payload_matches_the_published_example_and_decodes_back(): void
    {
        $payload = \App\Support\ZatcaQr::payload('Bobs Records', '310122393500003', '2022-04-25T15:30:00Z', '1000.00', '150.00');
        $this->assertSame('AQxCb2JzIFJlY29yZHMCDzMxMDEyMjM5MzUwMDAwMwMUMjAyMi0wNC0yNVQxNTozMDowMFoEBzEwMDAuMDAFBjE1MC4wMA==', $payload);

        // Arabic names are counted in bytes, not characters.
        $raw = base64_decode(\App\Support\ZatcaQr::payload('شركة', '300000000000003', '2026-01-01T00:00:00Z', '115.00', '15.00'));
        $this->assertSame(strlen('شركة'), ord($raw[1]));
        $this->assertSame('شركة', substr($raw, 2, ord($raw[1])));
    }

    public function test_customer_invoice_shows_a_qr_only_when_the_company_has_a_vat_number_and_never_on_bills(): void
    {
        $invoice = $this->sale();
        $accountant = User::where('role', 'accountant')->firstOrFail();

        $this->actingAs($accountant)->get("/invoices/{$invoice->id}/print")->assertOk()->assertSee('<svg', false);

        Company::findOrFail(Tenant::id())->update(['settings' => ['vat' => ['rate' => '15']]]);
        $this->get("/invoices/{$invoice->id}/print")->assertOk()->assertDontSee('<svg', false);
    }

    public function test_vat_number_must_look_like_a_saudi_one(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $company = Company::findOrFail(Tenant::id());
        $this->actingAs($admin)->put("/companies/{$company->id}/tax", ['vat_rate' => '15', 'vat_number' => '12345'])->assertSessionHasErrors('vat_number');
        $this->put("/companies/{$company->id}/tax", ['vat_rate' => '15', 'vat_number' => '300111222333003'])->assertSessionHasNoErrors();
    }

    public function test_dashboard_chart_shows_this_months_sales_only_to_those_who_may_see_invoices(): void
    {
        $this->sale(); // 200.00 before VAT, this month

        $this->actingAs(User::where('role', 'accountant')->firstOrFail())->get('/')->assertOk()
            ->assertSee('Sales and purchases', false)->assertSee('Sales, '.now()->format('M').': 200.00', false);
        $this->actingAs(User::where('role', 'warehouse')->firstOrFail())->get('/')->assertOk()->assertDontSee('Sales and purchases'); // no invoice access, no chart
        foreach (['sales', 'purchasing'] as $role) {   // each sees one series only: used to be a 500
            $this->actingAs(User::where('role', $role)->firstOrFail())->get('/')->assertOk();
        }
    }

    public function test_the_product_name_is_neutral_everywhere_people_see_it(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('Practice')->assertSee(config('erp.brand'));
    }

    public function test_the_chart_is_always_drawn_and_the_period_is_3_6_or_12_months(): void
    {
        $this->actingAs(User::where('role', 'accountant')->firstOrFail());

        $empty = $this->get('/')->assertOk()->assertSee('Sales and purchases')->assertSee('No invoices or bills in this period yet')->getContent(); // no data, still a chart
        $this->assertSame(6, substr_count($empty, '<title>Sales, '));
        $this->assertSame(12, substr_count($this->get('/?months=12')->getContent(), '<title>Sales, '));
        $this->assertSame(3, substr_count($this->get('/?months=3')->getContent(), '<title>Sales, '));
        $this->assertSame(6, substr_count($this->get('/?months=999')->getContent(), '<title>Sales, ')); // anything else falls back to 6
    }
}
