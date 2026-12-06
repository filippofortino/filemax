<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\DropResource;
use App\Models\Drop;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

#[Group('Drops', weight: 4)]
final class CloseDropController
{
    /**
     * Close a Drop.
     *
     * Stops accepting new uploads now. Uploads already started have a day to finish. What you already received stays.
     */
    public function __invoke(Drop $drop): DropResource
    {
        abort_if($drop->personal, 404);
        Gate::authorize('update', $drop);
        $drop->close();

        return new DropResource($drop->refresh()->loadCount(['submissions' => fn (Builder $submissions) => $submissions->where('status', 'ready')]));
    }
}
