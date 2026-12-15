<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use App\Services\AccountingService;
use App\Services\InvoiceService;
use App\Services\Numbering;
use App\Services\PurchaseService;
use App\Services\SalesService;
use App\Support\Tenant;
use Database\Seeders\DatabaseSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phase 8, first slice: VAT on invoices and bills, credit notes, the VAT report. */
class VatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function setVat(string $rate): void
    {
        $company = Company::findOrFail(Tenant::id());
        $company->update(['settings' => ['vat' => ['rate' => $rate]]]);
    }

    private function net(string $code): string
    {
        $row = app(AccountingService::class)->trialBalance()->firstWhere('code', $code);

        return bcsub((string) $row->debit, (string) $row->credit, 2);
    }

    private function invoicedSale(string $net = '200.00'): Invoice
    {
        $product = Product::where('sku', 'MOU-001')->firstOrFail();
        $order = SalesOrder::create(['number' => Numbering::next('SO'), 'partner_id' => Partner::whereIn('type', ['customer', 'both'])->first()->id,
            'warehouse_id' => Warehouse::where('code', 'MAIN')->first()->id, 'order_date' => now()->toDateString(), 'status' => 'draft', 'total' => $net]);
        $order->lines()->create(['product_id' => $product->id, 'quantity' => 2, 'unit_price' => '100.00', 'line_total' => $net]);
        $svc = app(SalesService::class);
        $svc->confirm($order);
        $svc->deliver($order);

        return $svc->invoice($order);
    }

    private function bill(string $net = '100.00'): Invoice
    {
        $product = Product::where('sku', 'MOU-001')->firstOrFail();
        $order = PurchaseOrder::create(['number' => Numbering::next('PO'), 'partner_id' => Partner::whereIn('type', ['supplier', 'both'])->first()->id,
            'warehouse_id' => Warehouse::where('code', 'MAIN')->first()->id, 'order_date' => now()->toDateString(), 'status' => 'draft', 'total' => $net]);
        $order->lines()->create(['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => '10.00', 'line_total' => $net]);
        $svc = app(PurchaseService::class);
        $svc->confirm($order);
        $svc->receive($order);

        return $svc->bill($order);
    }

    public function test_no_vat_rate_means_nothing_changes(): void
    {
        $invoice = $this->invoicedSale();
        $this->assertSame('0.00', $invoice->tax);
        $this->assertSame('200.00', $invoice->total);
        $this->assertSame('0.00', $this->net('2100'));
    }

    public function test_sale_and_bill_post_vat_to_their_own_accounts(): void
    {
        $this->setVat('15');
        $invoice = $this->invoicedSale('200.00');
        $this->assertSame(['200.00', '30.00', '230.00', '15.00'], [$invoice->subtotal, $invoice->tax, $invoice->total, $invoice->tax_rate]);
        $this->assertSame('-30.00', $this->net('2100'));      // owed to the tax authority

        $bill = $this->bill('100.00');
        $this->assertSame('15.00', $bill->tax);
        $this->assertSame('15.00', $this->net('1300'));       // reclaimable
        $this->assertSame('-115.00', $this->net('2000'));     // payable includes VAT
    }

    public function test_credit_note_reverses_sales_and_vat_and_reduces_the_balance(): void
    {
        $this->setVat('15');
        $invoice = $this->invoicedSale('200.00');
        $note = app(InvoiceService::class)->credit($invoice, '100.00', 'Damaged goods');

        $this->assertSame(['100.00', '15.00', '115.00'], [$note->subtotal, $note->tax, $note->total]);
        $invoice->refresh();
        $this->assertSame('115.00', $invoice->balance);
        $this->assertSame('posted', $invoice->status);
        $this->assertSame('-15.00', $this->net('2100'));
        $this->assertSame('115.00', $this->net('1100'));
        $this->assertSame('-100.00', $this->net('4000'));

        app(InvoiceService::class)->credit($invoice, '100.00', 'Rest');
        $this->assertSame('credited', $invoice->fresh()->status);
        $this->assertSame('0.00', $this->net('1100'));
        $this->assertSame('0.00', $this->net('2100'));
    }

    public function test_credit_notes_cannot_exceed_the_balance_or_touch_closed_documents_and_payments_use_what_is_left(): void
    {
        $this->setVat('15');
        $invoice = $this->invoicedSale('200.00');
        $svc = app(InvoiceService::class);

        $this->expectExceptionObject(new DomainException('A credit note must be above 0.00 and, with VAT, not more than the open balance of 230.00.'));
        try {
            $svc->credit($invoice, '201.00', 'too much');
        } finally {
            $svc->credit($invoice, '100.00', 'half');
            $invoice->refresh();
            $svc->pay($invoice, '115.00', 'bank');
            $this->assertSame('paid', $invoice->fresh()->status);
            $this->assertSame('0.00', $this->net('1100'));
        }
    }

    public function test_a_credited_document_cannot_be_voided(): void
    {
        $this->setVat('15');
        $invoice = $this->invoicedSale('200.00');
        app(InvoiceService::class)->credit($invoice, '50.00', 'goodwill');

        $this->expectException(DomainException::class);
        app(InvoiceService::class)->void($invoice->fresh());
    }

    public function test_vendor_credit_note_and_the_vat_report(): void
    {
        $this->setVat('15');
        $this->invoicedSale('200.00');
        $bill = $this->bill('100.00');
        app(InvoiceService::class)->credit($bill, '40.00', 'Short delivery');

        $this->assertSame('9.00', $this->net('1300'));        // 15 - 6
        $this->assertSame('-69.00', $this->net('2000'));      // 115 - 46

        $user = \App\Models\User::where('role', 'accountant')->firstOrFail();
        $this->actingAs($user)->get('/accounting/vat?from='.now()->subDay()->toDateString().'&to='.now()->addDay()->toDateString())
            ->assertOk()->assertSee('30.00')->assertSee('9.00')->assertSee('VAT to pay')->assertSee('21.00'); // 30 output - 9 input
    }

    public function test_admin_sets_vat_and_credits_through_the_screens_and_others_cannot(): void
    {
        $admin = \App\Models\User::where('role', 'admin')->firstOrFail();
        $company = Company::findOrFail(Tenant::id());
        $this->actingAs($admin)->put("/companies/{$company->id}/tax", ['vat_rate' => '5', 'vat_number' => '300000000000003'])->assertSessionHasNoErrors();
        $this->assertSame('5.00', Tenant::vatRate());
        $this->actingAs($admin)->put("/companies/{$company->id}/tax", ['vat_rate' => '150'])->assertSessionHasErrors('vat_rate');

        $invoice = $this->invoicedSale('200.00');
        $this->actingAs(\App\Models\User::where('role', 'accountant')->firstOrFail())->post("/invoices/{$invoice->id}/credit", ['amount' => '100', 'reason' => 'x', 'credit_date' => now()->toDateString()])->assertSessionHas('success');
        $this->assertSame('105.00', $invoice->fresh()->balance);

        $sales = \App\Models\User::where('role', 'sales')->firstOrFail();
        $this->actingAs($sales)->post("/invoices/{$invoice->id}/credit", ['amount' => '1', 'reason' => 'x', 'credit_date' => now()->toDateString()])->assertForbidden();
        $this->actingAs($sales)->put("/companies/{$company->id}/tax", ['vat_rate' => '0'])->assertForbidden();
    }

    public function test_zero_rated_and_exempt_products_carry_no_vat_and_are_reported_separately(): void
    {
        $this->setVat('15');
        $std = Product::where('sku', 'MOU-001')->firstOrFail();
        $zero = Product::create(['sku' => 'Z-1', 'name' => 'Zero item', 'unit' => 'pcs', 'sale_price' => 50, 'reorder_level' => 0, 'tax_category' => 'zero']);
        $exempt = Product::create(['sku' => 'E-1', 'name' => 'Exempt item', 'unit' => 'pcs', 'sale_price' => 50, 'reorder_level' => 0, 'tax_category' => 'exempt']);
        foreach ([$zero, $exempt] as $p) {
            app(\App\Services\StockService::class)->move($p, Warehouse::where('code', 'MAIN')->first()->id, 10, 'adjustment', null, '5.0000', 'opening');
        }

        $order = SalesOrder::create(['number' => Numbering::next('SO'), 'partner_id' => Partner::whereIn('type', ['customer', 'both'])->first()->id,
            'warehouse_id' => Warehouse::where('code', 'MAIN')->first()->id, 'order_date' => now()->toDateString(), 'status' => 'draft', 'total' => '400.00']);
        foreach ([[$std, '200.00'], [$zero, '100.00'], [$exempt, '100.00']] as [$p, $amt]) {
            $order->lines()->create(['product_id' => $p->id, 'quantity' => 1, 'unit_price' => $amt, 'line_total' => $amt]);
        }
        $svc = app(SalesService::class);
        $svc->confirm($order);
        $svc->deliver($order);
        $invoice = $svc->invoice($order);

        $this->assertSame(['400.00', '30.00', '430.00', '100.00', '100.00'], [$invoice->subtotal, $invoice->tax, $invoice->total, $invoice->zero_rated_net, $invoice->exempt_net]);
        $this->assertSame('-30.00', $this->net('2100'));

        // A partial credit takes its share of the VAT; a full credit gives back exactly the VAT charged.
        $note = app(InvoiceService::class)->credit($invoice, '200.00', 'half');
        $this->assertSame('15.00', $note->tax);
        $note2 = app(InvoiceService::class)->credit($invoice->fresh(), '200.00', 'rest');
        $this->assertSame('15.00', $note2->tax);
        $this->assertSame('credited', $invoice->fresh()->status);
        $this->assertSame('0.00', $this->net('2100'));

        $this->actingAs(\App\Models\User::where('role', 'accountant')->firstOrFail())->get('/accounting/vat')->assertOk()->assertSee('Zero-rated')->assertSee('100.00');
    }

    public function test_the_product_form_saves_the_vat_treatment_and_rejects_nonsense(): void
    {
        $admin = \App\Models\User::where('role', 'admin')->firstOrFail();
        $base = ['sku' => 'NEW-1', 'name' => 'New', 'unit' => 'pcs', 'sale_price' => 5, 'reorder_level' => 0];
        $this->actingAs($admin)->post('/products', $base + ['tax_category' => 'exempt'])->assertSessionHasNoErrors();
        $this->assertSame('exempt', Product::where('sku', 'NEW-1')->value('tax_category'));
        $this->post('/products', ['sku' => 'NEW-2'] + $base + ['tax_category' => 'bogus'])->assertSessionHasErrors('tax_category');
    }
}
