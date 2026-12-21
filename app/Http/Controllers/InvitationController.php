<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Invitation;
use App\Models\Membership;
use App\Notifications\InvitationNotification;
use App\Support\Entitlements;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

/** Admin side: invite people by email, resend, revoke. */
class InvitationController extends Controller
{
    private function roles(): array
    {
        return collect(config('erp.roles'))->except('owner')->all();
    }

    public function index(Request $request)
    {
        $org = $request->user()->currentOrganizationId();

        return view('admin.invitations', [
            'invitations' => Invitation::where('organization_id', $org)->latest()->get(),
            'companies'   => Company::where('organization_id', $org)->orderBy('name')->get(),
            'roles'       => $this->roles(),
        ]);
    }

    public function store(Request $request)
    {
        $org = $request->user()->currentOrganizationId();
        $data = $request->validate([
            'email'     => 'required|email|max:255',
            'role'      => ['required', Rule::in(array_keys($this->roles()))],
            'companies' => 'required|array|min:1',
            'companies.*' => [Rule::exists('companies', 'id')->where('organization_id', $org)],
        ]);
        $email = strtolower($data['email']);

        if (Membership::where('organization_id', $org)->whereHas('user', fn ($q) => $q->where('email', $email))->exists()) {
            return back()->withInput()->withErrors(['email' => 'This person is already in your organisation.']);
        }

        // Pending invitations count too, so a plan cannot be overshot by inviting first and accepting later.
        $pending = Invitation::where('organization_id', $org)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->where('email', '!=', $email)->count();
        if (! Entitlements::hasRoom($org, 'max_users', 1 + $pending)) {
            return back()->withInput()->withErrors(['email' => Entitlements::limitMessage($org, 'max_users')]);
        }

        // One open invitation per address: a new one replaces the old.
        Invitation::where('organization_id', $org)->where('email', $email)->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);

        $invitation = Invitation::create([
            'organization_id' => $org, 'email' => $email, 'role_key' => $data['role'],
            'company_ids' => array_values($data['companies']), 'expires_at' => now()->addDays(7), 'invited_by' => $request->user()->id,
        ]);
        $this->send($invitation, $request);

        return back()->with('success', __('Invitation sent to :email.', ['email' => $email]));
    }

    public function resend(Request $request, Invitation $invitation)
    {
        $this->own($request, $invitation);
        abort_if($invitation->accepted_at || $invitation->revoked_at, 422, 'This invitation is closed.');

        $this->send($invitation, $request);

        return back()->with('success', 'Invitation sent again with a fresh link.');
    }

    public function revoke(Request $request, Invitation $invitation)
    {
        $this->own($request, $invitation);
        $invitation->whereKey($invitation->id)->whereNull('accepted_at')->update(['revoked_at' => now()]);

        return back()->with('success', 'Invitation revoked.');
    }

    private function own(Request $request, Invitation $invitation): void
    {
        abort_unless($invitation->organization_id === $request->user()->currentOrganizationId(), 404);
    }

    private function send(Invitation $invitation, Request $request): void
    {
        $token = $invitation->issueToken(); // old links stop working
        Notification::route('mail', $invitation->email)->notify(new InvitationNotification(
            route('invitations.show', $token), $invitation->organization->name, $request->user()->name,
        ));
    }
}
