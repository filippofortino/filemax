<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Drop;
use App\Models\DropHandleHold;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

final readonly class UpdateDropLink
{
    public function __construct(private CheckDropHandle $check) {}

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
                    throw ValidationException::withMessages(['organization_id' => 'Pick an organization you belong to.']);
                }
                if ($link->handle !== $data['handle']) {
                    $this->check->ensureCanHoldAnother($user, $data['handle']);
                }

                return $this->save($link, $data);
            });

            // The write went to a copy read under lock; the caller's instance (and any relation caching it) should show it too.
            return $link->refresh();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['handle' => "Someone already uses {$data['handle']}."]);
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

        return $link;
    }
}
