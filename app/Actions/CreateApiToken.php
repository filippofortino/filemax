<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\PersonalAccessToken;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class CreateApiToken
{
    /**
     * @param  list<string>  $abilities
     * @return array{0: PersonalAccessToken, 1: string} The token and its plain text, which only exists now: Filemax keeps the hash.
     */
    public function handle(User $user, string $organizationId, string $name, array $abilities, ?CarbonInterface $expiresAt): array
    {
        $plainText = $user->generateTokenString();

        $token = DB::transaction(function () use ($user, $organizationId, $name, $abilities, $expiresAt, $plainText): PersonalAccessToken {
            // The shared lock makes a member removal in flight wait for this token and delete it, or finish first so this 404s.
            $organization = $user->organizations()->whereKey($organizationId)->sharedLock()->firstOrFail();

            /** @var PersonalAccessToken */
            return $user->tokens()->create([
                'name' => $name,
                'organization_id' => $organization->id,
                'token' => hash('sha256', $plainText),
                'abilities' => $abilities,
                'expires_at' => $expiresAt,
            ]);
        });

        return [$token, $plainText];
    }
}
