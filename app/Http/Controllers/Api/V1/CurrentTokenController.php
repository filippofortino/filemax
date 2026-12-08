<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Models\PersonalAccessToken;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

#[Group('Account')]
final class CurrentTokenController
{
    /**
     * Revoke the current token.
     *
     * The token stops working at once: a CLI's "logout". Read-only tokens can revoke themselves too.
     */
    public function destroy(Request $request): Response
    {
        /** @var PersonalAccessToken $token */
        $token = ($request->user() ?? abort(401))->currentAccessToken();
        $token->delete();

        return response()->noContent();
    }
}
