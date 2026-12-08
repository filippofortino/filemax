<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Seeder;

final class OrganizationSeeder extends Seeder
{
    public const string NAME = 'Acme Studio';

    public function run(): void
    {
        $demo = User::query()->where('email', UserSeeder::DEMO_EMAIL)->sole();
        $teammate = User::query()->where('email', UserSeeder::TEAMMATE_EMAIL)->sole();

        $acme = Organization::query()->create(['name' => self::NAME, 'brand_color' => '#1d4ed8', 'welcome_message' => 'Files from the Acme Studio team.']);
        $acme->users()->attach([$demo->id => ['role' => 'admin'], $teammate->id => ['role' => 'member']]);
        $acme->invitations()->create(['email' => 'invited@example.com', 'role' => 'member', 'invited_by' => $demo->id, 'expires_at' => now()->addDays(7)]);
    }
}
