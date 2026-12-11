<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Drop;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Support\Facades\DB;

final class CreateDrop
{
    /** @param array{title: string, instructions?: ?string, accept_days: int, keep_days: int, max_file_size?: ?int, max_submission_size?: ?int, file_types?: ?list<string>, extensions?: ?list<string>} $data */
    public function handle(User $user, array $data): Drop
    {
        return DB::transaction(fn (): Drop => tap($user->drops()->create([
            'organization_id' => $user->currentOrganization()->id,
            'title' => $data['title'],
            'instructions' => $data['instructions'] ?? null,
            'closes_at' => now()->addDays((int) $data['accept_days']),
            'keep_days' => (int) $data['keep_days'],
            'max_file_size' => $data['max_file_size'] ?? null,
            'max_submission_size' => $data['max_submission_size'] ?? null,
            'file_types' => $data['file_types'] ?? [],
            'extensions' => $data['extensions'] ?? [],
        ]), function (Drop $drop) use ($user): void {
            $types = [...($drop->file_types ?? []), ...array_map(fn (string $extension): string => '.'.$extension, $drop->extensions ?? [])];
            Audit::event('drop.created')->on($drop)->by($user)->details(
                'Takes uploads until '.Audit::date($drop->closes_at),
                'keeps them '.Audit::count($drop->keep_days, 'day'),
                $types === [] ? null : implode(', ', $types).' only',
            )->log();
        }));
    }
}
