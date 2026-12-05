<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\IndexReceivedRequest;
use App\Http\Resources\ReceivedTransferResource;
use App\Models\Transfer;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

#[Group('Received', 'Uploads people sent you through your Drops.', weight: 3)]
final class ReceivedController
{
    /**
     * List received uploads.
     *
     * Uploads people sent you through your Drops in the token's organization, newest first.
     */
    public function index(IndexReceivedRequest $request): AnonymousResourceCollection
    {
        $user = $request->user() ?? abort(403);

        return ReceivedTransferResource::collection(Transfer::applyReceivedSearch(Transfer::receivedBy($user), $request->string('search')->toString())
            ->with(['files', 'drop.blockedSenders'])
            ->latest('received_at')
            ->latest('id')
            ->paginate($request->integer('per_page', 25))
            ->withQueryString());
    }

    /**
     * Get a received upload.
     *
     * With a Full access token it marks the upload as opened; a Read only token leaves it unread.
     * Download its files with the transfer download endpoint.
     */
    public function show(Request $request, Transfer $transfer): ReceivedTransferResource
    {
        Gate::authorize('viewReceived', $transfer);
        if ($request->user()?->tokenCan('write') === true) {
            Transfer::query()->whereKey($transfer->id)->whereNull('first_opened_at')->update(['first_opened_at' => now()]);
            $transfer->refresh();
        }

        return new ReceivedTransferResource($transfer->load(['files', 'drop.blockedSenders']));
    }

    /**
     * Delete a received upload.
     *
     * Its files are deleted shortly after.
     */
    public function destroy(Transfer $transfer): Response
    {
        Gate::authorize('viewReceived', $transfer);
        $transfer->revoke();

        return response()->noContent();
    }
}
