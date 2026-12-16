<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CreateApiToken;
use App\Http\Requests\StoreApiTokenRequest;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class ApiTokenController
{
    public function store(StoreApiTokenRequest $request, CreateApiToken $createApiToken): RedirectResponse
    {
        $days = $request->string('expires_in_days')->toString();
        [$token, $plainText] = $createApiToken->handle(
            $request->user() ?? abort(403),
            $request->string('organization_id')->toString(),
            $request->string('name')->trim()->toString(),
            $request->input('access') === 'full' ? ['read', 'write'] : ['read'],
            $days === 'never' ? null : now()->addDays((int) $days),
        );

        // Shown once: only the hash is stored. Without the "id|" part Sanctum finds it by hash, and it keeps its fmx_ prefix.
        Inertia::flash('token', ['id' => $token->id, 'plain_text' => $plainText]);

        return back();
    }

    public function destroy(Request $request, int $token): RedirectResponse
    {
        $user = $request->user() ?? abort(403);
        $deleted = $user->tokens()->whereKey($token)->first() ?? abort(404);
        $deleted->delete();
        Audit::event('token.revoked')->on($deleted)->details($deleted->expires_at?->isPast() ? 'It had already expired' : null)->log();

        Inertia::flash('toast', $deleted->expires_at?->isPast()
            ? ['title' => __('Token removed')]
            : ['title' => __('Token revoked'), 'description' => __('“:name” no longer works.', ['name' => $deleted->name])]);

        return back();
    }
}
