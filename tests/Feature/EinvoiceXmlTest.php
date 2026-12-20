<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use App\Services\InvoiceService;
use App\Services\Numbering;
use App\Services\SalesService;
use App\Services\Zatca\InvoiceXml;
use App\Support\Tenant;
use Database\Seeders\DatabaseSeeder;
use DOMDocument;
use DOMXPath;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ZATCA Phase 2, step 2: the invoice XML. The full rule check is scripts/zatca-validate.sh (needs the SDK and Java). */
class EinvoiceXmlTest extends TestCase
{
    use RefreshDatabase;

    private const PIH = 'NWZlY2ViNjZmZmM4NmYzOGQ5NTI3ODZjNmQ2OTZjNzljMmRiYzIzOWRkNGU5MWI0NjcyOWQ3M2EyN2ZiNTdlOQ==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Company::findOrFail(Tenant::id())->update(['settings' => ['vat' => ['rate' => '15', 'number' => '399999999900003'],
            'seller' => ['crn' => '1010010000', 'street' => 'Prince Sultan', 'building_number' => '2322', 'additional_number' => '6514', 'district' => 'Al-Murabba', 'city' => 'Riyadh', 'postal_code' => '23333']]]);
    }

    private function business(): Partner
    {
        $p = Partner::where('type', 'customer')->firstOrFail();
        $p->update(['is_business' => true, 'vat_number' => '399999999800003', 'street' => 'King Fahd Rd', 'building_number' => '1234', 'additional_number' => '5678',
            'district' => 'Olaya', 'region' => 'Riyadh Region', 'city' => 'Riyadh', 'postal_code' => '12214', 'country' => 'SA']);

        return $p;
    }

    /** @param array<array{0:string,1:int,2:int}> $lines [sku, qty, price] */
    private function invoice(Partner $partner, array $lines): Invoice
    {
        $order = SalesOrder::create(['number' => Numbering::next('SO'), 'partner_id' => $partner->id, 'warehouse_id' => Warehouse::where('code', 'MAIN')->first()->id,
            'order_date' => now()->toDateString(), 'status' => 'draft', 'total' => (string) array_sum(array_map(fn ($l) => $l[1] * $l[2], $lines))]);
        foreach ($lines as [$sku, $qty, $price]) {
            $order->lines()->create(['product_id' => Product::where('sku', $sku)->first()->id, 'quantity' => $qty, 'unit_price' => $price, 'line_total' => $qty * $price]);
        }
        $svc = app(SalesService::class);
        $svc->confirm($order);
        $svc->deliver($order);

        return $svc->invoice($order);
    }

    private function xpath(string $xml): DOMXPath
    {
        $d = new DOMDocument;
        $this->assertTrue($d->loadXML($xml), 'the XML is well formed');
        $x = new DOMXPath($d);
        $x->registerNamespace('i', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
        $x->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $x->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');

        return $x;
    }

    private function build($doc, int $icv = 7): string
    {
        return (new InvoiceXml)->build($doc, '8d487816-70b8-4ade-a618-9d620b73814a', $icv, self::PIH, now());
    }

    public function test_business_customer_gets_a_standard_tax_invoice_that_agrees_with_the_books(): void
    {
        $invoice = $this->invoice($this->business(), [['MOU-001', 3, 100]]);   // 300.00 + 45.00 VAT
        $x = $this->xpath($this->build($invoice));

        $this->assertSame('388', $x->evaluate('string(//cbc:InvoiceTypeCode)'));
        $this->assertSame('0100000', $x->evaluate('string(//cbc:InvoiceTypeCode/@name)'));
        $this->assertSame($invoice->number, $x->evaluate('string(/i:Invoice/cbc:ID)'));
        $this->assertSame('7', $x->evaluate('string(//cac:AdditionalDocumentReference[cbc:ID="ICV"]/cbc:UUID)'));
        $this->assertSame(self::PIH, $x->evaluate('string(//cac:AdditionalDocumentReference[cbc:ID="PIH"]//cbc:EmbeddedDocumentBinaryObject)'));
        $this->assertSame('399999999800003', $x->evaluate('string(//cac:AccountingCustomerParty//cac:PartyTaxScheme/cbc:CompanyID)'));
        $this->assertSame('300.00', $x->evaluate('string(//cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount)'));
        $this->assertSame('345.00', $x->evaluate('string(//cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount)'));
        $this->assertSame('345.00', $x->evaluate('string(//cac:LegalMonetaryTotal/cbc:PayableAmount)'));
        $this->assertSame('45.00', $x->evaluate('string(/i:Invoice/cac:TaxTotal[cac:TaxSubtotal]/cbc:TaxAmount)'));
        $this->assertSame(1.0, $x->evaluate('count(/i:Invoice/cac:InvoiceLine)'));
        $this->assertSame('3.000', $x->evaluate('string(//cac:InvoiceLine/cbc:InvoicedQuantity)'));
    }

    public function test_ordinary_customer_gets_a_simplified_invoice_without_buyer_tax_details(): void
    {
        $invoice = $this->invoice(Partner::where('type', 'customer')->firstOrFail(), [['MOU-001', 2, 50]]);
        $x = $this->xpath($this->build($invoice));

        $this->assertSame('0200000', $x->evaluate('string(//cbc:InvoiceTypeCode/@name)'));
        $this->assertSame(0.0, $x->evaluate('count(//cac:AccountingCustomerParty//cac:PostalAddress)'));
    }

    public function test_zero_rated_and_standard_lines_get_their_own_vat_category_and_reason(): void
    {
        Product::where('sku', 'KEY-001')->update(['tax_category' => 'zero']);
        $invoice = $this->invoice($this->business(), [['MOU-001', 1, 100], ['KEY-001', 1, 200]]);   // 100 standard (15.00 VAT) + 200 zero-rated
        $x = $this->xpath($this->build($invoice));

        $this->assertSame('15.00', $x->evaluate('string(/i:Invoice/cac:TaxTotal[cac:TaxSubtotal]/cbc:TaxAmount)'));
        $this->assertSame('100.00', $x->evaluate('string(//cac:TaxSubtotal[cac:TaxCategory/cbc:ID="S"]/cbc:TaxableAmount)'));
        $this->assertSame('200.00', $x->evaluate('string(//cac:TaxSubtotal[cac:TaxCategory/cbc:ID="Z"]/cbc:TaxableAmount)'));
        $this->assertSame('VATEX-SA-32', $x->evaluate('string(//cac:TaxSubtotal[cac:TaxCategory/cbc:ID="Z"]//cbc:TaxExemptionReasonCode)'));
        $this->assertSame('315.00', $x->evaluate('string(//cac:LegalMonetaryTotal/cbc:PayableAmount)'));
    }

    public function test_credit_note_refers_to_its_invoice_and_its_lines_add_up_to_the_credit(): void
    {
        Product::where('sku', 'KEY-001')->update(['tax_category' => 'zero']);
        $invoice = $this->invoice($this->business(), [['MOU-001', 1, 100], ['KEY-001', 1, 200]]);
        $note = app(InvoiceService::class)->credit($invoice, '100.00', 'Returned goods');
        $x = $this->xpath($this->build($note, 8));

        $this->assertSame('381', $x->evaluate('string(//cbc:InvoiceTypeCode)'));
        $this->assertSame($invoice->number, $x->evaluate('string(//cac:BillingReference//cbc:ID)'));
        $this->assertSame('Returned goods', $x->evaluate('string(//cac:PaymentMeans/cbc:InstructionNote)'));
        $this->assertSame('100.00', $x->evaluate('string(//cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount)'));
        $this->assertSame((string) $note->total, $x->evaluate('string(//cac:LegalMonetaryTotal/cbc:PayableAmount)'));
        $sum = 0.0;
        foreach ($x->query('//cac:InvoiceLine/cbc:LineExtensionAmount') as $n) {
            $sum += (float) $n->textContent;
        }
        $this->assertEqualsWithDelta(100.0, $sum, 0.001);
    }

    public function test_it_refuses_to_build_when_seller_or_buyer_details_are_missing(): void
    {
        $invoice = $this->invoice($this->business(), [['MOU-001', 1, 100]]);
        Partner::whereKey($invoice->partner_id)->update(['street' => null]);
        try {
            $this->build($invoice->fresh());
            $this->fail('A business customer without a street must be refused.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('street', $e->getMessage());
        }

        Company::findOrFail(Tenant::id())->update(['settings' => ['vat' => ['rate' => '15', 'number' => '399999999900003']]]);
        $this->expectException(DomainException::class);
        $this->build($invoice->fresh());
    }

    public function test_vendor_bills_are_never_built(): void
    {
        $bill = Invoice::create(['number' => 'BILL-X', 'type' => 'vendor', 'partner_id' => Partner::firstOrFail()->id, 'invoice_date' => now(), 'subtotal' => 10, 'tax' => 0, 'tax_rate' => 0, 'total' => 10, 'status' => 'posted']);
        $this->expectException(DomainException::class);
        $this->build($bill);
    }

    public function test_issue_date_and_time_are_saudi_local_time(): void
    {
        $invoice = $this->invoice($this->business(), [['MOU-001', 1, 100]]);
        $x = $this->xpath((new InvoiceXml)->build($invoice, '8d487816-70b8-4ade-a618-9d620b73814a', 1, self::PIH, \Carbon\Carbon::parse('2026-12-21 22:30:00', 'UTC')));

        $this->assertSame('2026-12-22', $x->evaluate('string(/i:Invoice/cbc:IssueDate)'));   // already the next day in Riyadh
        $this->assertSame('01:30:00', $x->evaluate('string(/i:Invoice/cbc:IssueTime)'));
    }
}
