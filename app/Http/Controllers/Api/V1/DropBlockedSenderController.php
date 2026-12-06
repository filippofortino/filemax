<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\BlockDropSender;
use App\Http\Resources\ReceivedTransferResource;
use App\Models\Transfer;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

#[Group('Received', weight: 3)]
final class DropBlockedSenderController
{
    /**
     * Block a sender.
     *
     * For an upload received through your Drop link: nothing its sender sends through the link reaches you any more.
     * Their uploads still in progress in the token's organization stop now; any started before the link moved organization are
     * refused when they finish. Ones you already received stay. Unblock from your Drop link's `blocked` list.
     */
    public function store(Request $request, Transfer $transfer, BlockDropSender $block): ReceivedTransferResource
    {
        Gate::authorize('viewReceived', $transfer);
        // The link may have moved organization since this upload arrived; the token must reach the link too.
        if ($transfer->drop !== null) {
            Gate::authorize('update', $transfer->drop);
        }
        $block->handle($transfer, ($request->user() ?? abort(403))->currentOrganization());

        return new ReceivedTransferResource($transfer->load(['files', 'drop.blockedSenders']));
    }

    /** Unblock a sender. */
    public function destroy(Request $request, string $blockedSender): Response
    {
        (($request->user() ?? abort(403))->dropLinkInCurrentOrganization() ?? abort(404))->blockedSenders()->findOrFail($blockedSender)->delete();

        return response()->noContent();
    }
}
