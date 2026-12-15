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

    public function test_printable_invoice_shows_lines_vat_and_company_vat_number(): void
    {
        $invoice = $this->sale();
        app(InvoiceService::class)->credit($invoice, '100.00', 'Damaged');
        $this->actingAs(User::where('role', 'accountant')->firstOrFail())->get("/invoices/{$invoice->id}/print")
            ->assertOk()->assertSee('Tax invoice')->assertSee('300111222333444')->assertSee('230.00')->assertSee('Damaged');

        $this->actingAs(User::where('role', 'purchasing')->firstOrFail())->get("/invoices/{$invoice->id}/print")->assertForbidden();
    }
}
