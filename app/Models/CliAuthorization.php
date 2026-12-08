<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\CliAuthorizationFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A browser sign-in the user approved for the CLI. Its one-time code, with the PKCE verifier, buys one token per organization.
 *
 * @property string $id
 * @property string $user_id
 * @property string $code_hash
 * @property string $code_challenge
 * @property string $name
 * @property list<string> $organization_ids
 * @property list<string> $abilities
 * @property ?CarbonInterface $token_expires_at
 * @property CarbonInterface $expires_at
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 * @property-read User $user
 */
#[Guarded(['id'])]
final class CliAuthorization extends Model
{
    /** @use HasFactory<CliAuthorizationFactory> */
    use HasFactory;

    use HasUuids;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    public function casts(): array
    {
        return [
            'organization_ids' => 'array',
            'abilities' => 'array',
            'token_expires_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
