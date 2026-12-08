<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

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

        // One transaction, so a failed run leaves no demo user behind and the next deploy seeds again.
        // shortcut: files a failed run already wrote stay on the disk, harmless in preview storage; clean them up if seeding ever targets shared storage.
        // Each seeder reads what the ones before it created, so the order matters.
        DB::transaction(fn () => $this->call([
            UserSeeder::class,
            OrganizationSeeder::class,
            DropSeeder::class,
            TransferSeeder::class,
            SecretSeeder::class,
        ]));
    }
}
