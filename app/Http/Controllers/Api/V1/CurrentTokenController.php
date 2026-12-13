<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Models\PersonalAccessToken;
use App\Services\Audit;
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
        Audit::event('token.revoked')->on($token)->details($token->cli ? 'Signed out of the CLI' : 'Revoked through the API')->log();

        return response()->noContent();
    }
}
