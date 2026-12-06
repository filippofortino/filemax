<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\DropLinkResource;
use App\Models\Drop;
use Carbon\CarbonInterface;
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
        return new DropLinkResource($this->setPausedAt($request, now()));
    }

    /** Resume your Drop link. */
    public function destroy(Request $request): DropLinkResource
    {
        return new DropLinkResource($this->setPausedAt($request, null));
    }

    private function setPausedAt(Request $request, ?CarbonInterface $pausedAt): Drop
    {
        $user = $request->user() ?? abort(403);
        $link = $user->dropLinkInCurrentOrganization() ?? abort(404);
        // Conditional on the organization, so a move that lands after the lookup isn't overwritten from the old one.
        $updated = Drop::query()->whereKey($link->id)->whereNull('closed_at')->whereBelongsTo($user->currentOrganization())->update(['paused_at' => $pausedAt]);
        abort_if($updated === 0, 404);

        return $link->refresh();
    }
}
