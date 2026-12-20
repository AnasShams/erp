<?php

namespace App\Services\Zatca;

use App\Models\Company;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Support\Money;
use App\Support\Tenant;
use Carbon\CarbonInterface;
use DomainException;

/**
 * Builds the UBL 2.1 XML ZATCA expects for a customer invoice or a credit note, up to but not including the signature
 * (UBLExtensions) and the real QR code: those are added when the document is signed.
 * Standard (B2B) when the customer is a business, simplified (B2C) otherwise.
 *
 * shortcut: zero-rated and exempt lines all use the one reason in config('erp.zatca'), per-product reasons when a customer needs them.
 * shortcut: credit notes carry one line per VAT category of the original invoice (the ERP stores a credit as an amount, not as lines).
 */
class InvoiceXml
{
    private const UNITS = ['pcs' => 'PCE', 'kg' => 'KGM', 'g' => 'GRM', 'l' => 'LTR', 'm' => 'MTR', 'box' => 'BX', 'hr' => 'HUR'];

    public function build(Invoice|CreditNote $doc, string $uuid, int $icv, string $previousHash, CarbonInterface $issuedAt): string
    {
        $credit = $doc instanceof CreditNote;
        $invoice = $credit ? $doc->invoice : $doc;
        if ($invoice->type !== 'customer') {
            throw new DomainException('Only customer invoices and their credit notes are sent to ZATCA.');
        }

        $company = Company::findOrFail(Tenant::id());
        $vatNumber = $company->settings['vat']['number'] ?? null;
        $seller = $company->settings['seller'] ?? [];
        foreach (['street', 'building_number', 'additional_number', 'city', 'district', 'postal_code', 'crn'] as $k) {
            if (blank($seller[$k] ?? null)) {
                throw new DomainException("Seller details are incomplete ({$k}). Fill them in under Companies.");
            }
        }
        if (blank($vatNumber)) {
            throw new DomainException('The company has no VAT registration number.');
        }

        $partner = $invoice->partner;
        $business = (bool) $partner->is_business;
        $this->checkBuyer($partner, $business);

        $rate = Money::round($invoice->tax_rate);
        $lines = $credit ? $this->creditLines($doc, $invoice, $rate) : $this->invoiceLines($invoice, $rate);

        // Document totals by VAT category. The standard-rated VAT is the document's own figure, so the XML always agrees with the books.
        $net = ['S' => '0.00', 'Z' => '0.00', 'E' => '0.00'];
        foreach ($lines as $l) {
            $net[$l['cat']] = Money::add($net[$l['cat']], $l['net']);
        }
        if (Money::cmp($net['S'], 0) > 0 && ! in_array($rate, ['5.00', '15.00'], true)) {
            throw new DomainException("ZATCA accepts only 5% or 15% as the standard VAT rate; this document uses {$rate}%.");
        }
        $tax = $doc->tax;
        $sub = Money::add($net['S'], Money::add($net['Z'], $net['E']));
        $total = Money::add($sub, $tax);

        $code = $credit ? '381' : '388';
        $type = $business ? '0100000' : '0200000';
        // Issue date and time are Saudi local time (no zone suffix, XML standard 7 and BR-KSA-70); the QR code carries the same moment in UTC.
        $issuedAt = $issuedAt->copy()->setTimezone('Asia/Riyadh');
        $date = $issuedAt->format('Y-m-d');
        $x = fn (string $v) => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $amt = fn (string $v) => '<cbc:%s currencyID="SAR">'.Money::round($v).'</cbc:%s>';
        $money = fn (string $tag, string $v) => sprintf($amt($v), $tag, $tag);

        $o = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $o .= '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2" xmlns:ext="urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2">';
        $o .= '<cbc:ProfileID>reporting:1.0</cbc:ProfileID>';
        $o .= '<cbc:ID>'.$x($doc->number).'</cbc:ID>';
        $o .= '<cbc:UUID>'.$x($uuid).'</cbc:UUID>';
        $o .= '<cbc:IssueDate>'.$date.'</cbc:IssueDate><cbc:IssueTime>'.$issuedAt->format('H:i:s').'</cbc:IssueTime>';
        $o .= '<cbc:InvoiceTypeCode name="'.$type.'">'.$code.'</cbc:InvoiceTypeCode>';
        $o .= '<cbc:DocumentCurrencyCode>SAR</cbc:DocumentCurrencyCode><cbc:TaxCurrencyCode>SAR</cbc:TaxCurrencyCode>';
        if ($credit) {
            $o .= '<cac:BillingReference><cac:InvoiceDocumentReference><cbc:ID>'.$x($invoice->number).'</cbc:ID></cac:InvoiceDocumentReference></cac:BillingReference>';
        }
        $o .= '<cac:AdditionalDocumentReference><cbc:ID>ICV</cbc:ID><cbc:UUID>'.$icv.'</cbc:UUID></cac:AdditionalDocumentReference>';
        $o .= '<cac:AdditionalDocumentReference><cbc:ID>PIH</cbc:ID><cac:Attachment><cbc:EmbeddedDocumentBinaryObject mimeCode="text/plain">'.$x($previousHash).'</cbc:EmbeddedDocumentBinaryObject></cac:Attachment></cac:AdditionalDocumentReference>';
        $o .= '<cac:AdditionalDocumentReference><cbc:ID>QR</cbc:ID><cac:Attachment><cbc:EmbeddedDocumentBinaryObject mimeCode="text/plain">QR</cbc:EmbeddedDocumentBinaryObject></cac:Attachment></cac:AdditionalDocumentReference>';
        $o .= '<cac:Signature><cbc:ID>urn:oasis:names:specification:ubl:signature:Invoice</cbc:ID><cbc:SignatureMethod>urn:oasis:names:specification:ubl:dsig:enveloped:xades</cbc:SignatureMethod></cac:Signature>';

        $o .= '<cac:AccountingSupplierParty><cac:Party>';
        $o .= '<cac:PartyIdentification><cbc:ID schemeID="CRN">'.$x($seller['crn']).'</cbc:ID></cac:PartyIdentification>';
        $o .= $this->address($x, $seller['street'], $seller['building_number'], $seller['additional_number'], $seller['city'], $seller['postal_code'], $seller['district'], $seller['region'] ?? '', 'SA');
        $o .= '<cac:PartyTaxScheme><cbc:CompanyID>'.$x($vatNumber).'</cbc:CompanyID><cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme></cac:PartyTaxScheme>';
        $o .= '<cac:PartyLegalEntity><cbc:RegistrationName>'.$x($company->name).'</cbc:RegistrationName></cac:PartyLegalEntity>';
        $o .= '</cac:Party></cac:AccountingSupplierParty>';

        $o .= '<cac:AccountingCustomerParty>';
        if ($business) {
            $o .= '<cac:Party>';
            if (blank($partner->vat_number)) {
                $o .= '<cac:PartyIdentification><cbc:ID schemeID="'.$x($partner->id_scheme).'">'.$x($partner->id_number).'</cbc:ID></cac:PartyIdentification>';
            }
            $o .= $this->address($x, $partner->street, $partner->building_number, $partner->additional_number, $partner->city, $partner->postal_code, $partner->district, $partner->region ?? '', $partner->country ?: 'SA');
            if (filled($partner->vat_number)) {
                $o .= '<cac:PartyTaxScheme><cbc:CompanyID>'.$x($partner->vat_number).'</cbc:CompanyID><cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme></cac:PartyTaxScheme>';
            }
            $o .= '<cac:PartyLegalEntity><cbc:RegistrationName>'.$x($partner->name).'</cbc:RegistrationName></cac:PartyLegalEntity></cac:Party>';        } else {
            $o .= '<cac:Party><cac:PartyLegalEntity><cbc:RegistrationName>'.$x($partner->name).'</cbc:RegistrationName></cac:PartyLegalEntity></cac:Party>';
        }
        $o .= '</cac:AccountingCustomerParty>';

        $o .= '<cac:Delivery><cbc:ActualDeliveryDate>'.$date.'</cbc:ActualDeliveryDate></cac:Delivery>';
        $o .= '<cac:PaymentMeans><cbc:PaymentMeansCode>10</cbc:PaymentMeansCode>'.($credit ? '<cbc:InstructionNote>'.$x($doc->reason).'</cbc:InstructionNote>' : '').'</cac:PaymentMeans>';

        $o .= '<cac:TaxTotal>'.$money('TaxAmount', $tax).'</cac:TaxTotal>';
        $o .= '<cac:TaxTotal>'.$money('TaxAmount', $tax);
        foreach (['S' => $rate, 'Z' => '0.00', 'E' => '0.00'] as $cat => $pct) {
            if (Money::cmp($net[$cat], 0) === 0 && ! ($cat === 'S' && Money::cmp($tax, 0) > 0)) {
                continue;
            }
            $o .= '<cac:TaxSubtotal>'.$money('TaxableAmount', $net[$cat]).$money('TaxAmount', $cat === 'S' ? $tax : '0.00');
            $o .= $this->category($x, $cat, $pct, false).'</cac:TaxSubtotal>';
        }
        $o .= '</cac:TaxTotal>';

        $o .= '<cac:LegalMonetaryTotal>'.$money('LineExtensionAmount', $sub).$money('TaxExclusiveAmount', $sub).$money('TaxInclusiveAmount', $total)
            .$money('AllowanceTotalAmount', '0.00').$money('PrepaidAmount', '0.00').$money('PayableAmount', $total).'</cac:LegalMonetaryTotal>';

        foreach ($lines as $i => $l) {
            $lineTax = $l['cat'] === 'S' ? $l['tax'] : '0.00';
            $o .= '<cac:InvoiceLine><cbc:ID>'.($i + 1).'</cbc:ID><cbc:InvoicedQuantity unitCode="'.$l['unit'].'">'.$l['qty'].'</cbc:InvoicedQuantity>'.$money('LineExtensionAmount', $l['net']);
            $o .= '<cac:TaxTotal>'.$money('TaxAmount', $lineTax).$money('RoundingAmount', Money::add($l['net'], $lineTax)).'</cac:TaxTotal>';
            $o .= '<cac:Item><cbc:Name>'.$x($l['name']).'</cbc:Name>'.$this->category($x, $l['cat'], $l['cat'] === 'S' ? $rate : '0.00', true).'</cac:Item>';
            $o .= '<cac:Price>'.$money('PriceAmount', $l['price']).'</cac:Price></cac:InvoiceLine>';
        }

        return $o.'</Invoice>';
    }

    private function address(callable $x, string $street, string $building, string $plot, string $city, string $postal, string $district, string $region, string $country): string
    {
        return '<cac:PostalAddress><cbc:StreetName>'.$x($street).'</cbc:StreetName><cbc:BuildingNumber>'.$x($building).'</cbc:BuildingNumber><cbc:PlotIdentification>'.$x($plot).'</cbc:PlotIdentification>'
            .'<cbc:CitySubdivisionName>'.$x($district).'</cbc:CitySubdivisionName><cbc:CityName>'.$x($city).'</cbc:CityName><cbc:PostalZone>'.$x($postal).'</cbc:PostalZone>'
            .($region !== '' ? '<cbc:CountrySubentity>'.$x($region).'</cbc:CountrySubentity>' : '')
            .'<cac:Country><cbc:IdentificationCode>'.$x($country).'</cbc:IdentificationCode></cac:Country></cac:PostalAddress>';
    }

    /** The VAT category block: a subtotal's TaxCategory, or an item's ClassifiedTaxCategory. Z and E need a reason code and text. */
    private function category(callable $x, string $cat, string $percent, bool $item): string
    {
        $tag = $item ? 'cac:ClassifiedTaxCategory' : 'cac:TaxCategory';
        $reason = '';
        if ($cat !== 'S') {
            [$rc, $rt] = config($cat === 'Z' ? 'erp.zatca.zero_reason' : 'erp.zatca.exempt_reason');
            $reason = '<cbc:TaxExemptionReasonCode>'.$x($rc).'</cbc:TaxExemptionReasonCode><cbc:TaxExemptionReason>'.$x($rt).'</cbc:TaxExemptionReason>';
        }
        $scheme = '<cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme>';

        return "<{$tag}><cbc:ID>{$cat}</cbc:ID><cbc:Percent>".Money::round($percent).'</cbc:Percent>'.($item ? $scheme : $reason.$scheme)."</{$tag}>";
    }

    private function invoiceLines(Invoice $invoice, string $rate): array
    {
        $out = [];
        foreach ($invoice->salesOrder->lines()->with('product')->get() as $l) {
            $cat = match ($l->product->tax_category) {'zero' => 'Z', 'exempt' => 'E', default => 'S'};
            $net = Money::round($l->line_total);
            $out[] = ['name' => $l->product->name, 'qty' => number_format((float) $l->quantity, 3, '.', ''), 'unit' => self::UNITS[strtolower($l->product->unit)] ?? 'PCE',
                'price' => Money::round($l->unit_price), 'net' => $net, 'cat' => $cat, 'tax' => $cat === 'S' ? Money::mul($net, Money::div($rate, 100, 6)) : '0.00'];
        }

        return $out;
    }

    /** One line per VAT category present on the original invoice; the credited amount is shared in proportion, the last category takes the remainder. */
    private function creditLines(CreditNote $note, Invoice $invoice, string $rate): array
    {
        $cats = ['Z' => Money::round($invoice->zero_rated_net), 'E' => Money::round($invoice->exempt_net)];
        $cats = ['S' => Money::sub($invoice->subtotal, Money::add($cats['Z'], $cats['E']))] + $cats;
        $cats = array_filter($cats, fn ($v) => Money::cmp($v, 0) > 0);

        $left = Money::round($note->subtotal);
        $out = [];
        foreach ($cats as $cat => $catNet) {
            $net = $cat === array_key_last($cats) ? $left : Money::round(Money::mul($note->subtotal, Money::div($catNet, $invoice->subtotal, 8), 2));
            $left = Money::sub($left, $net);
            $out[] = ['name' => 'Credit for '.$invoice->number.' ('.['S' => 'standard-rated', 'Z' => 'zero-rated', 'E' => 'exempt'][$cat].' supplies)', 'qty' => '1.000', 'unit' => 'PCE',
                'price' => $net, 'net' => $net, 'cat' => $cat, 'tax' => $cat === 'S' ? $note->tax : '0.00'];
        }

        return $out;
    }

    private function checkBuyer($partner, bool $business): void
    {
        if (! $business) {
            return;
        }
        foreach (['street' => 'street', 'building_number' => 'building number', 'additional_number' => 'additional number', 'city' => 'city', 'district' => 'district', 'region' => 'region', 'postal_code' => 'postal code'] as $f => $label) {
            if (blank($partner->{$f})) {
                throw new DomainException("{$partner->name}: the {$label} is missing. A tax invoice to a business needs a full address.");
            }
        }
        if (blank($partner->vat_number) && (blank($partner->id_scheme) || blank($partner->id_number))) {
            throw new DomainException("{$partner->name}: enter a VAT number, or another ID type and number.");
        }
    }
}
