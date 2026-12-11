<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AuditEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AuditEvent> */
final class AuditEventFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'log_name' => 'transfers',
            'event' => 'transfer.sent',
            'description' => 'Sent a transfer',
            'subject_label' => fake()->words(3, true),
            'actor_type' => 'system',
            'via' => 'system',
        ];
    }
}
