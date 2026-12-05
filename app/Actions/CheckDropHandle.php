<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Drop;
use App\Models\DropHandleHold;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CheckDropHandle
{
    /** What the handle field says for a status. */
    public static function message(string $status, string $handle): string
    {
        $domain = Config::string('filemax.drop_domain');

        return match ($status) {
            'available' => "{$domain}/{$handle} is available.",
            'current' => 'This is your link now.',
            'taken' => "Someone already uses {$handle}.",
            'reserved' => "{$handle} is reserved. Pick another name.",
            default => 'Use 3 to 30 lowercase letters, numbers or hyphens, starting with a letter.',
        };
    }

    /** @return 'invalid'|'reserved'|'taken'|'current'|'available' */
    public function handle(string $handle, User $user): string
    {
        if (preg_match(Drop::HANDLE_PATTERN, $handle) !== 1 || str_contains($handle, '--')) {
            return 'invalid';
        }

        if (in_array($handle, Drop::RESERVED_HANDLES, true)) {
            return 'reserved';
        }

        $owner = Drop::query()->where('handle', $handle)->value('user_id');
        if ($owner !== null) {
            return $owner === $user->id ? 'current' : 'taken';
        }

        $held = DropHandleHold::query()->where('handle', $handle)->where('expires_at', '>', now())->where('user_id', '!=', $user->id)->exists();

        return $held ? 'reserved' : 'available';
    }

    /**
     * Runs the write that gives the user this handle under a lock every claim takes, after checking again that the handle is free.
     * Without it, another owner could claim and turn off the handle between the form's check and this write, leaving a hold and a live link on one handle.
     * Take it outside the write's transaction, so it lasts until the commit.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $write
     * @return TResult
     */
    public function claim(string $handle, User $user, Closure $write): mixed
    {
        return Cache::lock('drop-handle-claims', 10)->block(5, function () use ($handle, $user, $write): mixed {
            $status = $this->handle($handle, $user);
            if ($status !== 'available' && $status !== 'current') {
                throw ValidationException::withMessages(['handle' => self::message($status, $handle)]);
            }

            return $write();
        });
    }

    /** @return list<string> */
    public function suggestions(string $handle, User $user): array
    {
        $words = fn (string $name): array => array_values(array_filter(explode(' ', Str::slug($name, ' '))));
        $nameWords = $words($user->name);
        $first = $nameWords[0] ?? '';
        $last = count($nameWords) > 1 ? $nameWords[count($nameWords) - 1] : '';
        $organization = Str::slug($user->currentOrganization()->name);

        $candidates = array_filter([
            $last === '' ? '' : "{$handle}-{$last}",
            $first === '' || $last === '' ? '' : "{$first}-{$last}",
            $first === '' || $organization === '' ? '' : "{$first}-{$organization}",
        ]);

        return array_slice(array_values(array_filter(
            array_unique($candidates),
            fn (string $candidate): bool => mb_strlen($candidate) <= 30 && $this->handle($candidate, $user) === 'available',
        )), 0, 2);
    }
}
