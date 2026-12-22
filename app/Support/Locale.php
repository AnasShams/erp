<?php

namespace App\Support;

/** The languages the screens come in. Arabic reads right to left. */
class Locale
{
    public const SUPPORTED = ['en' => 'English', 'ar' => 'العربية'];

    /** "English / Arabic", for the printed invoice, which goes to customers whatever language the viewer reads. */
    public static function both(string $key, array $replace = []): \Illuminate\Support\HtmlString
    {
        $en = trans($key, $replace, 'en');
        $ar = trans($key, $replace, 'ar');

        // <bdi> keeps the Arabic part from reordering the text and numbers around it.
        return new \Illuminate\Support\HtmlString($en === $ar ? e($en) : e($en).' / <bdi>'.e($ar).'</bdi>');
    }

    public static function dir(): string
    {
        return app()->getLocale() === 'ar' ? 'rtl' : 'ltr';
    }
}
