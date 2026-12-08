<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

final class DropSeeder extends Seeder
{
    public const string TITLE = 'Client logo uploads';

    public function run(): void
    {
        $demo = User::query()->where('email', UserSeeder::DEMO_EMAIL)->sole();

        $demo->drops()->create(['title' => 'Demo Drop link', 'personal' => true, 'handle' => 'demo', 'keep_days' => 14, 'daily_limit' => 20, 'sender_daily_limit' => 3]);
        $demo->drops()->create(['title' => self::TITLE, 'instructions' => 'Please upload your logo in vector format.', 'closes_at' => now()->addDays(14), 'keep_days' => 30]);
    }
}
