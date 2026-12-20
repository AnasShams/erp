<?php

namespace App\Services\Zatca;

use DomainException;

/** Builds the certificate request ZATCA wants: secp256k1 key, SHA-256, the certificate template name and the EGS details as alternative-name attributes. */
class Csr
{
    // shortcut: template names are from ZATCA's public guidance, not from the documents we hold; the sandbox answer to the first CSR confirms them.
    private const TEMPLATE = ['sandbox' => 'TSTZATCA-Code-Signing', 'simulation' => 'PREZATCA-Code-Signing', 'production' => 'ZATCA-Code-Signing'];

    /**
     * @param  array{common_name:string, serial:string, vat:string, unit:string, org:string, invoice_types:string, address:string, industry:string, country?:string}  $f
     * @return array{key:string, csr:string}  PEM key and PEM request
     */
    public function generate(array $f, string $environment): array
    {
        if (! preg_match('/^3\d{13}3$/', $f['vat'])) {
            throw new DomainException('Set the company VAT number first (15 digits, starting and ending with 3).');
        }
        $clean = fn (string $v) => trim(preg_replace('/[\r\n$#"\\\\]+/', ' ', $v));

        $cfg = tempnam(sys_get_temp_dir(), 'csr');
        file_put_contents($cfg, "[req]\ndistinguished_name = dn\nreq_extensions = ext\nprompt = no\n[dn]\n[ext]\n"
            .'1.3.6.1.4.1.311.20.2 = ASN1:PRINTABLESTRING:'.self::TEMPLATE[$environment]."\n"
            ."subjectAltName = dirName:alt\n[alt]\nSN = {$clean($f['serial'])}\nUID = {$f['vat']}\ntitle = {$clean($f['invoice_types'])}\n"
            ."registeredAddress = {$clean($f['address'])}\nbusinessCategory = {$clean($f['industry'])}\n");

        try {
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp256k1']);
            $csr = $key ? openssl_csr_new([
                'countryName' => $f['country'] ?? 'SA', 'organizationalUnitName' => $clean($f['unit']),
                'organizationName' => $clean($f['org']), 'commonName' => $clean($f['common_name']),
            ], $key, ['config' => $cfg, 'req_extensions' => 'ext', 'digest_alg' => 'sha256']) : false;
            if (! $csr || ! openssl_csr_export($csr, $csrPem) || ! openssl_pkey_export($key, $keyPem)) {
                throw new DomainException('The certificate request could not be created: '.openssl_error_string());
            }
        } finally {
            @unlink($cfg);
        }

        return ['key' => $keyPem, 'csr' => $csrPem];
    }
}
