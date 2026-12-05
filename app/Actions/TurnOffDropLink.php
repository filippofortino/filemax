<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Drop;
use App\Models\DropHandleHold;
use Illuminate\Support\Facades\DB;

final class TurnOffDropLink
{
    /** Closes the link and keeps its handle reserved for its owner. Received transfers stay. */
    public function handle(Drop $link): void
    {
        DB::transaction(function () use ($link): void {
            // Read the link again under a row lock, so a rename that landed since it was loaded is the handle kept.
            $locked = Drop::query()->lockForUpdate()->find($link->id);
            if ($locked === null || $locked->closed_at !== null || $locked->handle === null) {
                return;
            }
            $link = $locked;

            DropHandleHold::query()->updateOrCreate(
                ['handle' => $link->handle],
                ['user_id' => $link->user_id, 'drop_id' => null, 'expires_at' => now()->addDays(90)],
            );

            $link->forceFill(['closed_at' => now(), 'paused_at' => null, 'handle' => null])->save();
        });

        $link->refresh();
    }
}
