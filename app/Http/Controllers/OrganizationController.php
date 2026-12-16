<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateOrganizationRequest;
use App\Models\AuditEvent;
use App\Models\OrganizationDomain;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Services\Audit;
use App\Services\AuditLog;
use App\Services\StorageUsage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Image;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Settings of the organization the admin is currently working in. */
final class OrganizationController
{
    public function show(Request $request, string $section = 'general'): Response
    {
        $user = $request->user() ?? abort(403);
        $organization = $user->currentOrganization();
        Gate::authorize('update', $organization);
        $filters = AuditLog::filters($request);
        $events = fn (): Builder => AuditLog::apply(AuditEvent::query()->where('organization_id', $organization->id), $filters);

        return Inertia::render('organization/settings', [
            'section' => $section,
            'organization' => [...$organization->only(['id', 'name']), 'logo_url' => $organization->logoUrl()],
            'branding' => $section !== 'branding' ? null : [
                ...$organization->only(['brand_color', 'welcome_message', 'footer_text', 'footer_url']),
                'wordmark_url' => $organization->wordmarkUrl(),
            ],
            'members' => $section !== 'members' ? [] : $organization->users()->select(['users.*', 'organization_user.role as role'])->orderBy('name')->get()
                ->map(fn (User $member): array => [...$member->only(['id', 'name', 'email']), 'avatar_url' => $member->avatarUrl(), 'role' => $member->getAttribute('role')]),
            'invitations' => $section !== 'members' ? [] : $organization->invitations()->with('inviter:id,name')->latest()->get()
                ->map(fn (OrganizationInvitation $invitation): array => [
                    ...$invitation->only(['id', 'email', 'role']),
                    'invited_by' => $invitation->invited_by === $user->id ? 'you' : $invitation->inviter?->name,
                    'expires_at' => $invitation->expires_at->toIso8601String(),
                    'expired' => $invitation->expires_at->isPast(),
                ]),
            'domains' => $section !== 'domains' ? [] : $organization->domains()->orderBy('domain')->get()
                ->map(fn (OrganizationDomain $domain): array => [
                    ...$domain->only(['id', 'domain']),
                    'members_count' => $organization->users()->where('email', 'like', '%@'.$domain->domain)->count(),
                ]),
            'storage' => $section !== 'storage' ? null : StorageUsage::forOrganization($organization, $user),
            'audit' => $section !== 'audit' ? null : fn (): array => [
                'filters' => $filters,
                'people' => AuditLog::people($organization, $user),
                'categories' => AuditLog::categories(),
                'periods' => AuditLog::periods(),
                'period_label' => AuditLog::periodLabel($filters),
                'total' => $events()->count(),
            ],
            'events' => $section !== 'audit' ? null : AuditLog::scroll($events(), fn (AuditEvent $event, Collection $members): array => AuditLog::present($event, $user, $members), $organization),
        ]);
    }

    public function update(UpdateOrganizationRequest $request): RedirectResponse
    {
        $organization = ($request->user() ?? abort(403))->currentOrganization();
        $oldPath = $organization->logo_path;
        $logo = $request->file('logo');

        if ($logo instanceof UploadedFile) {
            try {
                $path = Image::fromUpload($logo)->orient()->cover(256, 256)->toWebp()->quality(80)->store('logos');
            } catch (Throwable $throwable) {
                report($throwable);
                $path = false;
            }

            if ($path === false) {
                throw ValidationException::withMessages(['logo' => __('The logo could not be saved. Please try another image.')]);
            }

            $organization->forceFill(['logo_path' => $path]);
        } elseif ($request->boolean('remove_logo')) {
            $organization->forceFill(['logo_path' => null]);
        }

        $oldName = $organization->name;
        $organization->fill(['name' => $request->string('name')->toString()])->save();

        if ($oldName !== $organization->name) {
            Audit::event('organization.renamed')->on($organization)->changes(['Name' => [$oldName, $organization->name]])->log();
        }

        if ($oldPath !== $organization->logo_path) {
            $action = match (true) {
                $oldPath === null => 'Added',
                $organization->logo_path === null => 'Removed',
                default => 'Replaced',
            };
            Audit::event('organization.logo_changed')->on($organization)->with(['action' => $action])->log();
        }

        // The route runs in a transaction; a rolled-back save must still find its old file.
        if ($oldPath !== null && $oldPath !== $organization->logo_path) {
            DB::afterCommit(fn (): bool => Storage::delete($oldPath));
        }

        Inertia::flash('toast', ['title' => __('Organization updated')]);

        return back();
    }
}
