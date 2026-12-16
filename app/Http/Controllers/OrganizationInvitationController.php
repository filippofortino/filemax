<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrganizationInvitationsRequest;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Notifications\OrganizationInvite;
use App\Services\Audit;
use App\Services\Expirations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;

final class OrganizationInvitationController
{
    public function store(StoreOrganizationInvitationsRequest $request, Expirations $expirations): RedirectResponse
    {
        $user = $request->user() ?? abort(403);
        $organization = $user->currentOrganization();
        /** @var array{emails: list<string>, role: string} $data */
        $data = $request->validated();
        /** @var list<string> $members */
        $members = $organization->users()->whereIn('email', $data['emails'])->pluck('email')->all();
        $emails = array_values(array_diff($data['emails'], $members));

        foreach ($emails as $email) {
            // Inviting someone again replaces their pending invite and restarts its 7 days: record the old deadline first.
            $pending = $organization->invitations()->firstWhere('email', $email);
            if ($pending !== null) {
                $expirations->catchUp($pending);
            }
            $invitation = $organization->invitations()->updateOrCreate(['email' => $email], [
                'role' => $data['role'],
                'invited_by' => $user->id,
                'expires_at' => now()->addDays(OrganizationInvitation::VALID_DAYS),
            ]);
            Notification::route('mail', $email)->notify(new OrganizationInvite($invitation)->locale(self::localeFor($email)));
            Audit::event('invite.sent')->on($invitation)->in($organization)
                ->with(['role' => $data['role'] === 'admin' ? 'an Admin' : 'a Member'])
                ->details('The invite works until '.Audit::date($invitation->expires_at))
                ->log();
        }

        $sent = count($emails);
        Inertia::flash('toast', $sent === 0
            ? ['type' => 'error', 'title' => __('No invites sent'), 'description' => __('Everyone you entered is already a member.')]
            : ['title' => trans_choice('Invite sent|:count invites sent', $sent), 'description' => $members === [] ? null : __('People who are already members were skipped.')]);

        return back();
    }

    /** Resends the email and restarts the invite's 7 days. */
    public function update(Request $request, OrganizationInvitation $invitation, Expirations $expirations): RedirectResponse
    {
        $this->organization($request, $invitation);
        DB::transaction(function () use ($invitation, $expirations): void {
            $expirations->catchUp($invitation);
            $invitation->update(['expires_at' => now()->addDays(OrganizationInvitation::VALID_DAYS)]);
            Audit::event('invite.resent')->on($invitation)->details('The invite works until '.Audit::date($invitation->expires_at))->log();
        });
        Notification::route('mail', $invitation->email)->notify(new OrganizationInvite($invitation)->locale(self::localeFor($invitation->email)));

        Inertia::flash('toast', ['title' => __('Invite sent again'), 'description' => __(':email has 7 more days to join.', ['email' => $invitation->email])]);

        return back();
    }

    public function destroy(Request $request, OrganizationInvitation $invitation, Expirations $expirations): RedirectResponse
    {
        $this->organization($request, $invitation);
        DB::transaction(function () use ($invitation, $expirations): void {
            $expirations->catchUp($invitation);
            $invitation->delete();
            Audit::event('invite.cancelled')->on($invitation)->log();
        });

        Inertia::flash('toast', ['title' => __('Invite cancelled'), 'description' => __('The link sent to :email no longer works.', ['email' => $invitation->email])]);

        return back();
    }

    /** Someone who already has an account reads the invite in their language; anyone else in the inviter's. */
    private static function localeFor(string $email): string
    {
        $locale = User::query()->where('email', $email)->value('locale');

        return is_string($locale) ? $locale : app()->getLocale();
    }

    private function organization(Request $request, OrganizationInvitation $invitation): Organization
    {
        $organization = ($request->user() ?? abort(403))->currentOrganization();
        Gate::authorize('update', $organization);
        abort_unless($invitation->organization_id === $organization->id, 404);

        return $organization;
    }
}
