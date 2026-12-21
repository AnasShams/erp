<?php

namespace App\Http\Middleware;

use App\Support\Locale;
use Closure;
use Illuminate\Http\Request;

/** The language is a choice of the browser (cookie), not of the account. shortcut: per-user language needs a users.locale column. */
class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        $chosen = $request->cookie('locale');
        if (is_string($chosen) && array_key_exists($chosen, Locale::SUPPORTED)) {
            app()->setLocale($chosen);
        }

        return $next($request);
    }
}
