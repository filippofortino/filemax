<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CreateTransfer;
use App\Http\Requests\IndexTransfersRequest;
use App\Http\Requests\StoreTransferRequest;
use App\Http\Requests\UpdateTransferSharingRequest;
use App\Http\Resources\TransferResource;
use App\Models\Transfer;
use App\Models\TransferFile;
use App\Models\TransferRecipient;
use App\Services\Audit;
use App\Services\TransferStorage;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class TransferController
{
    public function create(Request $request): Response|RedirectResponse
    {
        Gate::authorize('create', Transfer::class);
        $user = $request->user() ?? abort(403);

        if ($user->onboarded_at === null) {
            $user->forceFill(['onboarded_at' => now()])->save();

            return to_route('welcome');
        }

        return Inertia::render('transfers/create');
    }

    public function store(StoreTransferRequest $request, CreateTransfer $createTransfer): JsonResponse
    {
        /** @var array{title?: ?string, message?: ?string, visibility: string, expires_in_days: int, files: list<array{name: string, size: int, type?: ?string, folder?: ?string}>} $data */
        $data = $request->validated();
        $password = $request->boolean('password_protected') ? $request->string('password')->toString() : null;
        $transfer = $createTransfer->handle($request->user() ?? abort(403), $data, $password);

        return response()->json(['transfer' => new TransferResource($transfer)], 201);
    }

    public function index(IndexTransfersRequest $request): Response|RedirectResponse
    {
        $user = $request->user() ?? abort(403);
        /** @var array{filter?: ?string, status?: ?string, search?: ?string} $filters */
        $filters = $request->validated();
        $filter = $filters['filter'] ?? 'all';
        $status = $filters['status'] ?? 'all';
        $search = $filters['search'] ?? '';
        $now = now();

        $historyQuery = Transfer::history($user);
        $totals = [
            'total' => (clone $historyQuery)->count(),
            'active' => Transfer::applyHistoryStatus(clone $historyQuery, 'active', $now)->count(),
        ];

        $matchingQuery = Transfer::applyHistoryFilters(clone $historyQuery, $filter, $search);
        $statusCounts = $this->historyStatusCounts($matchingQuery, $now);
        $resultsQuery = Transfer::applyHistoryStatus(clone $matchingQuery, $status, $now);
        $transfers = $resultsQuery
            ->with(['files', 'organization'])
            ->latest()
            ->latest('id')
            ->paginate(8)
            ->withQueryString();

        if ($transfers->currentPage() > $transfers->lastPage()) {
            return redirect($transfers->url($transfers->lastPage()));
        }

        return Inertia::render('transfers/index', [
            'transfers' => TransferResource::collection($transfers),
            'filter' => $filter,
            'status' => $status,
            'search' => $search,
            'statusCounts' => $statusCounts,
            'totals' => $totals,
            'receivedNew' => Transfer::unopenedCountFor($user),
        ]);
    }

    public function show(Request $request, Transfer $transfer, TransferStorage $storage): Response
    {
        Gate::authorize('view', $transfer);

        return Inertia::render('transfers/show', [
            'transfer' => new TransferResource($transfer->load(['files', 'organization']))->resolve($request),
            'previews' => $transfer->status === 'ready' && $transfer->isAvailable() ? $transfer->files->mapWithKeys(fn (TransferFile $file): array => [$file->id => $storage->previewProps($file)]) : (object) [],
            'membersCount' => $transfer->organization->users()->count(),
            'canUpdate' => Gate::allows('update', $transfer),
            'folderDownloads' => (object) $transfer->archives()->pluck('download_count', 'folder')->all(),
            'people' => fn (): array => $this->people($transfer),
        ]);
    }

    /** Opens a members-only transfer to anyone with the link. There is no way back: the link may already be out. */
    public function update(UpdateTransferSharingRequest $request, Transfer $transfer): JsonResponse|RedirectResponse
    {
        DB::transaction(function () use ($transfer): void {
            $transfer = Transfer::query()->lockForUpdate()->findOrFail($transfer->id);
            Gate::authorize('update', $transfer);
            abort_unless($transfer->visibility === 'members' && $transfer->revoked_at === null, 422);
            $transfer->update(['visibility' => 'public']);
            Audit::event('transfer.visibility_changed')->on($transfer)->with(['visibility' => 'public'])
                ->changes(['Who can open it' => ['Members only', 'Anyone with the link']])->log();
        });

        if ($request->expectsJson()) {
            return response()->json(['updated' => true]);
        }

        Inertia::flash('toast', ['title' => __('Transfer is now public'), 'description' => __('Anyone with the link can download it.')]);

        return back();
    }

    public function destroy(Request $request, Transfer $transfer): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $transfer);
        $transfer->revoke();

        if ($request->expectsJson()) {
            return response()->json(['revoked' => true]);
        }

        Inertia::flash('toast', ['title' => __('Transfer deleted'), 'description' => __('The link to “:title” no longer works.', ['title' => $transfer->displayTitle()])]);

        return to_route('transfers.index');
    }

    /**
     * Who opened, previewed or downloaded the transfer, one entry per email address, plus the recipients who haven't opened
     * it yet. A recipient who signed in as a member with the same address is one person.
     *
     * @return list<array{email: string, name: ?string, sent_at: ?string, last_active_at: ?string, activity: list<array{kind: string, file_id: ?string, folder: ?string, times: int, last_at: string}>}>
     */
    private function people(Transfer $transfer): array
    {
        $recipients = $transfer->recipients()->get()->keyBy(fn (TransferRecipient $recipient): string => Str::lower($recipient->email));
        $people = [];

        // shortcut: groups every identified click in PHP; aggregate in SQL once a transfer collects tens of thousands.
        foreach ($transfer->activities()->with(['user:id,name,email', 'recipient:id,email'])->oldest()->get() as $activity) {
            $email = $activity->user->email ?? $activity->recipient?->email;
            if ($email === null) {
                continue;
            }

            $key = Str::lower($email);
            $at = $activity->created_at->toIso8601String();
            $people[$key] ??= ['email' => $email, 'name' => null, 'sent_at' => $recipients->get($key)?->sent_at->toIso8601String(), 'last_active_at' => null, 'activity' => []];
            $people[$key]['name'] ??= $activity->user?->name;
            $people[$key]['last_active_at'] = $at;
            $entry = $activity->kind.'|'.$activity->transfer_file_id.'|'.$activity->folder;
            $times = ($people[$key]['activity'][$entry]['times'] ?? 0) + 1;
            $people[$key]['activity'][$entry] = ['kind' => $activity->kind, 'file_id' => $activity->transfer_file_id, 'folder' => $activity->folder, 'times' => $times, 'last_at' => $at];
        }

        foreach ($recipients as $key => $recipient) {
            $people[$key] ??= ['email' => $recipient->email, 'name' => null, 'sent_at' => $recipient->sent_at->toIso8601String(), 'last_active_at' => null, 'activity' => []];
        }

        $people = array_map(function (array $person): array {
            $activity = array_values($person['activity']);
            usort($activity, fn (array $a, array $b): int => $b['last_at'] <=> $a['last_at']);

            return [...$person, 'activity' => $activity];
        }, array_values($people));
        usort($people, fn (array $a, array $b): int => [$b['last_active_at'] ?? '', $b['sent_at'] ?? ''] <=> [$a['last_active_at'] ?? '', $a['sent_at'] ?? '']);

        return $people;
    }

    /**
     * @param  Builder<Transfer>  $query
     * @return array{all: int, active: int, soon: int, expired: int}
     */
    private function historyStatusCounts(Builder $query, CarbonInterface $now): array
    {
        return [
            'all' => (clone $query)->count(),
            'active' => Transfer::applyHistoryStatus(clone $query, 'active', $now)->count(),
            'soon' => Transfer::applyHistoryStatus(clone $query, 'soon', $now)->count(),
            'expired' => Transfer::applyHistoryStatus(clone $query, 'expired', $now)->count(),
        ];
    }
}
