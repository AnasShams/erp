<?php

namespace App\Http\Middleware;

use App\Models\SupportGrant;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * While a platform staff member is "inside" an organisation, this request is treated as a read-only
 * stand-in user for that organisation. Nothing is stored; the grant is re-checked on every request.
 */
class SupportSession
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->hasSession() || ! ($id = $request->session()->get('support_grant_id'))) {
            return $next($request);
        }

        $staff = Auth::guard('platform')->user();
        $grant = SupportGrant::find($id);
        if (! $staff || ! $staff->is_active || ! $grant?->isLive()) {
            $request->session()->forget(['support_grant_id', 'company_id']);

            return redirect()->route('platform.organizations')->with('error', 'Support access has ended.');
        }

        if ($request->routeIs('support.exit')) {
            return $next($request);
        }
        abort_unless($request->isMethodSafe() || $request->routeIs('company.switch'), 403, 'Support access is read-only.');

        $user = (new User)->forceFill([
            'name' => 'Support: '.$staff->name, 'email' => $staff->email, 'is_active' => true,
            'organization_id' => $grant->organization_id, 'email_verified_at' => now(),
        ]);
        $user->supportGrant = $grant;
        $user->activeOrganizationId = $grant->organization_id;
        Auth::guard('web')->setUser($user);
        $grant->log($staff->id, $request->method().' /'.$request->path());

        return $next($request);
    }
}
