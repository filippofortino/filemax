<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Drop;
use App\Models\DropHandleHold;
use App\Models\User;
use Illuminate\Support\Str;

final class CheckDropHandle
{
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
