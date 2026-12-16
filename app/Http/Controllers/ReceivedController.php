<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\IndexReceivedRequest;
use App\Http\Resources\ReceivedTransferResource;
use App\Models\Transfer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class ReceivedController
{
    public function index(IndexReceivedRequest $request): Response|RedirectResponse
    {
        $user = $request->user() ?? abort(403);
        /** @var array{search?: ?string} $filters */
        $filters = $request->validated();
        $search = $filters['search'] ?? '';

        $query = Transfer::receivedBy($user);
        $totals = ['total' => (clone $query)->count(), 'new' => Transfer::unopenedCountFor($user)];

        Transfer::applyReceivedSearch($query, $search);
        $received = $query->with(['files', 'drop.blockedSenders'])->latest('received_at')->latest('id')->paginate(8)->withQueryString();

        if ($received->currentPage() > $received->lastPage()) {
            return redirect($received->url($received->lastPage()));
        }

        return Inertia::render('received/index', [
            'received' => ReceivedTransferResource::collection($received),
            'search' => $search,
            'totals' => $totals,
        ]);
    }

    public function show(Request $request, Transfer $transfer): Response
    {
        Gate::authorize('viewReceived', $transfer);

        Transfer::query()->whereKey($transfer->id)->whereNull('first_opened_at')->update(['first_opened_at' => now()]);

        return Inertia::render('received/show', [
            'transfer' => new ReceivedTransferResource($transfer->load(['files', 'drop.blockedSenders']))->resolve($request),
        ]);
    }

    public function destroy(Transfer $transfer): RedirectResponse
    {
        Gate::authorize('viewReceived', $transfer);
        $transfer->revoke();
        $count = $transfer->files()->count();
        Inertia::flash('toast', ['title' => __('Files deleted'), 'description' => trans_choice(':name’s :count file is gone.|:name’s :count files are gone.', $count, ['name' => $transfer->sender_name])]);

        return to_route('received.index');
    }
}
