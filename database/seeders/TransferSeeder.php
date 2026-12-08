<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\Transfer;
use App\Models\User;
use App\Services\TransferStorage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class TransferSeeder extends Seeder
{
    public function run(TransferStorage $storage): void
    {
        $demo = User::query()->where('email', UserSeeder::DEMO_EMAIL)->sole();
        $acme = Organization::query()->where('name', OrganizationSeeder::NAME)->sole();
        $drop = $demo->drops()->where('title', DropSeeder::TITLE)->sole();

        $this->transfer($storage, $demo, [
            'title' => 'Brand guidelines 2026',
            'message' => 'Here is the latest version of the brand guidelines.',
            'download_count' => 3,
            'first_opened_at' => now()->subDay(),
            'first_downloaded_at' => now()->subDay(),
            'last_downloaded_at' => now()->subHours(2),
        ], ['brand-guidelines.txt' => null, 'palette.csv' => null], ['client@example.com', 'agency@example.com']);
        $this->transfer($storage, $demo, ['title' => 'Contract draft', 'password_hash' => Hash::make('password')], ['contract.txt' => null], ['legal@example.com']);
        $this->transfer($storage, $demo, ['title' => 'Old event photos', 'expires_at' => now()->subDay()], ['photo-list.txt' => null]);
        $this->transfer($storage, $demo, ['title' => 'Q4 campaign assets', 'visibility' => 'members', 'organization_id' => $acme->id], [
            'brief.txt' => null,
            'copy-it.txt' => 'Campaign/Copy',
            'copy-en.txt' => 'Campaign/Copy',
        ]);

        // A submission received through the Drop.
        $this->transfer($storage, $demo, [
            'title' => $drop->title,
            'drop_id' => $drop->id,
            'visibility' => 'drop',
            'sender_name' => 'Marco Bianchi',
            'sender_email' => 'marco@example.com',
            'message' => 'Logo files attached.',
            'expires_in_days' => 30,
            'expires_at' => now()->addDays(30),
            'received_at' => now()->subHours(3),
        ], ['logo-notes.txt' => null]);
    }

    /**
     * A finished transfer whose files hold a line of text, so they really download.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, string|null>  $files  file name => folder
     * @param  list<string>  $recipients
     */
    private function transfer(TransferStorage $storage, User $owner, array $attributes, array $files, array $recipients = []): void
    {
        $transfer = Transfer::query()->create([
            'user_id' => $owner->id,
            'status' => 'ready',
            'expires_in_days' => 7,
            'expires_at' => now()->addDays(7),
            ...$attributes,
        ]);

        $position = 0;
        foreach ($files as $name => $folder) {
            $path = 'transfers/'.$transfer->id.'/'.Str::uuid();
            $contents = "Demo file {$name}, seeded for a preview environment.\n";
            $storage->disk()->put($path, $contents);
            $transfer->files()->create([
                'original_name' => $name,
                'folder' => $folder,
                'path' => $path,
                'size' => mb_strlen($contents, '8bit'),
                'mime_type' => str_ends_with($name, '.csv') ? 'text/csv' : 'text/plain',
                'status' => 'ready',
                'position' => $position++,
                'preview_status' => 'none',
            ]);
        }

        foreach ($recipients as $email) {
            $transfer->recipients()->create(['email' => $email, 'sent_at' => $transfer->created_at]);
        }
    }
}
