<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Drop;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CreateDrop
{
    /** @param array{title: string, instructions?: ?string, accept_days: int, keep_days: int, max_file_size?: ?int, max_submission_size?: ?int, file_types?: ?list<string>, extensions?: ?list<string>} $data */
    public function handle(User $user, array $data): Drop
    {
        return DB::transaction(fn (): Drop => $user->drops()->create([
            'organization_id' => $user->currentOrganization()->id,
            'title' => $data['title'],
            'instructions' => $data['instructions'] ?? null,
            'closes_at' => now()->addDays((int) $data['accept_days']),
            'keep_days' => (int) $data['keep_days'],
            'max_file_size' => $data['max_file_size'] ?? null,
            'max_submission_size' => $data['max_submission_size'] ?? null,
            'file_types' => $data['file_types'] ?? [],
            'extensions' => $data['extensions'] ?? [],
        ]));
    }
}
