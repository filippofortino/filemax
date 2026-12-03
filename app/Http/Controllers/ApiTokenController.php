<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreApiTokenRequest;
use App\Models\PersonalAccessToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class ApiTokenController
{
    public function store(StoreApiTokenRequest $request): RedirectResponse
    {
        $user = $request->user() ?? abort(403);
        $plainText = $user->generateTokenString();
        $days = $request->string('expires_in_days')->toString();

        /** @var PersonalAccessToken $token */
        $token = $user->tokens()->create([
            'name' => $request->string('name')->trim()->toString(),
            'organization_id' => $request->string('organization_id')->toString(),
            'token' => hash('sha256', $plainText),
            'abilities' => $request->input('access') === 'full' ? ['read', 'write'] : ['read'],
            'expires_at' => $days === 'never' ? null : now()->addDays((int) $days),
        ]);

        // Shown once: only the hash is stored. Without the "id|" part Sanctum finds it by hash, and it keeps its fmx_ prefix.
        Inertia::flash('token', ['id' => $token->id, 'plain_text' => $plainText]);

        return back();
    }

    public function destroy(Request $request, int $token): RedirectResponse
    {
        $user = $request->user() ?? abort(403);
        $deleted = $user->tokens()->whereKey($token)->first() ?? abort(404);
        $deleted->delete();

        Inertia::flash('toast', $deleted->expires_at?->isPast()
            ? ['title' => 'Token removed']
            : ['title' => 'Token revoked', 'description' => "“{$deleted->name}” no longer works."]);

        return back();
    }
}
