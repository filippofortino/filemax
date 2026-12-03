<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<PersonalAccessToken> */
final class PersonalAccessTokenFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'tokenable_type' => User::class,
            'tokenable_id' => User::factory(),
            // The owner's Personal organization unless another is given.
            'organization_id' => fn (array $attributes): string => User::query()->whereKey($attributes['tokenable_id'])->sole()->currentOrganization()->id,
            'name' => fake()->words(2, true),
            'token' => hash('sha256', Str::random(40)),
            'abilities' => ['read', 'write'],
            'expires_at' => null,
        ];
    }

    /** Stores the hash of this plain-text token, so a test can authenticate with it. */
    public function plainText(string $plainText): self
    {
        return $this->state(fn (): array => ['token' => hash('sha256', $plainText)]);
    }

    public function readOnly(): self
    {
        return $this->state(fn (): array => ['abilities' => ['read']]);
    }
}
