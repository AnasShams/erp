<?php

namespace Tests\Feature;

use App\Models\Account;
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
use App\Services\StockService;
use Database\Seeders\DatabaseSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Walks the whole business loop: buy -> receive -> bill -> sell -> deliver -> invoice -> get paid,
 * and checks stock, average cost and the ledger at every step.
 */
class ErpFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function makeOrder(string $model, string $partnerType, Product $product, float $qty, float $price, string $priceField)
    {
        $order = $model::create([
            'number'       => Numbering::next($model === SalesOrder::class ? 'SO' : 'PO'),
            'partner_id'   => Partner::whereIn('type', [$partnerType, 'both'])->first()->id,
            'warehouse_id' => Warehouse::where('code', 'MAIN')->first()->id,
            'order_date'   => now()->toDateString(),
            'status'       => 'draft',
            'total'        => round($qty * $price, 2),
        ]);
        $order->lines()->create([
            'product_id' => $product->id,
            'quantity'   => $qty,
            $priceField  => $price,
            'line_total' => round($qty * $price, 2),
        ]);

        return $order;
    }

    public function test_purchase_flow_updates_stock_average_cost_and_ledger(): void
    {
        $product = Product::where('sku', 'MOU-001')->first();   // 100 on hand at cost 8.00
        $stock = app(StockService::class);
        $this->assertEquals(100, $stock->onHand($product->id));

        $po = $this->makeOrder(PurchaseOrder::class, 'supplier', $product, 100, 10, 'unit_cost');
        $service = app(PurchaseService::class);

        $service->confirm($po);
        $service->receive($po);

        $this->assertEquals(200, $stock->onHand($product->id));
        $this->assertEquals(9.00, (float) $product->fresh()->cost_price);   // (100*8 + 100*10) / 200

        $bill = $service->bill($po);
        $this->assertEquals('vendor', $bill->type);

        app(InvoiceService::class)->pay($bill, 1000, 'bank');
        $this->assertEquals('paid', $bill->fresh()->status);

        $this->assertLedgerBalanced();
    }

    public function test_sales_flow_delivers_stock_books_cogs_and_collects_payment(): void
    {
        $product = Product::where('sku', 'LAP-001')->first();    // 20 on hand, cost 650, price 899
        $stock = app(StockService::class);

        $so = $this->makeOrder(SalesOrder::class, 'customer', $product, 3, 899, 'unit_price');
        $service = app(SalesService::class);

        $service->confirm($so);
        $service->deliver($so);
        $this->assertEquals(17, $stock->onHand($product->id));

        $invoice = $service->invoice($so);
        $this->assertEquals(2697.00, (float) $invoice->total);

        app(InvoiceService::class)->pay($invoice, 1000, 'cash');
        $this->assertEquals('posted', $invoice->fresh()->status);
        $this->assertEquals('partial', $invoice->fresh()->display_status);

        app(InvoiceService::class)->pay($invoice, 1697, 'bank');
        $this->assertEquals('paid', $invoice->fresh()->status);

        $balances = app(AccountingService::class)->trialBalance()->keyBy('code');
        $this->assertEquals(0.0, (float) $balances['1100']->debit - (float) $balances['1100']->credit);   // receivable cleared
        $this->assertEquals(2697.00, (float) $balances['4000']->credit);                                  // revenue
        $this->assertEquals(1950.00, (float) $balances['5000']->debit);                                   // 3 x 650 COGS

        $this->assertLedgerBalanced();
    }

    public function test_delivery_is_refused_when_stock_is_short_and_nothing_is_half_saved(): void
    {
        $product = Product::where('sku', 'LAP-001')->first();
        $so = $this->makeOrder(SalesOrder::class, 'customer', $product, 500, 899, 'unit_price');
        $service = app(SalesService::class);
        $service->confirm($so);

        try {
            $service->deliver($so);
            $this->fail('Delivery should have been refused.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Not enough stock', $e->getMessage());
        }

        $this->assertEquals('confirmed', $so->fresh()->status);
        $this->assertEquals(20, app(StockService::class)->onHand($product->id));
    }

    public function test_unbalanced_journal_entries_are_rejected(): void
    {
        $this->expectException(DomainException::class);

        app(AccountingService::class)->post('Broken', [
            ['account' => '1000', 'debit' => 100],
            ['account' => '4000', 'credit' => 90],
        ]);
    }

    public function test_orders_cannot_skip_steps(): void
    {
        $product = Product::where('sku', 'MOU-001')->first();
        $so = $this->makeOrder(SalesOrder::class, 'customer', $product, 1, 19.99, 'unit_price');

        $this->expectException(DomainException::class);
        app(SalesService::class)->deliver($so);   // still a draft, must be confirmed first
    }

    public function test_role_access_is_enforced(): void
    {
        $warehouse = \App\Models\User::where('role', 'warehouse')->first();
        $admin = \App\Models\User::where('role', 'admin')->first();

        $this->actingAs($warehouse)->get('/accounting/trial-balance')->assertForbidden();
        $this->actingAs($warehouse)->get('/products')->assertOk();
        $this->actingAs($admin)->get('/accounting/trial-balance')->assertOk();
        $this->get('/logout')->assertStatus(405);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    private function assertLedgerBalanced(): void
    {
        $rows = app(AccountingService::class)->trialBalance();
        $this->assertEqualsWithDelta($rows->sum('debit'), $rows->sum('credit'), 0.005);
        $this->assertGreaterThan(0, Account::count());
    }
}
