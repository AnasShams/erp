<?php

namespace App\Support;

/** The languages the screens come in. Arabic reads right to left. */
class Locale
{
    public const SUPPORTED = ['en' => 'English', 'ar' => 'العربية'];

    public static function dir(): string
    {
        return app()->getLocale() === 'ar' ? 'rtl' : 'ltr';
    }
}
