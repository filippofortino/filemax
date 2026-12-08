<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\CliAuthorizationRequest;
use App\Models\CliAuthorization;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** The browser half of "filemax login": the user approves the CLI, which then swaps a one-time code for tokens. */
final class CliAuthorizationController
{
    public function create(CliAuthorizationRequest $request): Response
    {
        return Inertia::render('cli/authorize', [
            'link' => $request->safe()->only(['challenge', 'port', 'state', 'name']),
            'cancelUrl' => $request->callbackUrl().'?'.http_build_query(['error' => 'access_denied', 'state' => $request->string('state')->toString()]),
        ]);
    }

    /** Where the CLI sends the browser once it has its answer. */
    public function status(string $reason): Response
    {
        return Inertia::render('cli/status', ['reason' => $reason]);
    }

    public function store(CliAuthorizationRequest $request): SymfonyResponse
    {
        $user = $request->user() ?? abort(403);
        $days = $request->string('expires_in_days')->toString();
        $code = Str::random(40);

        CliAuthorization::query()->where('expires_at', '<=', now())->delete();
        CliAuthorization::query()->create([
            'user_id' => $user->id,
            'code_hash' => hash('sha256', $code),
            'code_challenge' => $request->string('challenge')->toString(),
            'name' => $request->string('name')->trim()->toString(),
            'organization_ids' => array_values($request->array('organization_ids')),
            'abilities' => $request->input('access') === 'full' ? ['read', 'write'] : ['read'],
            'token_expires_at' => $days === 'never' ? null : now()->addDays((int) $days),
            'expires_at' => now()->addMinutes(5),
        ]);

        return Inertia::location($request->callbackUrl().'?'.http_build_query(['code' => $code, 'state' => $request->string('state')->toString()]));
    }
}
