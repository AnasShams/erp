<?php

namespace App\Services\Zatca;

use App\Support\ZatcaQr;
use Carbon\CarbonInterface;
use DOMDocument;
use DOMXPath;
use DomainException;

/**
 * ZATCA Phase 2, step 3: hash an unsigned invoice, sign it, add the XAdES block and the QR code.
 * Reproduces what ZATCA's SDK does (checked against its output: same invoice hash, same signed-properties digest).
 * The signature is ECDSA/SHA-256 over the raw 32 byte invoice hash. Digests of the certificate and of the
 * signed properties are, as ZATCA wants them, base64 of the HEX text of the SHA-256.
 */
class InvoiceSigner
{
    /**
     * QR tags 7 to 9. true (default) = what SDK 3.0.8 writes and its validator accepts: 7 public key, 8 and 9 = R and S of the signature.
     * false = the wording of the 2023 Security Standard: 7 signature, 8 public key, 9 CA stamp (simplified only); the SDK validator rejects it.
     * shortcut: not yet known which one the sandbox gateway accepts; step 4 decides, then delete the other.
     */
    public bool $sdkQrLayout = true;

    private const NS = [
        'i' => 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2',
        'cac' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2',
        'cbc' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2',
        'ext' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2',
        'ds' => 'http://www.w3.org/2000/09/xmldsig#',
        'xades' => 'http://uri.etsi.org/01903/v1.3.2#',
    ];

    /** SignedProperties exactly as ZATCA hashes it: this indentation, ds declared on every ds element, DigestMethod self-closed. */
    private const SIGNED_PROPERTIES = <<<'XML'
<xades:SignedProperties xmlns:xades="http://uri.etsi.org/01903/v1.3.2#" Id="xadesSignedProperties">
                                    <xades:SignedSignatureProperties>
                                        <xades:SigningTime>{time}</xades:SigningTime>
                                        <xades:SigningCertificate>
                                            <xades:Cert>
                                                <xades:CertDigest>
                                                    <ds:DigestMethod xmlns:ds="http://www.w3.org/2000/09/xmldsig#" Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/>
                                                    <ds:DigestValue xmlns:ds="http://www.w3.org/2000/09/xmldsig#">{certdigest}</ds:DigestValue>
                                                </xades:CertDigest>
                                                <xades:IssuerSerial>
                                                    <ds:X509IssuerName xmlns:ds="http://www.w3.org/2000/09/xmldsig#">{issuer}</ds:X509IssuerName>
                                                    <ds:X509SerialNumber xmlns:ds="http://www.w3.org/2000/09/xmldsig#">{serial}</ds:X509SerialNumber>
                                                </xades:IssuerSerial>
                                            </xades:Cert>
                                        </xades:SigningCertificate>
                                    </xades:SignedSignatureProperties>
                                </xades:SignedProperties>
XML;

    /**
     * @param  string  $xml  unsigned invoice from InvoiceXml
     * @param  string  $privateKeyPem  EC (secp256k1) private key
     * @param  string  $certificate  the certificate as base64 DER, without PEM header lines
     * @return array{xml:string, hash:string, qr:string}  hash is the base64 invoice hash (the next invoice's PIH)
     */
    public function sign(string $xml, string $privateKeyPem, string $certificate, CarbonInterface $signedAt): array
    {
        $digest = $this->digest($xml);
        $cert = $this->certificate($certificate);

        if (! openssl_sign($digest, $signature, $privateKeyPem, OPENSSL_ALGO_SHA256)) {
            throw new DomainException('The invoice could not be signed with this private key.');
        }

        $props = strtr(self::SIGNED_PROPERTIES, [
            '{time}' => $signedAt->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            '{certdigest}' => base64_encode(hash('sha256', $certificate)),
            '{issuer}' => $cert['issuer'],
            '{serial}' => $cert['serial'],
        ]);
        $hash = base64_encode($digest);
        $block = $this->extensions($hash, base64_encode(hash('sha256', $props)), base64_encode($signature), $certificate,
            str_replace([' xmlns:xades="'.self::NS['xades'].'"', ' xmlns:ds="'.self::NS['ds'].'"'], '', $props));

        $signed = preg_replace('#(<Invoice\b[^>]*>)#', '$1'.strtr($block, ['\\' => '\\\\', '$' => '\\$']), $xml, 1);
        $signed = preg_replace('#(<cbc:ID>QR</cbc:ID><cac:Attachment><cbc:EmbeddedDocumentBinaryObject mimeCode="text/plain">)QR(</)#',
            '${1}'.($qr = $this->qr($xml, $hash, $signature, $cert)).'${2}', $signed, 1);

        if ($this->digest($signed) !== $digest) {
            throw new DomainException('Signing changed the invoice content; refusing to continue.');
        }

        return ['xml' => $signed, 'hash' => $hash, 'qr' => $qr];
    }

    /** Checks a signed invoice by itself (no ZATCA call). Returns problems; an empty list means it is consistent. */
    public function problems(string $signedXml): array
    {
        $x = $this->xpath($signedXml);
        $problems = [];
        $hash = base64_decode($x->evaluate('string(//ds:Reference[@Id="invoiceSignedData"]/ds:DigestValue)'));
        if ($hash !== $this->digest($signedXml)) {
            $problems[] = 'invoice hash does not match the content';
        }
        $certB64 = trim($x->evaluate('string(//ds:X509Certificate)'));
        $pem = "-----BEGIN CERTIFICATE-----\n".chunk_split($certB64, 64, "\n")."-----END CERTIFICATE-----\n";
        if (openssl_verify($hash, base64_decode($x->evaluate('string(//ds:SignatureValue)')), $pem, OPENSSL_ALGO_SHA256) !== 1) {
            $problems[] = 'signature does not verify with the embedded certificate';
        }
        $props = strtr(self::SIGNED_PROPERTIES, [
            '{time}' => $x->evaluate('string(//xades:SigningTime)'),
            '{certdigest}' => $x->evaluate('string(//xades:CertDigest/ds:DigestValue)'),
            '{issuer}' => $x->evaluate('string(//ds:X509IssuerName)'),
            '{serial}' => $x->evaluate('string(//ds:X509SerialNumber)'),
        ]);
        if ($x->evaluate('string(//ds:Reference[@URI="#xadesSignedProperties"]/ds:DigestValue)') !== base64_encode(hash('sha256', $props))) {
            $problems[] = 'signed properties digest does not match';
        }
        if ($x->evaluate('string(//xades:CertDigest/ds:DigestValue)') !== base64_encode(hash('sha256', $certB64))) {
            $problems[] = 'certificate digest does not match';
        }

        return $problems;
    }

    /** Raw SHA-256 of the invoice with the signature block, cac:Signature and the QR reference taken out, canonicalised. */
    public function digest(string $xml): string
    {
        $d = new DOMDocument;
        $d->preserveWhiteSpace = true;
        $d->loadXML($xml);
        $x = $this->xpath($xml, $d);
        foreach (iterator_to_array($x->query('//ext:UBLExtensions | //cac:Signature | //cac:AdditionalDocumentReference[cbc:ID="QR"]')) as $n) {
            $n->parentNode->removeChild($n);
        }

        // shortcut: PHP has only C14N 1.0; it equals 1.1 for invoices without xml: attributes (ours has none). Add 1.1 if that ever changes.
        return hash('sha256', $d->C14N(), true);
    }

    private function xpath(string $xml, ?DOMDocument $d = null): DOMXPath
    {
        if (! $d) {
            $d = new DOMDocument;
            $d->preserveWhiteSpace = true;
            $d->loadXML($xml);
        }
        $x = new DOMXPath($d);
        foreach (self::NS as $p => $u) {
            $x->registerNamespace($p, $u);
        }

        return $x;
    }

    /** @return array{issuer:string, serial:string, publicKey:string, stamp:string} */
    private function certificate(string $b64): array
    {
        $pem = "-----BEGIN CERTIFICATE-----\n".chunk_split($b64, 64, "\n")."-----END CERTIFICATE-----\n";
        $p = openssl_x509_parse($pem);
        $key = openssl_pkey_get_public($pem);
        if (! $p || ! $key) {
            throw new DomainException('The certificate could not be read.');
        }

        // The issuer is written the way ZATCA does: last part first (CN=..., DC=extgazt, DC=gov, DC=local).
        // shortcut: relies on the array order PHP gives for ZATCA's issuer names (DC parts, then CN); recheck if a CA with another layout appears.
        $parts = [];
        foreach (array_reverse($p['issuer'], true) as $name => $values) {
            foreach (array_reverse((array) $values) as $v) {
                $parts[] = $name.'='.$v;
            }
        }
        $serial = '0';
        foreach (str_split(ltrim($p['serialNumberHex'], '0x') ?: '0') as $c) {
            $serial = bcadd(bcmul($serial, '16'), (string) hexdec($c));
        }
        $spki = base64_decode(preg_replace('#-----.*?-----|\s#', '', openssl_pkey_get_details($key)['key']));

        return ['issuer' => implode(', ', $parts), 'serial' => $serial, 'publicKey' => $spki, 'stamp' => $this->certificateSignature(base64_decode($b64))];
    }

    /** The CA's signature on the certificate: the BIT STRING that ends the certificate (DER). */
    private function certificateSignature(string $der): string
    {
        $pos = 0;
        $read = function () use ($der, &$pos): array {
            $tag = ord($der[$pos++]);
            $len = ord($der[$pos++]);
            if ($len & 0x80) {
                $n = $len & 0x7F;
                $len = 0;
                while ($n--) {
                    $len = ($len << 8) | ord($der[$pos++]);
                }
            }

            return [$tag, $len];
        };
        $read();                                   // outer SEQUENCE
        for ($i = 0; $i < 3; $i++) {               // tbsCertificate, signatureAlgorithm, signatureValue
            [$tag, $len] = $read();
            if ($i === 2) {
                return substr($der, $pos + 1, $len - 1);   // drop the "unused bits" byte
            }
            $pos += $len;
        }

        throw new DomainException('The certificate could not be read.');
    }

    private function qr(string $xml, string $hash, string $signature, array $cert): string
    {
        $x = $this->xpath($xml);
        $f = [
            1 => $x->evaluate('string(//cac:AccountingSupplierParty//cac:PartyLegalEntity/cbc:RegistrationName)'),
            2 => $x->evaluate('string(//cac:AccountingSupplierParty//cac:PartyTaxScheme/cbc:CompanyID)'),
            3 => $x->evaluate('string(/i:Invoice/cbc:IssueDate)').'T'.$x->evaluate('string(/i:Invoice/cbc:IssueTime)').'Z',
            4 => $x->evaluate('string(//cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount)'),
            5 => $x->evaluate('string((/i:Invoice/cac:TaxTotal)[1]/cbc:TaxAmount)'),
            6 => $hash,
        ];
        if ($this->sdkQrLayout) {
            [$r, $s] = $this->rs($signature);
            $f += [7 => $cert['publicKey'], 8 => $r, 9 => $s];
        } else {
            $f += [7 => $signature, 8 => $cert['publicKey']];
            if (str_starts_with($x->evaluate('string(//cbc:InvoiceTypeCode/@name)'), '02')) {
                $f[9] = $cert['stamp'];    // simplified invoices only
            }
        }

        return ZatcaQr::tlv($f);
    }

    /** Splits a DER ECDSA signature into its two numbers, R and S. @return array{string,string} */
    private function rs(string $der): array
    {
        $pos = 3;                                   // 30 len 02
        $rl = ord($der[$pos++]);
        $r = substr($der, $pos, $rl);
        $pos += $rl + 1;                            // skip 02
        $sl = ord($der[$pos++]);
        $s = substr($der, $pos, $sl);

        return [$r, $s];   // as in the DER integer, leading 00 included: the SDK compares them as signed numbers
    }

    private function extensions(string $hash, string $propsDigest, string $signature, string $cert, string $props): string
    {
        $ds = self::NS['ds'];

        return '<ext:UBLExtensions><ext:UBLExtension><ext:ExtensionURI>urn:oasis:names:specification:ubl:dsig:enveloped:xades</ext:ExtensionURI><ext:ExtensionContent>'
            .'<sig:UBLDocumentSignatures xmlns:sig="urn:oasis:names:specification:ubl:schema:xsd:CommonSignatureComponents-2" xmlns:sac="urn:oasis:names:specification:ubl:schema:xsd:SignatureAggregateComponents-2" xmlns:sbc="urn:oasis:names:specification:ubl:schema:xsd:SignatureBasicComponents-2">'
            .'<sac:SignatureInformation><cbc:ID>urn:oasis:names:specification:ubl:signature:1</cbc:ID><sbc:ReferencedSignatureID>urn:oasis:names:specification:ubl:signature:Invoice</sbc:ReferencedSignatureID>'
            .'<ds:Signature xmlns:ds="'.$ds.'" Id="signature"><ds:SignedInfo>'
            .'<ds:CanonicalizationMethod Algorithm="http://www.w3.org/2006/12/xml-c14n11"/><ds:SignatureMethod Algorithm="http://www.w3.org/2001/04/xmldsig-more#ecdsa-sha256"/>'
            .'<ds:Reference Id="invoiceSignedData" URI=""><ds:Transforms>'
            .'<ds:Transform Algorithm="http://www.w3.org/TR/1999/REC-xpath-19991116"><ds:XPath>not(//ancestor-or-self::ext:UBLExtensions)</ds:XPath></ds:Transform>'
            .'<ds:Transform Algorithm="http://www.w3.org/TR/1999/REC-xpath-19991116"><ds:XPath>not(//ancestor-or-self::cac:Signature)</ds:XPath></ds:Transform>'
            .'<ds:Transform Algorithm="http://www.w3.org/TR/1999/REC-xpath-19991116"><ds:XPath>not(//ancestor-or-self::cac:AdditionalDocumentReference[cbc:ID=\'QR\'])</ds:XPath></ds:Transform>'
            .'<ds:Transform Algorithm="http://www.w3.org/2006/12/xml-c14n11"/></ds:Transforms>'
            .'<ds:DigestMethod Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/><ds:DigestValue>'.$hash.'</ds:DigestValue></ds:Reference>'
            .'<ds:Reference Type="http://www.w3.org/2000/09/xmldsig#SignatureProperties" URI="#xadesSignedProperties"><ds:DigestMethod Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/><ds:DigestValue>'.$propsDigest.'</ds:DigestValue></ds:Reference>'
            .'</ds:SignedInfo><ds:SignatureValue>'.$signature.'</ds:SignatureValue>'
            .'<ds:KeyInfo><ds:X509Data><ds:X509Certificate>'.$cert.'</ds:X509Certificate></ds:X509Data></ds:KeyInfo>'
            .'<ds:Object><xades:QualifyingProperties xmlns:xades="'.self::NS['xades'].'" Target="signature">'.$props.'</xades:QualifyingProperties></ds:Object>'
            .'</ds:Signature></sac:SignatureInformation></sig:UBLDocumentSignatures></ext:ExtensionContent></ext:UBLExtension></ext:UBLExtensions>';
    }
}
