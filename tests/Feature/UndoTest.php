<?php

namespace Tests\Feature;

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

/** Every "oops" path: reversing receipts, deliveries, bills, invoices, payments and manual entries. */
class UndoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function order(string $model, Product $product, float $qty, float $price)
    {
        $isSale = $model === SalesOrder::class;
        $order = $model::create([
            'number'       => Numbering::next($isSale ? 'SO' : 'PO'),
            'partner_id'   => Partner::whereIn('type', [$isSale ? 'customer' : 'supplier', 'both'])->first()->id,
            'warehouse_id' => Warehouse::where('code', 'MAIN')->first()->id,
            'order_date'   => now()->toDateString(),
            'status'       => 'draft',
            'total'        => round($qty * $price, 2),
        ]);
        $order->lines()->create([
            'product_id' => $product->id,
            'quantity'   => $qty,
            $isSale ? 'unit_price' : 'unit_cost' => $price,
            'line_total' => round($qty * $price, 2),
        ]);

        return $order;
    }

    private function net(string $code): float
    {
        $row = app(AccountingService::class)->trialBalance()->firstWhere('code', $code);

        return round((float) $row->debit - (float) $row->credit, 2);
    }

    private function assertBalanced(): void
    {
        $rows = app(AccountingService::class)->trialBalance();
        $this->assertEqualsWithDelta($rows->sum('debit'), $rows->sum('credit'), 0.005);
    }

    public function test_reversing_a_receipt_restores_stock_and_average_cost(): void
    {
        $mouse = Product::where('sku', 'MOU-001')->first();   // 100 on hand at 8.00
        $po = $this->order(PurchaseOrder::class, $mouse, 100, 10);
        $svc = app(PurchaseService::class);

        $svc->confirm($po);
        $svc->receive($po);
        $this->assertEquals(9.00, (float) $mouse->fresh()->cost_price);

        $svc->reverseReceipt($po);

        $this->assertEquals(100, app(StockService::class)->onHand($mouse->id));
        $this->assertEquals(8.00, (float) $mouse->fresh()->cost_price);
        $this->assertEquals('confirmed', $po->fresh()->status);

        $svc->receive($po);   // can be received again
        $this->assertEquals(200, app(StockService::class)->onHand($mouse->id));
    }

    public function test_receipt_cannot_be_reversed_after_the_goods_were_sold(): void
    {
        $mouse = Product::where('sku', 'MOU-001')->first();
        $po = $this->order(PurchaseOrder::class, $mouse, 100, 10);
        $purchasing = app(PurchaseService::class);
        $purchasing->confirm($po);
        $purchasing->receive($po);

        $so = $this->order(SalesOrder::class, $mouse, 150, 19.99);   // 200 on hand, sell 150 -> 50 left
        $sales = app(SalesService::class);
        $sales->confirm($so);
        $sales->deliver($so);

        $this->expectException(DomainException::class);
        $purchasing->reverseReceipt($po);
    }

    public function test_voiding_a_bill_cancels_the_payable_and_lets_you_bill_again(): void
    {
        $mouse = Product::where('sku', 'MOU-001')->first();
        $po = $this->order(PurchaseOrder::class, $mouse, 50, 10);
        $svc = app(PurchaseService::class);
        $svc->confirm($po);
        $svc->receive($po);
        $bill = $svc->bill($po);
        $this->assertEquals(-500.00, $this->net('2000'));

        app(InvoiceService::class)->void($bill);

        $this->assertEquals('cancelled', $bill->fresh()->status);
        $this->assertEquals('received', $po->fresh()->status);
        $this->assertEquals(0.00, $this->net('2000'));
        $this->assertBalanced();

        $newBill = $svc->bill($po->fresh());
        $this->assertNotEquals($bill->number, $newBill->number);
        $this->assertEquals($newBill->id, $po->fresh()->invoice->id);   // order points at the live bill
    }

    public function test_paid_documents_must_have_payments_reversed_before_voiding(): void
    {
        $mouse = Product::where('sku', 'MOU-001')->first();
        $po = $this->order(PurchaseOrder::class, $mouse, 50, 10);
        $svc = app(PurchaseService::class);
        $svc->confirm($po);
        $svc->receive($po);
        $bill = $svc->bill($po);

        $invoices = app(InvoiceService::class);
        $payment = $invoices->pay($bill, 500, 'bank');
        $this->assertEquals('paid', $bill->fresh()->status);

        try {
            $invoices->void($bill);
            $this->fail('Voiding a paid bill should be refused.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('payments', $e->getMessage());
        }

        $invoices->reversePayment($payment);
        $this->assertEquals('posted', $bill->fresh()->status);
        $this->assertEquals(0.00, (float) $bill->fresh()->paid);
        $this->assertNotNull($payment->fresh()->reversed_at);

        $invoices->void($bill->fresh());
        $this->assertEquals('cancelled', $bill->fresh()->status);
        $this->assertEquals(0.00, $this->net('2000'));
        $this->assertBalanced();
    }

    public function test_a_payment_cannot_be_reversed_twice(): void
    {
        $laptop = Product::where('sku', 'LAP-001')->first();
        $so = $this->order(SalesOrder::class, $laptop, 1, 899);
        $sales = app(SalesService::class);
        $sales->confirm($so);
        $sales->deliver($so);
        $invoice = $sales->invoice($so);

        $invoices = app(InvoiceService::class);
        $payment = $invoices->pay($invoice, 899, 'cash');
        $invoices->reversePayment($payment);

        $this->expectException(DomainException::class);
        $invoices->reversePayment($payment->fresh());
    }

    public function test_reversing_a_delivery_returns_stock_and_cancels_cogs(): void
    {
        $laptop = Product::where('sku', 'LAP-001')->first();   // 20 on hand, cost 650
        $so = $this->order(SalesOrder::class, $laptop, 3, 899);
        $sales = app(SalesService::class);
        $stock = app(StockService::class);

        $sales->confirm($so);
        $sales->deliver($so);
        $this->assertEquals(17, $stock->onHand($laptop->id));
        $this->assertEquals(1950.00, $this->net('5000'));

        $sales->returnDelivery($so);

        $this->assertEquals(20, $stock->onHand($laptop->id));
        $this->assertEquals(0.00, $this->net('5000'));
        $this->assertEquals('confirmed', $so->fresh()->status);
        $this->assertBalanced();

        $sales->deliver($so);   // deliver again: cost is booked once, not twice
        $this->assertEquals(1950.00, $this->net('5000'));
        $this->assertEquals(17, $stock->onHand($laptop->id));
    }

    public function test_an_invoiced_order_must_have_its_invoice_voided_before_the_delivery_is_reversed(): void
    {
        $laptop = Product::where('sku', 'LAP-001')->first();
        $so = $this->order(SalesOrder::class, $laptop, 2, 899);
        $sales = app(SalesService::class);
        $sales->confirm($so);
        $sales->deliver($so);
        $invoice = $sales->invoice($so);

        try {
            $sales->returnDelivery($so);
            $this->fail('Should be refused while invoiced.');
        } catch (DomainException $e) {
            $this->assertEquals('invoiced', $so->fresh()->status);
        }

        app(InvoiceService::class)->void($invoice);
        $this->assertEquals('delivered', $so->fresh()->status);
        $this->assertEquals(0.00, $this->net('1100'));

        $sales->returnDelivery($so->fresh());
        $this->assertEquals(20, app(StockService::class)->onHand($laptop->id));
        $this->assertBalanced();
    }

    public function test_manual_entries_can_be_reversed_once(): void
    {
        $accounting = app(AccountingService::class);
        $entry = $accounting->post('Office supplies', [
            ['account' => '6000', 'debit' => 120],
            ['account' => '1000', 'credit' => 120],
        ]);
        $this->assertEquals(120.00, $this->net('6000'));

        $reversal = $accounting->reverse($entry, 'Oops');
        $this->assertEquals(0.00, $this->net('6000'));
        $this->assertEquals($entry->id, $reversal->reversal_of_id);
        $this->assertBalanced();

        try {
            $accounting->reverse($entry, 'Again');
            $this->fail('Second reversal should be refused.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('already been reversed', $e->getMessage());
        }

        $this->expectException(DomainException::class);
        $accounting->reverse($reversal, 'Reverse the reversal');
    }

    public function test_average_cost_does_not_drift_from_the_ledger(): void
    {
        $item = Product::create(['sku' => 'DRIFT-1', 'name' => 'Drift', 'unit' => 'pc', 'sale_price' => 20, 'reorder_level' => 0]);
        $buy  = app(PurchaseService::class);
        $inventoryBefore = $this->net('1200');

        foreach ([[3, 10], [4, 11]] as [$qty, $cost]) {
            $po = $this->order(PurchaseOrder::class, $item, $qty, $cost);
            $buy->confirm($po);
            $buy->receive($po->fresh());
            $buy->bill($po->fresh());
        }
        $this->assertSame('10.5714', $item->fresh()->cost_price);   // (30 + 44) / 7, was 10.57 and lost a cent

        $sale = $this->order(SalesOrder::class, $item, 7, 20);
        app(SalesService::class)->confirm($sale);
        app(SalesService::class)->deliver($sale->fresh());

        // Everything bought (74.00) left as cost of goods sold: no stray cent stays in Inventory.
        $this->assertSame($inventoryBefore, $this->net('1200'));
    }
}
