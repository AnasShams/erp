<?php

namespace App\Support;

use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** The QR code ZATCA requires on a tax invoice: five fields in tag-length-value form, base64 encoded. */
class ZatcaQr
{
    /** @param string $timestamp ISO 8601, e.g. 2026-12-15T10:30:00Z */
    public static function payload(string $seller, string $vatNumber, string $timestamp, string $total, string $vat): string
    {
        $tlv = '';
        foreach ([1 => $seller, 2 => $vatNumber, 3 => $timestamp, 4 => $total, 5 => $vat] as $tag => $value) {
            $tlv .= chr($tag).chr(strlen($value)).$value;   // length in bytes, so Arabic names count correctly
        }

        return base64_encode($tlv);
    }

    /** The full QR: every field is tag, one length byte, value. Tags 7 to 9 are binary (signature, public key, CA stamp). @param array<int,string> $fields */
    public static function tlv(array $fields): string
    {
        $tlv = '';
        foreach ($fields as $tag => $value) {
            if (strlen($value) > 255) {
                throw new \DomainException("QR field $tag is longer than 255 bytes.");
            }
            $tlv .= chr($tag).chr(strlen($value)).$value;
        }

        return base64_encode($tlv);
    }

    public static function svg(string $payload): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(180, 1), new SvgImageBackEnd)))->writeString($payload);
    }
}
