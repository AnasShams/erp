<?php

namespace Tests\Feature;

use App\Services\Zatca\InvoiceSigner;
use Carbon\Carbon;
use Tests\TestCase;

/** ZATCA Phase 2, step 3: hash, signature, signed properties and QR. The SDK itself is run by scripts/zatca-validate.sh. */
class EinvoiceSignerTest extends TestCase
{
    private function invoice(string $type = '0200000'): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2" xmlns:ext="urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2">'
            .'<cbc:ID>INV-1</cbc:ID><cbc:IssueDate>2026-12-21</cbc:IssueDate><cbc:IssueTime>10:00:00</cbc:IssueTime><cbc:InvoiceTypeCode name="'.$type.'">388</cbc:InvoiceTypeCode>'
            .'<cac:AdditionalDocumentReference><cbc:ID>QR</cbc:ID><cac:Attachment><cbc:EmbeddedDocumentBinaryObject mimeCode="text/plain">QR</cbc:EmbeddedDocumentBinaryObject></cac:Attachment></cac:AdditionalDocumentReference>'
            .'<cac:Signature><cbc:ID>urn:oasis:names:specification:ubl:signature:Invoice</cbc:ID></cac:Signature>'
            .'<cac:AccountingSupplierParty><cac:Party><cac:PartyTaxScheme><cbc:CompanyID>399999999900003</cbc:CompanyID></cac:PartyTaxScheme><cac:PartyLegalEntity><cbc:RegistrationName>Demo &amp; Co</cbc:RegistrationName></cac:PartyLegalEntity></cac:Party></cac:AccountingSupplierParty>'
            .'<cac:TaxTotal><cbc:TaxAmount currencyID="SAR">15.00</cbc:TaxAmount></cac:TaxTotal><cac:LegalMonetaryTotal><cbc:TaxInclusiveAmount currencyID="SAR">115.00</cbc:TaxInclusiveAmount></cac:LegalMonetaryTotal></Invoice>';
    }

    /** @return array{string,string} a throwaway secp256k1 key (PEM) and a self-signed certificate (base64 DER) */
    private function keys(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp256k1']);
        $csr = openssl_csr_new(['commonName' => 'Test CA'], $key, ['digest_alg' => 'sha256']);
        openssl_x509_export(openssl_csr_sign($csr, null, $key, 30, ['digest_alg' => 'sha256']), $pem);
        openssl_pkey_export($key, $keyPem);

        return [$keyPem, preg_replace('#-----.*?-----|\s#', '', $pem)];
    }

    /** @return array<int,string> */
    private function tags(string $qr): array
    {
        $b = base64_decode($qr);
        for ($i = 0, $t = []; $i < strlen($b); $i += 2 + ord($b[$i + 1])) {
            $t[ord($b[$i])] = substr($b, $i + 2, ord($b[$i + 1]));
        }

        return $t;
    }

    public function test_it_agrees_with_an_invoice_signed_by_the_zatca_sdk(): void
    {
        // Known answer: invoice hash, signature, certificate digest and signed-properties digest all follow the SDK's recipe.
        $this->assertSame([], (new InvoiceSigner)->problems(file_get_contents(base_path('tests/Fixtures/zatca/sdk-signed-invoice.xml'))));
    }

    public function test_a_signed_invoice_checks_out_and_carries_the_qr(): void
    {
        [$key, $cert] = $this->keys();
        $s = new InvoiceSigner;
        $r = $s->sign($this->invoice(), $key, $cert, Carbon::parse('2026-12-21 07:00:00'));

        $this->assertSame([], $s->problems($r['xml']));
        $this->assertSame(44, strlen($r['hash']));
        $t = $this->tags($r['qr']);
        $this->assertSame(['Demo & Co', '399999999900003', '2026-12-21T10:00:00Z', '115.00', '15.00', $r['hash']], [$t[1], $t[2], $t[3], $t[4], $t[5], $t[6]]);
        $this->assertSame(88, strlen($t[7]));                       // SDK layout: public key, then R and S
        $this->assertStringContainsString('>'.$r['qr'].'<', $r['xml']);
        $this->assertStringContainsString('<xades:SigningTime>2026-12-21T07:00:00Z</xades:SigningTime>', $r['xml']);
        $this->assertStringContainsString('CN=Test CA', $r['xml']);
    }

    public function test_changing_anything_after_signing_is_detected(): void
    {
        [$key, $cert] = $this->keys();
        $s = new InvoiceSigner;
        $xml = $s->sign($this->invoice(), $key, $cert, now())['xml'];

        $this->assertNotSame([], $s->problems(str_replace('>115.00<', '>1.00<', $xml)));
    }

    public function test_the_other_qr_layout_puts_the_signature_in_tag_7_and_the_stamp_in_tag_9_for_simplified_only(): void
    {
        [$key, $cert] = $this->keys();
        $s = new InvoiceSigner;
        $s->sdkQrLayout = false;

        $simplified = $this->tags($s->sign($this->invoice('0200000'), $key, $cert, now())['qr']);
        $standard = $this->tags($s->sign($this->invoice('0100000'), $key, $cert, now())['qr']);

        $this->assertSame("\x30", $simplified[7][0]);               // DER signature
        $this->assertSame(88, strlen($simplified[8]));              // public key
        $this->assertArrayHasKey(9, $simplified);
        $this->assertArrayNotHasKey(9, $standard);
    }
}
