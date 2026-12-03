<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\IndexReceivedRequest;
use App\Http\Resources\ReceivedTransferResource;
use App\Models\Transfer;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class ReceivedController
{
    /**
     * List received files.
     *
     * Uploads people sent you through your Drops in the token's organization, newest first.
     */
    public function index(IndexReceivedRequest $request): AnonymousResourceCollection
    {
        $user = $request->user() ?? abort(403);

        return ReceivedTransferResource::collection(Transfer::applyReceivedSearch(Transfer::receivedBy($user), $request->string('search')->toString())
            ->with(['files', 'drop'])
            ->latest('received_at')
            ->latest('id')
            ->paginate($request->integer('per_page', 25))
            ->withQueryString());
    }

    /**
     * Get a received upload.
     *
     * Marks it as opened. Download its files with the transfer download endpoint.
     */
    public function show(Transfer $transfer): ReceivedTransferResource
    {
        Gate::authorize('viewReceived', $transfer);
        Transfer::query()->whereKey($transfer->id)->whereNull('first_opened_at')->update(['first_opened_at' => now()]);

        return new ReceivedTransferResource($transfer->load(['files', 'drop']));
    }

    /** Delete a received upload and its files. */
    public function destroy(Transfer $transfer): Response
    {
        Gate::authorize('viewReceived', $transfer);
        $transfer->revoke();

        return response()->noContent();
    }
}
