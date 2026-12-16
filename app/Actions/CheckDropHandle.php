<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Drop;
use App\Models\DropHandleHold;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CheckDropHandle
{
    /** What the handle field says for a status. */
    /** Old handles one person may hold at once, so renaming can't reserve names without end. */
    public const int MAX_HOLDS = 3;

    public static function message(string $status, string $handle): string
    {
        $domain = Config::string('filemax.drop_domain');

        return match ($status) {
            'available' => __(':address is available.', ['address' => "{$domain}/{$handle}"]),
            'current' => __('This is your link now.'),
            'taken' => __('Someone already uses :handle.', ['handle' => $handle]),
            'reserved' => __(':handle is reserved. Pick another name.', ['handle' => $handle]),
            default => __('Use 3 to 30 lowercase letters, numbers or hyphens, starting with a letter.'),
        };
    }

    /**
     * Refuses a new handle while the user already holds MAX_HOLDS old ones; taking back one of their own is always fine.
     * Call it with the user row locked, so two renames can't both pass.
     */
    public function ensureCanHoldAnother(User $user, string $handle): void
    {
        $holds = DropHandleHold::query()->where('user_id', $user->id)->where('expires_at', '>', now());
        if ((clone $holds)->where('handle', $handle)->exists() || (clone $holds)->count() < self::MAX_HOLDS) {
            return;
        }

        $next = (clone $holds)->oldest('expires_at')->firstOrFail()->expires_at->setTimezone(Config::string('filemax.timezone'));

        throw ValidationException::withMessages(['handle' => __('You’ve changed your handle :count times in the last 90 days. You can pick a new one on :date.', ['count' => self::MAX_HOLDS, 'date' => $next->translatedFormat('j M Y')])]);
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
     * Runs the write that gives the user this handle, then checks in the same transaction that no other owner holds it.
     * A live handle is unique in the table; a hold is not tied to it, so it is checked after the write, with a locking read
     * that sees holds committed while the write waited. A clash rolls the write back.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $write
     * @return TResult
     */
    public function claim(string $handle, User $user, Closure $write): mixed
    {
        return DB::transaction(function () use ($handle, $user, $write): mixed {
            $result = $write();
            $held = DropHandleHold::query()->where('handle', $handle)->where('expires_at', '>', now())->where('user_id', '!=', $user->id)->sharedLock()->value('id');
            if ($held !== null) {
                throw ValidationException::withMessages(['handle' => self::message('reserved', $handle)]);
            }

            return $result;
            // Two renames can deadlock on InnoDB's gap locks; the loser runs again instead of failing.
        }, 3);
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
