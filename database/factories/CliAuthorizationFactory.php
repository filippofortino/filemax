<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CliAuthorization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<CliAuthorization> */
final class CliAuthorizationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'code_hash' => hash('sha256', Str::random(40)),
            'code_challenge' => mb_rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='),
            'name' => 'Filemax CLI on '.fake()->firstName().'’s laptop',
            'organization_ids' => [],
            'abilities' => ['read', 'write'],
            'token_expires_at' => now()->addDays(90),
            'expires_at' => now()->addMinutes(5),
        ];
    }
}
