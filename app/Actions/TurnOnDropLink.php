<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Drop;
use App\Models\DropHandleHold;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;

final readonly class TurnOnDropLink
{
    public function __construct(private CheckDropHandle $check) {}

    /** @param array{handle: string, organization_id: string, title: string, instructions?: ?string, keep_days: int, max_file_size?: ?int, max_submission_size?: ?int, file_types?: list<string>, extensions?: list<string>, require_email_code: bool, daily_limit: int, sender_daily_limit: int, notify_each_upload: bool} $data */
    public function handle(User $user, array $data): Drop
    {
        try {
            return $this->check->claim($data['handle'], $user, function () use ($user, $data): Drop {
                $user = User::query()->lockForUpdate()->findOrFail($user->id);

                if ($user->dropLink()->exists()) {
                    throw new HttpResponseException(to_route('drops.index'));
                }

                // Member removal locks the same row, so a removal that landed after validation is seen here.
                if (! $user->organizations()->whereKey($data['organization_id'])->exists()) {
                    throw ValidationException::withMessages(['organization_id' => __('Pick an organization you belong to.')]);
                }

                // Turning off holds the handle too, so off-and-on under new names counts against the same cap.
                $this->check->ensureCanHoldAnother($user, $data['handle']);

                DropHandleHold::query()->where('handle', $data['handle'])
                    ->where(fn ($hold) => $hold->where('expires_at', '<=', now())->orWhere('user_id', $user->id))
                    ->delete();

                $link = $user->drops()->create([
                    'organization_id' => $data['organization_id'],
                    'personal' => true,
                    'handle' => $data['handle'],
                    'title' => $data['title'],
                    'instructions' => $data['instructions'] ?? null,
                    'closes_at' => null,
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
                $settings = UpdateDropLink::settings($link);
                Audit::event('droplink.turned_on')->on($link)->by($user)->details(
                    'Uploads go to '.$settings['Uploads go to'],
                    'up to '.$link->daily_limit.' a day',
                    $link->require_email_code ? 'email code on' : 'email code off',
                )->log();

                return $link;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['handle' => __('Someone already uses :handle.', ['handle' => $data['handle']])]);
        }
    }
}
