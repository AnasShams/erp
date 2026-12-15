<?php

namespace App\Http\Controllers;

use App\Models\Membership;
use App\Models\User;
use App\Support\Entitlements;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        return view('admin.users', ['users' => User::whereHas('memberships', fn ($q) => $q->where('organization_id', auth()->user()->currentOrganizationId()))->orderBy('name')->get()]);
    }

    public function create()
    {
        return view('admin.user-form', ['user' => new User(['role' => 'sales', 'is_active' => true])]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|unique:users,email',
            'role'     => ['required', Rule::in($this->assignableRoles())],
            'password' => 'required|string|min:8',
        ]);
        $data['is_active'] = $request->boolean('is_active');

        $orgId = auth()->user()->currentOrganizationId();
        if (! Entitlements::hasRoom($orgId, 'max_users')) {
            return back()->withInput()->withErrors(['email' => Entitlements::limitMessage($orgId, 'max_users')]);
        }

        // Same organisation as the admin, with access to the company being worked in.
        $user = User::create($data + ['organization_id' => auth()->user()->currentOrganizationId()]);
        $user->forceFill(['email_verified_at' => now()])->save(); // the admin vouches for accounts they create
        $user->companies()->attach(Tenant::id());

        return redirect()->route('users.index')->with('success', 'User created.');
    }

    public function edit(User $user)
    {
        $this->ensureSameOrganization($user);

        return view('admin.user-form', compact('user'));
    }

    public function update(Request $request, User $user)
    {
        $this->ensureSameOrganization($user);

        $data = $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => ['required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'role'     => [$user->role === 'owner' || $user->id === auth()->id() ? 'nullable' : 'required', Rule::in($this->assignableRoles())],
            'password' => 'nullable|string|min:8',
        ]);
        $data['is_active'] = $request->boolean('is_active');

        if (empty($data['password'])) {
            unset($data['password']);
        }

        if ($user->role === 'owner') {
            $data['role'] = 'owner';
        }

        // An admin cannot lock themselves out by changing their own role or disabling themselves.
        if ($user->id === auth()->id()) {
            $data['role'] = $user->role;
            $data['is_active'] = true;
        }

        // The role belongs to the membership in this organisation; users.role only mirrors the home organisation.
        $organizationId = auth()->user()->currentOrganizationId();
        Membership::assign($user, $organizationId, $data['role']);
        if ($user->organization_id !== $organizationId) {
            unset($data['role']);
        }

        $user->update($data);

        return redirect()->route('users.index')->with('success', 'User updated.');
    }

    /** The owner role is given at signup only; an admin can neither hand it out nor take it away. */
    private function assignableRoles(): array
    {
        return array_values(array_diff(array_keys(config('erp.roles')), ['owner']));
    }

    private function ensureSameOrganization(User $user): void
    {
        abort_unless($user->memberships()->where('organization_id', auth()->user()->currentOrganizationId())->exists(), 404);
    }
}
