<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\IndexSecretsRequest;
use App\Http\Requests\StoreSecretRequest;
use App\Http\Resources\SecretResource;
use App\Models\Secret;
use App\Services\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class SecretController
{
    public function index(IndexSecretsRequest $request): Response|RedirectResponse
    {
        /** @var array{status?: ?string, search?: ?string} $filters */
        $filters = $request->validated();
        $status = $filters['status'] ?? 'all';
        $search = $filters['search'] ?? '';
        $now = now();

        $user = $request->user() ?? abort(403);
        $historyQuery = Secret::query()->whereBelongsTo($user)->whereBelongsTo($user->currentOrganization());
        $totals = [
            'total' => (clone $historyQuery)->count(),
            'active' => Secret::applyStatus(clone $historyQuery, 'active', $now)->count(),
        ];

        Secret::applySearch($historyQuery, $search);

        $statusCounts = array_map(fn (string $option): int => Secret::applyStatus(clone $historyQuery, $option, $now)->count(), ['all' => 'all', 'active' => 'active', 'soon' => 'soon', 'expired' => 'expired']);
        $secrets = Secret::applyStatus($historyQuery, $status, $now)->latest()->latest('id')->paginate(8)->withQueryString();

        if ($secrets->currentPage() > $secrets->lastPage()) {
            return redirect($secrets->url($secrets->lastPage()));
        }

        return Inertia::render('secrets/index', [
            'secrets' => SecretResource::collection($secrets),
            'status' => $status,
            'search' => $search,
            'statusCounts' => $statusCounts,
            'totals' => $totals,
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Secret::class);

        return Inertia::render('secrets/create');
    }

    public function store(StoreSecretRequest $request): JsonResponse
    {
        /** @var array{label?: ?string, payload: string, verifier: string, max_views: int, expires_in_hours: int} $data */
        $data = $request->validated();
        $secret = ($request->user() ?? abort(403))->secrets()->create([
            'organization_id' => $request->string('organization_id')->toString(),
            'label' => $data['label'] ?? null,
            'payload' => $data['payload'],
            'verifier_hash' => hash('sha256', $data['verifier']),
            'max_views' => (int) $data['max_views'],
            'expires_at' => now()->addHours((int) $data['expires_in_hours']),
        ]);
        Audit::event('secret.created')->on($secret)->details(
            'Opens '.Audit::count($secret->max_views, 'time'),
            'Expires '.Audit::date($secret->expires_at, time: true),
        )->log();

        return response()->json([
            'url' => route('shared.secrets.show', $secret->token),
            'expires_at' => $secret->expires_at->toIso8601String(),
            'max_views' => $secret->max_views,
        ], 201);
    }

    public function show(Request $request, Secret $secret): Response
    {
        Gate::authorize('view', $secret);

        return Inertia::render('secrets/show', ['secret' => new SecretResource($secret)->resolve($request)]);
    }

    public function destroy(Secret $secret): RedirectResponse
    {
        Gate::authorize('delete', $secret);

        $secret->revoke();

        Inertia::flash('toast', ['title' => __('Secret deleted'), 'description' => __('The link to “:title” no longer works.', ['title' => $secret->displayLabel()])]);

        return to_route('secrets.index');
    }
}
