<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\CreateTransfer;
use App\Http\Requests\IndexTransfersRequest;
use App\Http\Requests\StoreTransferRequest;
use App\Http\Resources\TransferResource;
use App\Models\Transfer;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

#[Group('Transfers', 'Files you send behind one link.', weight: 1)]
final class TransferController
{
    /**
     * List transfers.
     *
     * Your transfers in the token's organization, newest first. Drafts still uploading are left out.
     */
    public function index(IndexTransfersRequest $request): AnonymousResourceCollection
    {
        $user = $request->user() ?? abort(403);
        /** @var array{filter?: ?string, status?: ?string, search?: ?string} $filters */
        $filters = $request->validated();
        $query = Transfer::applyHistoryFilters(Transfer::history($user), $filters['filter'] ?? 'all', $filters['search'] ?? '');

        return TransferResource::collection(Transfer::applyHistoryStatus($query, $filters['status'] ?? 'all', now())
            ->with(['files', 'organization'])
            ->latest()
            ->latest('id')
            ->paginate($request->integer('per_page', 25))
            ->withQueryString());
    }

    /**
     * Create a transfer.
     *
     * Starts a draft in the token's organization. Upload each file's parts, complete each file, then finalize to get the link.
     */
    public function store(StoreTransferRequest $request, CreateTransfer $createTransfer): TransferResource
    {
        /** @var array{title?: ?string, message?: ?string, visibility: string, expires_in_days: int, files: list<array{name: string, size: int, type?: ?string, folder?: ?string}>} $data */
        $data = $request->validated();
        $password = $request->boolean('password_protected') ? $request->string('password')->toString() : null;

        /** @status 201 */
        return new TransferResource($createTransfer->handle($request->user() ?? abort(403), $data, $password));
    }

    /**
     * Get a transfer.
     *
     * Includes drafts that are still uploading.
     */
    public function show(Transfer $transfer): TransferResource
    {
        Gate::authorize('view', $transfer);

        return new TransferResource($transfer->load(['files', 'organization']));
    }

    /**
     * Delete a transfer.
     *
     * Cancels a draft or stops a link working. The files are deleted shortly after.
     */
    public function destroy(Transfer $transfer): Response
    {
        Gate::authorize('delete', $transfer);
        $transfer->revoke();

        return response()->noContent();
    }
}
