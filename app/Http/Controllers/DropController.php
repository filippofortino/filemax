<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CreateDrop;
use App\Http\Requests\IndexDropsRequest;
use App\Http\Requests\StoreDropRequest;
use App\Http\Resources\DropLinkResource;
use App\Http\Resources\DropResource;
use App\Models\Drop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class DropController
{
    public function index(IndexDropsRequest $request): Response|RedirectResponse
    {
        /** @var array{status?: ?string} $filters */
        $filters = $request->validated();
        $status = $filters['status'] ?? 'all';
        $now = now();

        $user = $request->user() ?? abort(403);
        $query = Drop::query()->where('personal', false)->whereBelongsTo($user)->whereBelongsTo($user->currentOrganization());
        $statusCounts = array_map(fn (string $option): int => Drop::applyStatus(clone $query, $option, $now)->count(), ['all' => 'all', 'open' => 'open', 'closed' => 'closed']);
        $drops = Drop::applyStatus($query, $status, $now)
            ->withCount(['submissions' => fn (Builder $submissions) => $submissions->where('status', 'ready')])
            ->latest()
            ->latest('id')
            ->paginate(8)
            ->withQueryString();

        if ($drops->currentPage() > $drops->lastPage()) {
            return redirect($drops->url($drops->lastPage()));
        }

        // Queried, not the cached relation: the user model can outlive a request (browser tests share it).
        $dropLink = $user->dropLink()->with('organization')->first();

        return Inertia::render('drops/index', [
            'drops' => DropResource::collection($drops),
            'status' => $status,
            'statusCounts' => $statusCounts,
            'dropLink' => $dropLink === null ? null : new DropLinkResource($dropLink)->resolve($request),
            'dropDomain' => config('filemax.drop_domain'),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Drop::class);

        return Inertia::render('drops/create', ['fileTypes' => Drop::FILE_TYPES]);
    }

    public function store(StoreDropRequest $request, CreateDrop $createDrop): JsonResponse
    {
        /** @var array{title: string, instructions?: ?string, accept_days: int, keep_days: int, max_file_size?: ?int, max_submission_size?: ?int, file_types?: ?list<string>, extensions?: ?list<string>} $data */
        $data = $request->validated();
        $drop = $createDrop->handle($request->user() ?? abort(403), $data);

        return response()->json(['drop' => new DropResource($drop)], 201);
    }
}
