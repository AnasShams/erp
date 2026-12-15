<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Platform staff only. "manage" additionally excludes read-only support accounts. A disabled account is signed out at once. */
class EnsurePlatformUser
{
    public function handle(Request $request, Closure $next, ?string $level = null)
    {
        $user = Auth::guard('platform')->user();

        if (! $user || ! $user->is_active || ! $user->mfa_confirmed_at) {
            Auth::guard('platform')->logout();

            return redirect()->route('platform.login');
        }
        abort_if($level === 'manage' && ! $user->canManage(), 403);

        return $next($request);
    }
}
