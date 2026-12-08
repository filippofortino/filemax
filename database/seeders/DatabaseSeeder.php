<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo data for preview environments. Uses fixed values rather than factories, since Faker is only installed with dev dependencies.
 * Every account signs in with the password "password".
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Deploy commands run on every deploy: seed once.
        if (User::query()->where('email', UserSeeder::DEMO_EMAIL)->exists()) {
            return;
        }

        // Each seeder reads what the ones before it created, so the order matters.
        $this->call([
            UserSeeder::class,
            OrganizationSeeder::class,
            DropSeeder::class,
            TransferSeeder::class,
            SecretSeeder::class,
        ]);
    }
}
