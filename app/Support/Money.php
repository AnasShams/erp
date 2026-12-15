<?php

namespace App\Support;

/**
 * Exact decimal arithmetic on strings (bcmath), so cents never drift like floats do.
 * Amounts are rounded half away from zero to 2 places; unit costs keep 4 places.
 * shortcut: quantities (3 places) are still floats in StockService; switch them here if fractional stock matters.
 */
class Money
{
    public static function s(string|int|float|null $v): string
    {
        return is_float($v) ? number_format($v, 6, '.', '') : (string) ($v ?? '0');
    }

    public static function round(string|int|float|null $v, int $scale = 2): string
    {
        $v = static::s($v);

        return bcadd($v, (bccomp($v, '0', 12) < 0 ? '-' : '').'0.'.str_repeat('0', $scale).'5', $scale);
    }

    public static function add(string|int|float|null $a, string|int|float|null $b, int $scale = 2): string
    {
        return bcadd(static::s($a), static::s($b), $scale);
    }

    public static function sub(string|int|float|null $a, string|int|float|null $b, int $scale = 2): string
    {
        return bcsub(static::s($a), static::s($b), $scale);
    }

    /** a * b, rounded to $scale places. */
    public static function mul(string|int|float|null $a, string|int|float|null $b, int $scale = 2): string
    {
        return static::round(bcmul(static::s($a), static::s($b), 12), $scale);
    }

    /** a / b, rounded to $scale places. */
    public static function div(string|int|float|null $a, string|int|float|null $b, int $scale = 4): string
    {
        return static::round(bcdiv(static::s($a), static::s($b), 12), $scale);
    }

    public static function cmp(string|int|float|null $a, string|int|float|null $b, int $scale = 2): int
    {
        return bccomp(static::s($a), static::s($b), $scale);
    }
}
