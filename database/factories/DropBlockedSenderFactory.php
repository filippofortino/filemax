<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Drop;
use App\Models\DropBlockedSender;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DropBlockedSender> */
final class DropBlockedSenderFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'drop_id' => Drop::factory()->personal(),
            'email' => fake()->unique()->safeEmail(),
        ];
    }
}
