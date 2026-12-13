<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\DropLinkResource;
use App\Models\Drop;
use App\Services\Audit;
use Carbon\CarbonInterface;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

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

    /**
     * @throws NotFoundHttpException when there's no Drop link in the token's organization.
     */
    private function setPausedAt(Request $request, ?CarbonInterface $pausedAt): Drop
    {
        $user = $request->user() ?? abort(403);

        // Read and write under one lock on a row still in the token's organization, so a move can't slip in between;
        // the response uses this instance, never a reload that might see the link after a move.
        return DB::transaction(function () use ($user, $pausedAt): Drop {
            $link = $user->dropLink()->whereBelongsTo($user->currentOrganization())->with('organization')->lockForUpdate()->first() ?? abort(404);
            $wasPaused = $link->paused_at !== null;
            $link->forceFill(['paused_at' => $pausedAt])->save();
            if ($wasPaused !== ($pausedAt instanceof CarbonInterface)) {
                Audit::event($pausedAt instanceof CarbonInterface ? 'droplink.paused' : 'droplink.resumed')->on($link)->log();
            }

            return $link;
        });
    }
}
