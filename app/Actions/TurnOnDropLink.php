<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Drop;
use App\Models\DropHandleHold;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TurnOnDropLink
{
    /** @param array{handle: string, organization_id: string, title: string, instructions?: ?string, keep_days: int, max_file_size?: ?int, max_submission_size?: ?int, file_types?: list<string>, extensions?: list<string>, require_email_code: bool, daily_limit: int, sender_daily_limit: int, notify_each_upload: bool} $data */
    public function handle(User $user, array $data): Drop
    {
        try {
            return DB::transaction(function () use ($user, $data): Drop {
                $user = User::query()->lockForUpdate()->findOrFail($user->id);

                if ($user->dropLink()->exists()) {
                    throw new HttpResponseException(redirect()->route('drops.index'));
                }

                DropHandleHold::query()->where('handle', $data['handle'])
                    ->where(fn ($hold) => $hold->where('expires_at', '<=', now())->orWhere('user_id', $user->id))
                    ->delete();

                return $user->drops()->create([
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
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['handle' => "Someone already uses {$data['handle']}."]);
        }
    }
}
