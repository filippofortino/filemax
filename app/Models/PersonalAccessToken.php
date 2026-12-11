<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\PersonalAccessTokenFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * An API token. It acts as its owner, only in one organization.
 *
 * @property-read int $id
 * @property-read string $organization_id
 * @property-read string $name
 * @property-read list<string> $abilities
 * @property-read bool $cli
 * @property-read CarbonInterface|null $last_used_at
 * @property-read CarbonInterface|null $expires_at
 * @property-read CarbonInterface $created_at
 * @property-read Organization $organization
 */
#[Fillable(['name', 'token', 'abilities', 'cli', 'expires_at', 'organization_id'])]
#[Table(name: 'personal_access_tokens')]
final class PersonalAccessToken extends SanctumPersonalAccessToken
{
    /** @use HasFactory<PersonalAccessTokenFactory> */
    use HasFactory;

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return array<string, string> */
    public function casts(): array
    {
        return ['cli' => 'boolean'];
    }
}
