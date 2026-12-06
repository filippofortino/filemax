<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\DropHandleHold;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DropHandleHold> */
final class DropHandleHoldFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'handle' => fake()->unique()->lexify('hold-?????'),
            'user_id' => User::factory(),
            'expires_at' => now()->addDays(90),
        ];
    }
}
