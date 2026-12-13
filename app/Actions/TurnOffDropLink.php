<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Drop;
use App\Models\DropHandleHold;
use App\Models\Organization;
use App\Services\Audit;
use Illuminate\Support\Facades\DB;

final class TurnOffDropLink
{
    /**
     * Closes the link and keeps its handle reserved for its owner. Received transfers stay.
     * Given an organization, a link that has moved out of it since it was loaded looks missing.
     */
    public function handle(Drop $link, ?Organization $organization = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($link, $organization, $reason): void {
            // Read the link again under a row lock, so a rename that landed since it was loaded is the handle kept.
            $locked = Drop::query()->lockForUpdate()->find($link->id);
            abort_if($organization instanceof Organization && $locked !== null && $locked->organization_id !== $organization->id, 404);
            if ($locked === null || $locked->closed_at !== null || $locked->handle === null) {
                return;
            }
            $link = $locked;

            DropHandleHold::query()->updateOrCreate(
                ['handle' => $link->handle],
                ['user_id' => $link->user_id, 'drop_id' => null, 'expires_at' => now()->addDays(90)],
            );

            Audit::event('droplink.turned_off')->on($link)->details($reason)->log();
            $link->forceFill(['closed_at' => now(), 'paused_at' => null, 'handle' => null])->save();
        });

        $link->refresh();
    }
}
