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

/**
 * Demo data for preview environments. Uses fixed values rather than factories, since Faker is only installed with dev dependencies.
 * Every account signs in with the password "password".
 */
final class DatabaseSeeder extends Seeder
{
    public const string DEMO_EMAIL = 'demo@example.com';

    public function run(TransferStorage $storage): void
    {
        // Deploy commands run on every deploy: seed once.
        if (User::query()->where('email', self::DEMO_EMAIL)->exists()) {
            return;
        }

        $demo = $this->user('Demo User', self::DEMO_EMAIL, isAdmin: true);
        $teammate = $this->user('Giulia Rossi', 'giulia@example.com');

        $acme = Organization::query()->create(['name' => 'Acme Studio', 'brand_color' => '#1d4ed8', 'welcome_message' => 'Files from the Acme Studio team.']);
        $acme->users()->attach([$demo->id => ['role' => 'admin'], $teammate->id => ['role' => 'member']]);
        $acme->invitations()->create(['email' => 'invited@example.com', 'role' => 'member', 'invited_by' => $demo->id, 'expires_at' => now()->addDays(7)]);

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

        $demo->drops()->create(['title' => 'Demo Drop link', 'personal' => true, 'handle' => 'demo', 'keep_days' => 14, 'daily_limit' => 20, 'sender_daily_limit' => 3]);
        $drop = $demo->drops()->create(['title' => 'Client logo uploads', 'instructions' => 'Please upload your logo in vector format.', 'closes_at' => now()->addDays(14), 'keep_days' => 30]);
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

        // Only opened secrets: a live one needs a key that is encrypted in the browser.
        $demo->secrets()->create(['label' => 'Wi-Fi password', 'verifier_hash' => hash('sha256', Str::random(43)), 'max_views' => 1, 'view_count' => 1, 'last_opened_at' => now()->subHour(), 'expires_at' => now()->addDay()]);
    }

    private function user(string $name, string $email, bool $isAdmin = false): User
    {
        $user = User::query()->create(['name' => $name, 'email' => $email, 'password' => 'password']);
        $user->forceFill(['email_verified_at' => now(), 'onboarded_at' => now(), 'is_admin' => $isAdmin])->save();

        return $user;
    }

    /**
     * A finished transfer whose files hold a line of text, so they really download.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, string|null>  $files  file name => folder
     * @param  list<string>  $recipients
     */
    private function transfer(TransferStorage $storage, User $owner, array $attributes, array $files, array $recipients = []): Transfer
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

        return $transfer;
    }
}
