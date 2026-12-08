<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Models\PersonalAccessToken;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

#[Group('Account', 'Check who a token acts as.', weight: 0)]
final class CurrentUserController
{
    /**
     * Get the current user.
     *
     * Who the token acts as, in which organization, and with which abilities: a CLI's "whoami".
     *
     * @response array{data: array{id: string, name: string, email: string, organization: array{id: string, name: string, personal: bool}, abilities: list<string>, token_expires_at: string|null}}
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user() ?? abort(401);
        /** @var PersonalAccessToken $token */
        $token = $user->currentAccessToken();

        return response()->json(['data' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'organization' => $token->organization->only(['id', 'name', 'personal']),
            'abilities' => $token->abilities,
            'token_expires_at' => $token->expires_at?->toIso8601String(),
        ]]);
    }
}
