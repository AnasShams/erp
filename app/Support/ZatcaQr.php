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

    public static function svg(string $payload): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(180, 1), new SvgImageBackEnd)))->writeString($payload);
    }
}
