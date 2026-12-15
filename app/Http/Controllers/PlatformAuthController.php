<?php

namespace App\Http\Controllers;

use App\Models\PlatformAuditLog;
use App\Models\PlatformUser;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/** Platform sign-in: password, then a one-time code from an authenticator app. There is no way in without the second step. */
class PlatformAuthController extends Controller
{
    public function showLogin()
    {
        return view('platform.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required']);
        $key = 'platform-login|'.strtolower($data['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['email' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }

        $user = PlatformUser::where('email', strtolower($data['email']))->first();
        if (! $user || ! $user->is_active || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 60);
            PlatformAuditLog::record('login_failed', null, null, ['email' => $data['email']]);

            return back()->withInput($request->only('email'))->withErrors(['email' => 'Wrong email or password.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put('platform.pending', $user->id);

        return redirect()->route($user->mfa_confirmed_at ? 'platform.challenge' : 'platform.setup');
    }

    public function challenge(Request $request)
    {
        return $this->pending($request)?->mfa_confirmed_at ? view('platform.challenge') : redirect()->route('platform.login');
    }

    public function verify(Request $request)
    {
        $user = $this->pending($request);
        abort_unless($user?->mfa_confirmed_at, 403);
        $request->validate(['code' => 'required|digits:6']);

        $key = 'platform-mfa|'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['code' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }

        $step = Totp::verify($user->mfa_secret, $request->code);
        // A step at or before the last one used is a replay of a code someone already spent.
        if ($step === null || $step <= $user->mfa_last_step) {
            RateLimiter::hit($key, 60);
            PlatformAuditLog::record('mfa_failed', $user);

            return back()->withErrors(['code' => 'That code is not right.']);
        }

        RateLimiter::clear($key);

        return $this->signIn($request, $user, $step, 'login');
    }

    public function setup(Request $request)
    {
        $user = $this->pending($request);
        if (! $user || $user->mfa_confirmed_at) {
            return redirect()->route('platform.login');
        }
        $secret = $request->session()->get('platform.setup_secret') ?? tap(Totp::newSecret(), fn ($s) => $request->session()->put('platform.setup_secret', $s));

        return view('platform.setup', ['secret' => $secret, 'uri' => Totp::uri($secret, $user->email)]);
    }

    public function enrol(Request $request)
    {
        $user = $this->pending($request);
        abort_unless($user && ! $user->mfa_confirmed_at, 403);
        $request->validate(['code' => 'required|digits:6']);

        $secret = $request->session()->get('platform.setup_secret');
        $step = $secret ? Totp::verify($secret, $request->code) : null;
        if ($step === null) {
            return back()->withErrors(['code' => 'That code is not right. Check the app is set to the key shown.']);
        }

        $user->forceFill(['mfa_secret' => $secret, 'mfa_confirmed_at' => now()])->save();
        $request->session()->forget('platform.setup_secret');
        PlatformAuditLog::record('mfa_enrolled', $user);

        return $this->signIn($request, $user, $step, 'login');
    }

    public function logout(Request $request)
    {
        PlatformAuditLog::record('logout', Auth::guard('platform')->user());
        Auth::guard('platform')->logout();
        $request->session()->regenerate();

        return redirect()->route('platform.login');
    }

    private function pending(Request $request): ?PlatformUser
    {
        $id = $request->session()->get('platform.pending');

        return $id ? PlatformUser::where('is_active', true)->find($id) : null;
    }

    private function signIn(Request $request, PlatformUser $user, int $step, string $action)
    {
        $user->forceFill(['mfa_last_step' => $step, 'last_login_at' => now()])->save();
        $request->session()->forget('platform.pending');
        Auth::guard('platform')->login($user);
        $request->session()->regenerate();
        PlatformAuditLog::record($action, $user);

        return redirect()->route('platform.organizations');
    }
}
