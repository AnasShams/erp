<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\User;
use App\Support\Entitlements;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password as PasswordRule;

/** Invitee side. The link proves control of the mailbox; an existing account must also be signed in. */
class InvitationAcceptController extends Controller
{
    public function show(Request $request, string $token)
    {
        $invitation = Invitation::findByToken($token);
        if (! $invitation?->isUsable()) {
            return response()->view('auth.invitation-invalid', [], 404);
        }

        $existing = User::where('email', $invitation->email)->first();
        if ($existing && ! $this->signedInAs($request, $invitation)) {
            $request->session()->put('url.intended', $request->fullUrl()); // back here after signing in

            return view('auth.invitation', ['invitation' => $invitation, 'mode' => 'sign-in']);
        }

        return view('auth.invitation', ['invitation' => $invitation, 'mode' => $existing ? 'join' : 'new', 'token' => $token]);
    }

    public function accept(Request $request, string $token)
    {
        $invitation = Invitation::findByToken($token);
        abort_unless($invitation?->isUsable(), 404);

        $user = User::where('email', $invitation->email)->first();

        if ($user) {
            abort_unless($this->signedInAs($request, $invitation), 403);
            abort_unless($user->is_active, 403);
        } else {
            $data = $request->validate([
                'name'     => 'required|string|max:255',
                'password' => ['required', 'confirmed', PasswordRule::min(10)],
            ]);
        }

        $data ??= null;

        DB::transaction(function () use ($invitation, &$user, $data) {
            // Locked so two clicks on the same link cannot both succeed.
            $invitation = Invitation::whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            abort_unless($invitation->isUsable(), 404);

            $isMember = $user && Membership::where('user_id', $user->id)->where('organization_id', $invitation->organization_id)->exists();
            abort_if(! $isMember && ! Entitlements::hasRoom($invitation->organization_id, 'max_users'), 403, 'This organisation has reached its plan limit for people. Ask them to make room.');

            if (! $user) {
                $user = User::create([
                    'organization_id' => $invitation->organization_id, 'name' => $data['name'], 'email' => $invitation->email,
                    'password' => $data['password'], 'role' => $invitation->role_key, 'is_active' => true,
                ]);
                $user->forceFill(['email_verified_at' => now()])->save(); // the emailed link proved the address
            }

            Membership::assign($user, $invitation->organization_id, $invitation->role_key);
            foreach (Company::where('organization_id', $invitation->organization_id)->whereIn('id', $invitation->company_ids)->get() as $company) {
                $company->users()->syncWithoutDetaching([$user->id]);
            }
            $invitation->forceFill(['accepted_at' => now()])->save();
        });

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('organization_id', $invitation->organization_id);
        $request->session()->forget('company_id');

        return redirect()->route('dashboard')->with('success', __('Welcome to :name.', ['name' => $invitation->organization->name]));
    }

    private function signedInAs(Request $request, Invitation $invitation): bool
    {
        return $request->user() && strtolower($request->user()->email) === $invitation->email;
    }
}
