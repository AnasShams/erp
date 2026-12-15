<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;

/** Self-service signup: a new organisation, its first company and its owner. */
class RegisterController extends Controller
{
    public function show()
    {
        return view('auth.register');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'         => 'required|string|max:255',
            'email'        => 'required|email|max:255',
            'password'     => ['required', 'confirmed', PasswordRule::min(10)],
            'organization' => 'required|string|max:255',
            'company'      => 'required|string|max:255',
        ]);
        $email = strtolower($data['email']);

        if (User::where('email', $email)->exists()) {
            // Same answer as for a new address, so the form cannot be used to find out who has an account.
            Password::sendResetLink(['email' => $email, 'is_active' => true]);
        } else {
            DB::transaction(function () use ($data, $email, $request) {
                $organization = Organization::create(['name' => $data['organization'], 'type' => $request->boolean('is_firm') ? 'firm' : 'business']);
                $user = User::create([
                    'organization_id' => $organization->id, 'name' => $data['name'], 'email' => $email,
                    'password' => $data['password'], 'role' => 'owner', 'is_active' => true,
                ]);
                Company::provision($organization, $data['company'])->users()->attach($user->id);
                $user->sendEmailVerificationNotification();
            });
        }

        return redirect()->route('login')->with('success', 'Check your email. We sent a link to confirm your address (or to reset your password if you already have an account).');
    }
}
