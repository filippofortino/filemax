<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\CreateApiToken;
use App\Http\Requests\ExchangeCliCodeRequest;
use App\Models\CliAuthorization;
use App\Models\Organization;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

#[Group('Account')]
final class CliTokenController
{
    /**
     * Swap a sign-in code for tokens.
     *
     * The last step of a browser sign-in. Open `/cli/authorize` with `challenge` (base64url SHA-256 of a random verifier),
     * `port`, `state` and `name`; once the user approves, Filemax sends `code` and `state` to `http://127.0.0.1:{port}/callback`.
     * Post the code with its verifier within 5 minutes to get one token per organization the user chose. Each code works once.
     *
     * @unauthenticated
     *
     * @response array{data: array{user: array{id: string, name: string, email: string}, tokens: list<array{token: string, organization: array{id: string, name: string, personal: bool}, abilities: list<string>, expires_at: string|null}>}}
     */
    public function store(ExchangeCliCodeRequest $request, CreateApiToken $createApiToken): JsonResponse
    {
        $authorization = CliAuthorization::query()->where('code_hash', hash('sha256', $request->string('code')->toString()))->first();
        $challenge = mb_rtrim(strtr(base64_encode(hash('sha256', $request->string('code_verifier')->toString(), true)), '+/', '-_'), '=');

        // Deleting first spends the code on any try, right or wrong, and lets only one of two racing requests through.
        abort_if(
            $authorization === null
            || CliAuthorization::query()->whereKey($authorization->id)->delete() === 0
            || $authorization->expires_at->isPast()
            || ! hash_equals($authorization->code_challenge, $challenge),
            400,
            'This sign-in code is invalid or has expired. Run “filemax login” again.',
        );

        $user = $authorization->user;
        // Skips organizations the user left since approving.
        $organizations = $user->organizations()->whereKey($authorization->organization_ids)->get();
        // All or nothing: the code is spent, so a token whose plain text never reaches the CLI must not stay behind.
        $tokens = DB::transaction(fn (): Collection => $organizations->map(function (Organization $organization) use ($user, $authorization, $createApiToken): ?array {
            try {
                [$token, $plainText] = $createApiToken->handle($user, $organization->id, $authorization->name, $authorization->abilities, $authorization->token_expires_at, cli: true);
            } catch (ModelNotFoundException) {
                return null; // Left the organization a moment ago.
            }

            return [
                'token' => $plainText,
                'organization' => $organization->only(['id', 'name', 'personal']),
                'abilities' => $token->abilities,
                'expires_at' => $token->expires_at?->toIso8601String(),
            ];
        })->filter());

        return response()->json(['data' => [
            'user' => $user->only(['id', 'name', 'email']),
            'tokens' => $tokens->values()->all(),
        ]]);
    }
}
