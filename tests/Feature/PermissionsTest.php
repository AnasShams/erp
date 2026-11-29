<?php

namespace Tests\Feature;

use App\Models\Partner;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Numbering;
use App\Services\SalesService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Each role can do its own actions and nothing else. */
class PermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function actAs(string $role): static
    {
        return $this->actingAs(User::where('role', $role)->firstOrFail());
    }

    private function order(string $model, string $status = 'draft')
    {
        $isSale = $model === SalesOrder::class;
        $product = Product::where('sku', 'LAP-001')->first();
        $order = $model::create([
            'number'       => Numbering::next($isSale ? 'SO' : 'PO'),
            'partner_id'   => Partner::whereIn('type', [$isSale ? 'customer' : 'supplier', 'both'])->first()->id,
            'warehouse_id' => Warehouse::where('code', 'MAIN')->first()->id,
            'order_date'   => now()->toDateString(),
            'status'       => $status,
            'total'        => 899,
        ]);
        $order->lines()->create([
            'product_id' => $product->id,
            'quantity'   => 1,
            $isSale ? 'unit_price' : 'unit_cost' => 899,
            'line_total' => 899,
        ]);

        return $order;
    }

    public function test_purchasing_can_only_do_the_purchase_order_side(): void
    {
        $this->actAs('purchasing')->get('/purchases/create')->assertOk();

        foreach (['/sales', '/sales/create', '/accounting/trial-balance', '/users', '/products/create', '/stock/adjust', '/audit', '/roles'] as $url) {
            $this->actAs('purchasing')->get($url)->assertForbidden();
        }

        $po = $this->order(PurchaseOrder::class);
        $this->actAs('purchasing')->post("/purchases/{$po->id}/confirm")->assertRedirect();
        $this->assertEquals('confirmed', $po->fresh()->status);

        // receiving goods belongs to the warehouse, not to purchasing
        $this->actAs('purchasing')->post("/purchases/{$po->id}/receive")->assertForbidden();
        $this->assertEquals('confirmed', $po->fresh()->status);
    }

    public function test_warehouse_handles_goods_only(): void
    {
        $so = $this->order(SalesOrder::class, 'confirmed');
        $this->actAs('warehouse')->post("/sales/{$so->id}/deliver")->assertRedirect();
        $this->assertEquals('delivered', $so->fresh()->status);

        $draft = $this->order(SalesOrder::class);
        $this->actAs('warehouse')->get('/sales/create')->assertForbidden();
        $this->actAs('warehouse')->post("/sales/{$draft->id}/confirm")->assertForbidden();
        $this->actAs('warehouse')->get('/purchases/create')->assertForbidden();
        $this->actAs('warehouse')->get('/invoices')->assertForbidden();
        $this->actAs('warehouse')->get('/accounting/accounts')->assertForbidden();
    }

    public function test_sales_cannot_deliver_or_take_payments(): void
    {
        $draft = $this->order(SalesOrder::class);
        $this->actAs('sales')->post("/sales/{$draft->id}/confirm")->assertRedirect();
        $this->assertEquals('confirmed', $draft->fresh()->status);

        $this->actAs('sales')->post("/sales/{$draft->id}/deliver")->assertForbidden();
        $this->actAs('sales')->get('/purchases')->assertForbidden();
        $this->actAs('sales')->post('/partners', ['name' => 'X', 'type' => 'customer'])->assertForbidden();
    }

    public function test_only_the_accountant_records_payments(): void
    {
        $so = $this->order(SalesOrder::class, 'confirmed');
        $sales = app(SalesService::class);
        $sales->deliver($so);
        $invoice = $sales->invoice($so);
        $payload = ['amount' => 899, 'method' => 'bank', 'payment_date' => now()->toDateString()];

        $this->actAs('sales')->post("/invoices/{$invoice->id}/pay", $payload)->assertForbidden();
        $this->actAs('purchasing')->post("/invoices/{$invoice->id}/pay", $payload)->assertForbidden();
        $this->actAs('warehouse')->post("/invoices/{$invoice->id}/pay", $payload)->assertForbidden();
        $this->assertEquals('posted', $invoice->fresh()->status);

        $this->actAs('accountant')->post("/invoices/{$invoice->id}/pay", $payload)->assertRedirect();
        $this->assertEquals('paid', $invoice->fresh()->status);

        $this->actAs('accountant')->get('/purchases/create')->assertForbidden();
        $this->actAs('accountant')->get('/sales/create')->assertForbidden();
    }

    public function test_invoices_are_visible_only_to_the_matching_role(): void
    {
        $so = $this->order(SalesOrder::class, 'confirmed');
        $sales = app(SalesService::class);
        $sales->deliver($so);
        $invoice = $sales->invoice($so);

        $this->actAs('sales')->get("/invoices/{$invoice->id}")->assertOk();
        $this->actAs('sales')->get('/invoices')->assertSee($invoice->number);
        $this->actAs('accountant')->get("/invoices/{$invoice->id}")->assertOk();

        $this->actAs('purchasing')->get("/invoices/{$invoice->id}")->assertForbidden();
        $this->actAs('purchasing')->get('/invoices')->assertDontSee($invoice->number);
    }

    public function test_admin_manages_master_data_and_users_but_does_not_run_transactions(): void
    {
        $this->actAs('admin')->get('/users')->assertOk();
        $this->actAs('admin')->get('/roles')->assertOk();
        $this->actAs('admin')->get('/audit')->assertOk();
        $this->actAs('admin')->get('/sales')->assertOk();
        $this->actAs('admin')->get('/accounting/trial-balance')->assertOk();

        $this->actAs('admin')->post('/partners', ['name' => 'New Co', 'type' => 'customer'])->assertRedirect();
        $this->assertTrue(Partner::where('name', 'New Co')->exists());

        $this->actAs('admin')->get('/sales/create')->assertForbidden();
        $this->actAs('admin')->get('/purchases/create')->assertForbidden();
        $so = $this->order(SalesOrder::class, 'confirmed');
        $this->actAs('admin')->post("/sales/{$so->id}/deliver")->assertForbidden();
    }

    public function test_a_disabled_user_has_no_permissions(): void
    {
        $user = User::where('role', 'sales')->first();
        $user->update(['is_active' => false]);

        $this->actingAs($user)->get('/sales')->assertRedirect(route('login'));
    }
}
