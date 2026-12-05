<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Drop;
use App\Models\DropHandleHold;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateDropLink
{
    /** @param array{handle: string, organization_id: string, title: string, instructions?: ?string, keep_days: int, max_file_size?: ?int, max_submission_size?: ?int, file_types?: list<string>, extensions?: list<string>, require_email_code: bool, daily_limit: int, sender_daily_limit: int, notify_each_upload: bool} $data */
    public function handle(Drop $link, array $data): Drop
    {
        try {
            return DB::transaction(function () use ($link, $data): Drop {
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
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['handle' => "Someone already uses {$data['handle']}."]);
        }
    }
}
