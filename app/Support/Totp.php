<?php

namespace App\Support;

/** Time-based one-time passwords (RFC 6238, SHA-1, 6 digits, 30 s), the format every authenticator app reads. */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function newSecret(): string
    {
        return static::base32Encode(random_bytes(20));
    }

    public static function uri(string $secret, string $email, string $issuer = 'Practice ERP Platform'): string
    {
        return 'otpauth://totp/'.rawurlencode("{$issuer}:{$email}").'?secret='.$secret.'&issuer='.rawurlencode($issuer);
    }

    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), static::base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

        return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** The time step a code matches (one step of clock drift either way), or null. Callers must not accept a step twice. */
    public static function verify(string $secret, string $code, ?int $now = null): ?int
    {
        $step = intdiv($now ?? now()->timestamp, 30);
        foreach ([0, -1, 1] as $drift) {
            if (hash_equals(static::code($secret, $step + $drift), trim($code))) {
                return $step + $drift;
            }
        }

        return null;
    }

    private static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $b) {
            $bits .= str_pad(decbin(ord($b)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    private static function base32Decode(string $s): string
    {
        $bits = '';
        foreach (str_split(strtoupper($s)) as $c) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
        }

        $bytes = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $bytes .= chr(bindec($byte));
            }
        }

        return $bytes;
    }
}
