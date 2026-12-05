<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\CreateDrop;
use App\Http\Requests\IndexDropsRequest;
use App\Http\Requests\StoreDropRequest;
use App\Http\Resources\DropResource;
use App\Models\Drop;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

#[Group('Drops', 'Links anyone can upload files to.', weight: 4)]
final class DropController
{
    /**
     * List Drops.
     *
     * Your Drops in the token's organization, newest first. `uploads_count` counts finished uploads.
     */
    public function index(IndexDropsRequest $request): AnonymousResourceCollection
    {
        $user = $request->user() ?? abort(403);
        $query = Drop::query()->where('personal', false)->whereBelongsTo($user)->whereBelongsTo($user->currentOrganization());

        return DropResource::collection(Drop::applyStatus($query, $request->string('status', 'all')->toString(), now())
            ->withCount(['submissions' => fn (Builder $submissions) => $submissions->where('status', 'ready')])
            ->latest()
            ->latest('id')
            ->paginate($request->integer('per_page', 25))
            ->withQueryString());
    }

    /**
     * Create a Drop.
     *
     * A link anyone can upload files to, in the token's organization. Share its `url`.
     */
    public function store(StoreDropRequest $request, CreateDrop $createDrop): DropResource
    {
        /** @var array{title: string, instructions?: ?string, accept_days: int, keep_days: int, max_file_size?: ?int, max_submission_size?: ?int, file_types?: ?list<string>, extensions?: ?list<string>} $data */
        $data = $request->validated();

        /** @status 201 */
        return new DropResource($createDrop->handle($request->user() ?? abort(403), $data));
    }

    /** Get a Drop. */
    public function show(Drop $drop): DropResource
    {
        abort_if($drop->personal, 404);
        Gate::authorize('update', $drop);

        return new DropResource($drop->loadCount(['submissions' => fn (Builder $submissions) => $submissions->where('status', 'ready')]));
    }
}
