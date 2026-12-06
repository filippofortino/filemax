<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\DropLinkResource;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

#[Group('Drops', weight: 4)]
final class PauseDropLinkController
{
    /**
     * Pause your Drop link.
     *
     * People who open it see that it isn't accepting files. Uploads already started can finish.
     */
    public function store(Request $request): DropLinkResource
    {
        $link = (($request->user() ?? abort(403))->dropLinkInCurrentOrganization() ?? abort(404));
        $link->forceFill(['paused_at' => now()])->save();

        return new DropLinkResource($link);
    }

    /** Resume your Drop link. */
    public function destroy(Request $request): DropLinkResource
    {
        $link = (($request->user() ?? abort(403))->dropLinkInCurrentOrganization() ?? abort(404));
        $link->forceFill(['paused_at' => null])->save();

        return new DropLinkResource($link);
    }
}
