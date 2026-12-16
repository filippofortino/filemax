<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Drop;
use App\Models\DropHandleHold;
use App\Models\Organization;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class UpdateDropLink
{
    public function __construct(private CheckDropHandle $check) {}

    /**
     * The link's settings as the audit log shows them, before and after a save.
     *
     * @return array<string, string|bool|null>
     */
    public static function settings(Drop $link): array
    {
        $types = [...($link->file_types ?? []), ...array_map(fn (string $extension): string => '.'.$extension, $link->extensions ?? [])];

        return [
            'Address' => $link->handle === null ? null : Str::after((string) $link->linkUrl(), '://'),
            'Uploads go to' => Organization::query()->find($link->organization_id)?->name,
            'Title' => $link->title,
            'Instructions' => $link->instructions,
            'Keep uploads for' => Audit::count($link->keep_days, 'day'),
            'Largest file' => $link->max_file_size === null ? 'No limit' : Audit::bytes($link->max_file_size),
            'Largest upload' => $link->max_submission_size === null ? 'No limit' : Audit::bytes($link->max_submission_size),
            'File types' => $types === [] ? 'Any' : implode(', ', $types),
            'Ask senders for an email code' => $link->require_email_code,
            'Uploads a day, from everyone' => (string) $link->daily_limit,
            'Uploads a day, from each sender' => (string) $link->sender_daily_limit,
            'Email me about each upload' => $link->notify_each_upload,
        ];
    }

    /** @param array{handle: string, organization_id: string, title: string, instructions?: ?string, keep_days: int, max_file_size?: ?int, max_submission_size?: ?int, file_types?: list<string>, extensions?: list<string>, require_email_code: bool, daily_limit: int, sender_daily_limit: int, notify_each_upload: bool} $data */
    public function handle(Drop $link, array $data, ?Organization $organization = null): Drop
    {
        try {
            $this->check->claim($data['handle'], $link->user, function () use ($link, $data, $organization): Drop {
                // Lock the owner like member removal does, and read the link again: a turn-off or rename may have landed since it was loaded.
                $user = User::query()->lockForUpdate()->findOrFail($link->user_id);
                $link = Drop::query()->lockForUpdate()->find($link->id);
                // Given an organization, a link that has moved out of it since it was loaded looks missing.
                abort_if($link === null || $link->closed_at !== null || ($organization instanceof Organization && $link->organization_id !== $organization->id), 404);
                if (! $user->organizations()->whereKey($data['organization_id'])->exists()) {
                    throw ValidationException::withMessages(['organization_id' => __('Pick an organization you belong to.')]);
                }
                if ($link->handle !== $data['handle']) {
                    $this->check->ensureCanHoldAnother($user, $data['handle']);
                }

                return $this->save($link, $data);
            });

            // The write went to a copy read under lock; the caller's instance (and any relation caching it) should show it too.
            return $link->refresh();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['handle' => __('Someone already uses :handle.', ['handle' => $data['handle']])]);
        }
    }

    /** @param array{handle: string, organization_id: string, title: string, instructions?: ?string, keep_days: int, max_file_size?: ?int, max_submission_size?: ?int, file_types?: list<string>, extensions?: list<string>, require_email_code: bool, daily_limit: int, sender_daily_limit: int, notify_each_upload: bool} $data */
    private function save(Drop $link, array $data): Drop
    {
        $oldHandle = $link->handle;

        if ($oldHandle !== $data['handle']) {
            DropHandleHold::query()->where('handle', $data['handle'])
                ->where(fn ($hold) => $hold->where('expires_at', '<=', now())->orWhere('user_id', $link->user_id))
                ->delete();

            DropHandleHold::query()->updateOrCreate(
                ['handle' => $oldHandle],
                ['user_id' => $link->user_id, 'drop_id' => $link->id, 'expires_at' => now()->addDays(90)],
            );
        }

        $before = self::settings($link);
        $link->update([
            'organization_id' => $data['organization_id'],
            'handle' => $data['handle'],
            'title' => $data['title'],
            'instructions' => $data['instructions'] ?? null,
            'keep_days' => $data['keep_days'],
            'max_file_size' => $data['max_file_size'] ?? null,
            'max_submission_size' => $data['max_submission_size'] ?? null,
            'file_types' => $data['file_types'] ?? [],
            'extensions' => $data['extensions'] ?? [],
            'require_email_code' => $data['require_email_code'],
            'daily_limit' => $data['daily_limit'],
            'sender_daily_limit' => $data['sender_daily_limit'],
            'notify_each_upload' => $data['notify_each_upload'],
        ]);

        $changes = [];
        foreach (self::settings($link) as $name => $after) {
            $changes[$name] = [$before[$name], $after];
        }

        $audit = Audit::event('droplink.updated')->on($link)->changes($changes);
        if ($audit->changed() > 0) {
            $audit->with(['settings' => Audit::count($audit->changed(), 'setting')])->log();
        }

        return $link;
    }
}
