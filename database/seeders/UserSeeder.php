<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

final class UserSeeder extends Seeder
{
    public const string DEMO_EMAIL = 'demo@example.com';

    public const string TEAMMATE_EMAIL = 'giulia@example.com';

    public function run(): void
    {
        $this->user('Demo User', self::DEMO_EMAIL, isAdmin: true);
        $this->user('Giulia Rossi', self::TEAMMATE_EMAIL);
    }

    /** Creating a user also creates their Personal organization. */
    private function user(string $name, string $email, bool $isAdmin = false): void
    {
        $user = User::query()->create(['name' => $name, 'email' => $email, 'password' => 'password']);
        $user->forceFill(['email_verified_at' => now(), 'onboarded_at' => now(), 'is_admin' => $isAdmin])->save();
    }
}
