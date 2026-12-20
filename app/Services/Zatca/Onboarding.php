<?php

namespace App\Services\Zatca;

use App\Models\Company;
use App\Models\EinvoiceUnit;
use App\Models\Partner;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use App\Services\InvoiceService;
use App\Services\SalesService;
use App\Support\Tenant;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** ZATCA Phase 2, step 4: get the compliance certificate, pass the compliance checks, swap it for the production certificate. */
class Onboarding
{
    /** The previous-invoice hash ZATCA gives the very first invoice. */
    public const FIRST_HASH = 'NWZlY2ViNjZmZmM4NmYzOGQ5NTI3ODZjNmQ2OTZjNzljMmRiYzIzOWRkNGU5MWI0NjcyOWQ3M2EyN2ZiNTdlOQ==';

    /** The one-time password is used for this call only and is never stored. */
    public function begin(string $environment, string $otp, string $industry): EinvoiceUnit
    {
        $unit = EinvoiceUnit::first() ?? new EinvoiceUnit;
        if ($unit->status === 'active') {
            throw new DomainException('This company is already registered with ZATCA. Renewal is a separate step.');
        }
        $company = Company::findOrFail(Tenant::id());
        $vat = (string) ($company->settings['vat']['number'] ?? '');
        $seller = $company->settings['seller'] ?? [];

        $f = [
            'common_name' => config('erp.brand', 'ERP').'-'.$vat,
            'serial' => $unit->serial ?: '1-ERP|2-ERP|3-'.Str::uuid(),
            'vat' => $vat, 'unit' => $company->name, 'org' => $company->name, 'invoice_types' => '1100',
            'address' => trim(($seller['street'] ?? '').', '.($seller['city'] ?? ''), ', '), 'industry' => $industry,
        ];
        $pair = (new Csr)->generate($f, $environment);

        $r = (new Gateway($environment))->call('POST', '/compliance', ['csr' => base64_encode($pair['csr'])], ['OTP' => $otp]);
        if ($r['status'] !== 200 || empty($r['body']['binarySecurityToken'])) {
            throw new DomainException('ZATCA refused the request: '.$this->reason($r));
        }

        $unit->forceFill([
            'environment' => $environment, 'common_name' => $f['common_name'], 'serial' => $f['serial'], 'invoice_types' => $f['invoice_types'],
            'private_key' => $pair['key'], 'csr' => $pair['csr'],
            'compliance_certificate' => $r['body']['binarySecurityToken'], 'compliance_secret' => $r['body']['secret'],
            'compliance_request_id' => (string) $r['body']['requestID'], 'production_certificate' => null, 'production_secret' => null, 'status' => 'compliance',
        ])->save();

        return $unit;
    }

    /**
     * Sends sample documents (made up inside a transaction that is rolled back, so nothing reaches the books) to ZATCA's compliance check.
     * shortcut: no debit-note sample (the ERP has no debit notes); if the production certificate is refused for that, add one here.
     *
     * @return array<int,array{label:string, status:string, messages:array<int,string>}>
     */
    public function check(EinvoiceUnit $unit): array
    {
        $this->need($unit, 'compliance');
        $gateway = new Gateway($unit->environment);
        $cert = preg_replace('/\s+/', '', base64_decode($unit->compliance_certificate));
        $results = [];

        DB::beginTransaction();
        try {
            // ZATCA only accepts 5% or 15% as the standard rate; the samples use 15% whatever the company's own rate is (rolled back below).
            $company = Company::findOrFail(Tenant::id());
            $company->update(['settings' => array_replace_recursive($company->settings ?? [], ['vat' => ['rate' => '15']])]);
            $icv = 0;
            $pih = self::FIRST_HASH;
            foreach ($this->samples() as $label => $doc) {
                $xml = (new InvoiceXml)->build($doc, $uuid = (string) Str::uuid(), ++$icv, $pih, now());
                $signed = (new InvoiceSigner)->sign($xml, $unit->private_key, $cert, now());
                $pih = $signed['hash'];

                $r = $gateway->call('POST', '/compliance/invoices', ['invoiceHash' => $signed['hash'], 'uuid' => $uuid, 'invoice' => base64_encode($signed['xml'])],
                    [], [$unit->compliance_certificate, $unit->compliance_secret]);
                $v = $r['body']['validationResults'] ?? [];
                $results[] = ['label' => $label, 'status' => $v['status'] ?? 'HTTP '.$r['status'], 'messages' => $this->messages($v) ?: [$this->reason($r)]];
            }
        } finally {
            DB::rollBack();
        }

        return $results;
    }

    public function complete(EinvoiceUnit $unit): EinvoiceUnit
    {
        $this->need($unit, 'compliance');
        $r = (new Gateway($unit->environment))->call('POST', '/production/csids', ['compliance_request_id' => $unit->compliance_request_id],
            [], [$unit->compliance_certificate, $unit->compliance_secret]);
        if ($r['status'] !== 200 || empty($r['body']['binarySecurityToken'])) {
            throw new DomainException('ZATCA did not issue the production certificate: '.$this->reason($r));
        }
        $unit->forceFill(['production_certificate' => $r['body']['binarySecurityToken'], 'production_secret' => $r['body']['secret'], 'status' => 'active'])->save();

        return $unit;
    }

    private function need(EinvoiceUnit $unit, string $status): void
    {
        if ($unit->status !== $status) {
            throw new DomainException($status === 'compliance' ? 'Get the compliance certificate first (step 1).' : 'Not in the expected state.');
        }
    }

    /** @return array<string,\App\Models\Invoice|\App\Models\CreditNote> */
    private function samples(): array
    {
        $buyer = ['street' => 'King Fahd Road', 'building_number' => '1234', 'additional_number' => '5678', 'district' => 'Olaya', 'region' => 'Riyadh Region', 'city' => 'Riyadh', 'postal_code' => '12214', 'country' => 'SA'];
        $business = Partner::create(['name' => 'Sample Business Buyer', 'type' => 'customer', 'is_business' => true, 'vat_number' => '399999999800003'] + $buyer);
        $retail = Partner::create(['name' => 'Sample Walk-in Customer', 'type' => 'customer']);
        $warehouse = Warehouse::create(['code' => 'ZT', 'name' => 'Sample']);
        $product = Product::create(['sku' => 'ZATCA-SAMPLE', 'name' => 'Sample item', 'unit' => 'pcs', 'cost_price' => 0, 'sale_price' => 100, 'reorder_level' => 0, 'tax_category' => 'standard', 'is_active' => true]);

        $invoice = function (Partner $p) use ($warehouse, $product) {
            $o = SalesOrder::create(['number' => 'ZT-'.Str::random(6), 'partner_id' => $p->id, 'warehouse_id' => $warehouse->id, 'order_date' => now()->toDateString(), 'status' => 'delivered', 'total' => '100.00']);
            $o->lines()->create(['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100, 'unit_cost' => 0, 'line_total' => 100]);

            return app(SalesService::class)->invoice($o);
        };
        $credit = fn ($i) => app(InvoiceService::class)->credit($i, '40.00', 'Sample credit note');

        $standard = $invoice($business);
        $simplified = $invoice($retail);

        return ['Standard tax invoice' => $standard, 'Standard credit note' => $credit($standard), 'Simplified tax invoice' => $simplified, 'Simplified credit note' => $credit($simplified)];
    }

    /** @return array<int,string> */
    private function messages(array $v): array
    {
        $out = [];
        foreach (['errorMessages' => 'Error', 'warningMessages' => 'Warning', 'infoMessages' => 'Info'] as $k => $label) {
            foreach ($v[$k] ?? [] as $m) {
                $out[] = "{$label} [".($m['code'] ?? '?').'] '.($m['message'] ?? '');
            }
        }

        return $out;
    }

    private function reason(array $r): string
    {
        $b = $r['body'];
        $text = $b['message'] ?? $b['dispositionMessage'] ?? $b['error'] ?? (isset($b['errors']) ? json_encode($b['errors']) : null);

        return 'HTTP '.$r['status'].($text ? ': '.Str::limit((string) $text, 300) : '');
    }
}
