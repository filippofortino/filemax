<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\IndexSecretsRequest;
use App\Http\Requests\StoreSecretRequest;
use App\Http\Resources\SecretResource;
use App\Models\Secret;
use App\Services\Audit;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

#[Group('Secrets', 'Text that opens a limited number of times, encrypted before it leaves your machine.', weight: 5)]
final class SecretController
{
    /**
     * List Secrets.
     *
     * Your Secrets in the token's organization, newest first. `search` matches labels. `soon` lists the ones still open that expire within 24 hours.
     */
    public function index(IndexSecretsRequest $request): AnonymousResourceCollection
    {
        $user = $request->user() ?? abort(403);
        $query = Secret::applySearch(Secret::query()->whereBelongsTo($user)->whereBelongsTo($user->currentOrganization()), $request->string('search')->toString());

        return SecretResource::collection(Secret::applyStatus($query, $request->string('status', 'all')->toString(), now())
            ->latest()
            ->latest('id')
            ->paginate($request->integer('per_page', 25))
            ->withQueryString());
    }

    /**
     * Create a Secret.
     *
     * Encrypt the text yourself: Filemax never sees it or its key. Pick a key of 20 Crockford base32 characters, then derive
     * two values from it with HKDF-SHA256 and an empty salt: an AES-256-GCM key (info `filemax-secret-encryption`) and
     * 32 verifier bytes (info `filemax-secret-verifier`). Pad the UTF-8 text with 0x80 then zeros to a multiple of 256 bytes,
     * encrypt it with a random 12-byte IV, and send base64 of IV + ciphertext as `payload` and the base64url verifier as
     * `verifier`. Share `url` followed by `#` and the key.
     */
    public function store(StoreSecretRequest $request): SecretResource
    {
        /** @var array{label?: ?string, payload: string, verifier: string, max_views: int, expires_in_hours: int} $data */
        $data = $request->validated();
        $user = $request->user() ?? abort(403);
        // The transaction holds currentOrganization's shared lock through the insert, so a member removal waits.
        $secret = DB::transaction(fn (): Secret => $user->secrets()->create([
            'organization_id' => $user->currentOrganization()->id,
            'label' => $data['label'] ?? null,
            'payload' => $data['payload'],
            'verifier_hash' => hash('sha256', $data['verifier']),
            'max_views' => (int) $data['max_views'],
            'expires_at' => now()->addHours((int) $data['expires_in_hours']),
        ]));
        Audit::event('secret.created')->on($secret)->details(
            'Opens '.Audit::count($secret->max_views, 'time'),
            'Expires '.Audit::date($secret->expires_at, time: true),
        )->log();

        /** @status 201 */
        return new SecretResource($secret);
    }

    /** Get a Secret. */
    public function show(Secret $secret): SecretResource
    {
        Gate::authorize('view', $secret);

        return new SecretResource($secret);
    }

    /**
     * Delete a Secret.
     *
     * Its link stops working and Filemax drops the ciphertext. Deleting one that can no longer be opened changes nothing.
     */
    public function destroy(Secret $secret): Response
    {
        Gate::authorize('delete', $secret);
        $secret->revoke();

        return response()->noContent();
    }
}
