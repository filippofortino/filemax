<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\TurnOffDropLink;
use App\Http\Requests\UpdateOrganizationMemberRequest;
use App\Models\Drop;
use App\Models\Organization;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final class OrganizationMemberController
{
    public function update(UpdateOrganizationMemberRequest $request, User $user): RedirectResponse
    {
        $organization = $this->organization($request, $user);
        $before = $organization->users()->whereKey($user->id)->value('role');
        $role = $request->string('role')->toString();
        $organization->users()->updateExistingPivot($user->id, ['role' => $role]);

        $audit = Audit::event('member.role_changed')->on($user)->in($organization)
            ->changes(['Role' => [is_string($before) ? ucfirst($before) : null, ucfirst($role)]]);
        if ($audit->changed() > 0) {
            $audit->log();
        }

        Inertia::flash('toast', ['title' => __('Role updated')]);

        return back();
    }

    public function destroy(Request $request, User $user, TurnOffDropLink $turnOff): RedirectResponse
    {
        $organization = $this->organization($request, $user);
        Gate::authorize('update', $organization);
        DB::transaction(function () use ($organization, $user, $turnOff): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $organization->users()->detach($user->id);
            $tokens = $user->tokens()->where('organization_id', $organization->id)->count();
            $user->tokens()->where('organization_id', $organization->id)->delete();
            if ($user->current_organization_id === $organization->id) {
                $user->forceFill(['current_organization_id' => null])->save();
            }

            $reason = 'Its owner was removed from the organization';
            $closed = $user->drops()->whereBelongsTo($organization)->whereNull('closed_at')->where('closes_at', '>', now())->get()
                ->filter(fn (Drop $drop): bool => $drop->close($reason))->count();
            // A locking read: under REPEATABLE READ a plain read could miss a link turned on while this waited for the user row.
            $link = $user->dropLink()->lockForUpdate()->first();
            $linkTurnedOff = $link?->organization_id === $organization->id;
            if ($linkTurnedOff) {
                $turnOff->handle($link, reason: $reason);
            }

            $uploads = Transfer::query()->whereBelongsTo($user)->whereBelongsTo($organization)->whereNotNull('drop_id')
                ->where('status', 'uploading')->whereNull('revoked_at')->update(['revoked_at' => now()]);

            Audit::event('member.removed')->on($user)->in($organization)->details(
                $closed === 0 ? null : Audit::count($closed, 'Drop').' closed',
                $linkTurnedOff ? 'Drop link turned off' : null,
                $tokens > 0 ? Audit::count($tokens, 'token').' revoked' : null,
                $uploads > 0 ? Audit::count($uploads, 'upload').' stopped' : null,
            )->log();
        });

        Inertia::flash('toast', ['title' => __('Member removed'), 'description' => __(':name can no longer send as :organization or open its members-only links.', ['name' => $user->name, 'organization' => $organization->name])]);

        return back();
    }

    /** Admins manage everyone but themselves, so an organization always keeps at least one admin. */
    private function organization(Request $request, User $member): Organization
    {
        $admin = $request->user() ?? abort(403);
        $organization = $admin->currentOrganization();
        abort_if($member->is($admin), 403, __('You can’t change your own membership.'));
        abort_unless($organization->hasMember($member), 404);

        return $organization;
    }
}
