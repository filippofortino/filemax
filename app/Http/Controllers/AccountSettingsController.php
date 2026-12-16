<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Locale;
use App\Http\Requests\UpdateAccountSettingsRequest;
use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\PersonalAccessToken;
use App\Services\Audit;
use App\Services\AuditLog;
use App\Services\StorageUsage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Passkeys\Passkey;

final class AccountSettingsController
{
    /** Each setting's name in the audit log, as Settings shows it. */
    private const array SETTINGS = [
        'show_name_on_transfers' => 'Show my name and photo',
        'notify_transfer_expiring' => 'Email: transfer about to expire',
        'notify_transfer_downloaded' => 'Email: transfer downloaded',
        'notify_drop_received' => 'Email: files received through a Drop',
    ];

    public function show(Request $request, string $section = 'profile'): Response
    {
        $user = $request->user() ?? abort(403);

        if ($section === 'security') {
            return Inertia::render('account/settings', [
                'section' => $section,
                'passkeys' => $user->passkeys()->latest()->get()
                    ->map(fn (Passkey $passkey): array => [
                        'id' => $passkey->id,
                        'name' => $passkey->name,
                        'created_at' => $passkey->created_at?->toIso8601String(),
                        'last_used_at' => $passkey->last_used_at?->toIso8601String(),
                    ]),
            ]);
        }

        if ($section === 'activity') {
            $filters = AuditLog::filters($request);
            $events = fn (): Builder => AuditLog::apply(AuditEvent::visibleTo($user, $filters['mode']), $filters);

            return Inertia::render('account/settings', [
                'section' => $section,
                'activity' => fn (): array => [
                    'filters' => $filters,
                    'organizations' => $user->organizations()->orderBy('personal', 'desc')->orderBy('name')->get(['organizations.id', 'organizations.name', 'organizations.personal'])
                        ->map(fn (Organization $organization): array => ['id' => $organization->id, 'name' => $organization->personal ? __('Personal') : $organization->name]),
                    'periods' => AuditLog::periods(),
                    'period_label' => AuditLog::periodLabel($filters),
                    'total' => $events()->count(),
                ],
                'events' => AuditLog::scroll($events(), fn (AuditEvent $event): array => AuditLog::present($event, $user)),
            ]);
        }

        if ($section === 'storage') {
            return Inertia::render('account/settings', [
                'section' => $section,
                'storage' => StorageUsage::forMember($user->currentOrganization(), $user),
            ]);
        }

        if ($section === 'tokens') {
            return Inertia::render('account/settings', [
                'section' => $section,
                'tokens' => $user->tokens()->with('organization')->latest()->latest('id')->get()
                    ->map(fn (PersonalAccessToken $token): array => [
                        'id' => $token->id,
                        'name' => $token->name,
                        'organization' => $token->organization->only(['id', 'name', 'personal']) + ['logo_url' => $token->organization->logoUrl()],
                        'access' => $token->can('write') ? 'full' : 'read',
                        'created_at' => $token->created_at->toIso8601String(),
                        'last_used_at' => $token->last_used_at?->toIso8601String(),
                        'expires_at' => $token->expires_at?->toIso8601String(),
                    ]),
            ]);
        }

        return Inertia::render('account/settings', [
            'section' => $section,
            'settings' => $user->settings->only(['show_name_on_transfers', 'notify_transfer_expiring', 'notify_transfer_downloaded', 'notify_drop_received']),
        ]);
    }

    public function update(UpdateAccountSettingsRequest $request): RedirectResponse
    {
        $user = $request->user() ?? abort(403);
        $before = $user->settings;
        $locale = $user->locale;
        $validated = $request->validated();
        $user->update(array_intersect_key($validated, ['locale' => true]));
        $user->setRelation('settings', $user->settings()->updateOrCreate([], array_diff_key($validated, ['locale' => true])));

        $audit = Audit::event('account.settings_changed')->on($user)->in(null);
        foreach (self::SETTINGS as $field => $label) {
            $audit->changes([$label => [$before->getAttribute($field), $user->settings->getAttribute($field)]]);
        }
        $audit->changes(['Language' => [Locale::tryFrom((string) $locale)?->label(), Locale::tryFrom((string) $user->locale)?->label()]]);
        if ($audit->changed() > 0) {
            $audit->log();
        }

        return back();
    }
}
