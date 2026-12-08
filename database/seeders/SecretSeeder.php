<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

final class SecretSeeder extends Seeder
{
    public function run(): void
    {
        $demo = User::query()->where('email', UserSeeder::DEMO_EMAIL)->sole();

        // Only opened secrets: a live one needs a key that is encrypted in the browser.
        $demo->secrets()->create(['label' => 'Wi-Fi password', 'verifier_hash' => hash('sha256', Str::random(43)), 'max_views' => 1, 'view_count' => 1, 'last_opened_at' => now()->subHour(), 'expires_at' => now()->addDay()]);
    }
}
